# syntax=mirror.gcr.io/docker/dockerfile:1.7

# Base images come from mirror.gcr.io, Google's copy of Docker Hub: Docker Hub
# answered GitHub's runners with 429 on 2026-12-16 and blocked every deploy.

# ---------- Stage 1: Vite asset build ----------
FROM mirror.gcr.io/library/node:22-alpine AS assets
WORKDIR /app

# npm ci depends only on package*.json, so keep it before anything that changes
# every commit (like APP_COMMIT_SHA). Previously the ENV for APP_COMMIT_SHA sat
# above this COPY/RUN pair, which invalidated the npm ci layer on every deploy
# and cost ~60-90s of needless install time per build.
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

# Build-time args that Vite inlines into the client bundle. These can change
# per-deploy (APP_COMMIT_SHA in particular) so they sit downstream of npm ci.
ARG APP_COMMIT_SHA=dev
ARG VITE_APP_NAME=Overlabels
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
ENV APP_COMMIT_SHA=${APP_COMMIT_SHA} \
    VITE_APP_NAME=${VITE_APP_NAME} \
    VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY} \
    VITE_REVERB_HOST=${VITE_REVERB_HOST} \
    VITE_REVERB_PORT=${VITE_REVERB_PORT} \
    VITE_REVERB_SCHEME=${VITE_REVERB_SCHEME}

COPY resources resources
COPY public public
COPY vite.config.mts tsconfig.json eslint.config.js components.json ./
COPY routes routes
COPY artisan ./

RUN npm run build

# ---------- Stage 2: Composer vendor ----------
FROM mirror.gcr.io/library/composer:2 AS vendor
WORKDIR /app

COPY composer.json composer.lock ./
COPY database database
COPY artisan ./

RUN composer install \
    --no-dev \
    --no-scripts \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

# ---------- Stage 3: Runtime ----------
FROM mirror.gcr.io/dunglas/frankenphp:1-php8.4 AS runtime

# install-php-extensions handles compilation, deps, and config in one shot.
#
# Pinned to a tagged release rather than /latest/download/. `latest` re-resolves
# on every build, so BuildKit cannot cache the layer and every deploy re-fetches
# from GitHub's release CDN - which reset the connection mid-build on
# 2026-09-19 and failed the deploy with nothing in the diff to blame. A fixed
# URL is cacheable and pulls the same bytes forever. Bumping it is deliberate.
ARG PHP_EXT_INSTALLER_VERSION=2.11.27
ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/download/${PHP_EXT_INSTALLER_VERSION}/install-php-extensions /usr/local/bin/

# postgresql-client-16 supplies pg_dump for the daily `backup:database` job
# (scheduler role). pg_dump refuses to run against a server newer than itself,
# and prod is Postgres 16.13.
#
# The FrankenPHP base is Debian 13 (trixie), whose own repos ship client 17 -
# which would have worked against a 16 server unaided. The client is pinned to
# 16 from PGDG anyway so the major stays explicit rather than drifting whenever
# the base image moves. That pin is a real tradeoff, not a free win: upgrading
# prod Postgres past 16 means bumping this line the same day, or backups fail
# that night.
#
# The signing key is kept ASCII-armored and referenced via signed-by, which
# apt >= 2.4 reads directly, so no gnupg is needed in the runtime image.
# $VERSION_CODENAME resolves the repo suite at build time - hardcoding one would
# have pointed a bookworm repo at a trixie system.
#
# uv is for Reverb. Without it Reverb runs on stream_select, which stops at
# about 1,000 open connections; with it installed Reverb switches by itself.
#
# redis is pinned: 6.4.0 asks a new configure question that the installer above
# does not answer, so every later answer shifts by one and the build fails with
# "Cannot find php_phpser_api.h" (2026-12-24). Installer 2.13.4 has the same
# fault (mlocati/docker-php-extension-installer issue 1414). Unpin together with
# an installer bump that handles it.
RUN install-php-extensions \
        uv \
        pcntl \
        pdo_pgsql \
        redis-6.3.0 \
        intl \
        gd \
        bcmath \
        exif \
        zip \
        opcache \
    && apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
    && mkdir -p /etc/apt/keyrings \
    && curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc -o /etc/apt/keyrings/pgdg.asc \
    && echo "deb [signed-by=/etc/apt/keyrings/pgdg.asc] https://apt.postgresql.org/pub/repos/apt $(. /etc/os-release && echo $VERSION_CODENAME)-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client-16 \
    && pg_dump --version \
    && rm -rf /var/lib/apt/lists/*

# resvg: SVG -> PNG renderer for help/reference OG images. Pinned so dev and
# prod produce byte-identical output (cache invalidation is template-version
# based, so a binary upgrade alone won't regenerate cached PNGs).
ARG RESVG_VERSION=0.47.0
RUN curl -fsSL "https://github.com/linebender/resvg/releases/download/v${RESVG_VERSION}/resvg-linux-x86_64.tar.gz" \
        -o /tmp/resvg.tar.gz \
    && tar -xzf /tmp/resvg.tar.gz -C /usr/local/bin \
    && rm /tmp/resvg.tar.gz \
    && chmod +x /usr/local/bin/resvg \
    && resvg --version

WORKDIR /app

# Copy app source first (least likely to invalidate vendor/assets cache layers)
COPY . .

# Drop any locally-built artefacts
RUN rm -rf vendor public/build bootstrap/cache/*.php

# Bring in vendor + built Vite assets
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Storage + cache need to be writable by the FrankenPHP user (default www-data inside the image)
RUN mkdir -p storage/framework/{cache,sessions,views,testing} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Caddyfile lives at /etc/caddy/Caddyfile by default in this image
COPY docker/frankenphp.Caddyfile /etc/caddy/Caddyfile
COPY docker/docker-entrypoint.sh /usr/local/bin/docker-entrypoint
RUN chmod +x /usr/local/bin/docker-entrypoint

# Raise PHP upload limits to match Laravel's max:10240 (10MB) validation on
# /images/upload. Without this a clipboard-pasted screenshot gets rejected at
# the SAPI level, before Laravel can surface a useful error.
#
# Note what the base image actually gives us, because it is easy to get wrong
# and we did: frankenphp ships php.ini-production and php.ini-development in
# $PHP_INI_DIR but activates NEITHER. So PHP runs on its compiled-in defaults,
# not on "production defaults". The upload numbers coincide (2M/8M either way),
# which is what makes the assumption survive; display_errors does not, and that
# is why zz-errors.ini below has to exist. Do not delete either file on the
# theory that the base image already handles it.
COPY docker/php-uploads.ini $PHP_INI_DIR/conf.d/zz-uploads.ini
COPY docker/php-errors.ini $PHP_INI_DIR/conf.d/zz-errors.ini
COPY docker/php-hardening.ini $PHP_INI_DIR/conf.d/zz-hardening.ini

EXPOSE 80 443 443/udp

# FrankenPHP base image has a HEALTHCHECK that probes Caddy's admin endpoint
# on :2019 - only makes sense for the web role. Non-web roles (queue,
# scheduler, reverb) run php CLI processes with no Caddy admin listener and
# would be stuck in "unhealthy" forever. kamal-proxy does its own HTTP probe
# of the web role via /up, which is the check that actually matters.
HEALTHCHECK NONE

ENTRYPOINT ["docker-entrypoint"]

# Default CMD - the web role. Other Kamal roles override this with their own cmd.
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
