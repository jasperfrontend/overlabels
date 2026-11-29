<?php

namespace App\Support;

/**
 * A product's extra public pages: a demo, a gallery, anything more to see
 * than the product page holds. One Blade file per page at
 * resources/views/products/extras/<slug>/<page>.blade.php, served at
 * /products/<slug>/<page>. Dropping the file in is the whole job: the route
 * (routes/web.php) and the sitemap both walk this list. A product page links
 * to one through its manifest's `pitch.links`, like any external demo.
 */
final class ProductExtras
{
    private const NAME = '/^[a-z][a-z0-9-]*$/';

    /**
     * Every extra page on disk, slug and page names validated.
     *
     * @return list<array{slug: string, page: string, path: string, view: string}>
     */
    public static function all(): array
    {
        $pages = [];
        foreach (glob(resource_path('views/products/extras/*/*.blade.php')) ?: [] as $file) {
            $slug = basename(dirname($file));
            $page = basename($file, '.blade.php');
            if (! preg_match(self::NAME, $slug) || ! preg_match(self::NAME, $page)) {
                continue;
            }
            $pages[] = [
                'slug' => $slug,
                'page' => $page,
                'path' => "/products/{$slug}/{$page}",
                'view' => "products.extras.{$slug}.{$page}",
            ];
        }
        usort($pages, fn (array $a, array $b) => strcmp($a['path'], $b['path']));

        return $pages;
    }
}
