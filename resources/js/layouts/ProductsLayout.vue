<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { BellRing, Blocks, Gamepad2, LayoutGrid, PackageCheck, PackagePlus } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import ProductBadge from '@/components/ProductBadge.vue';
import ProductIcon from '@/components/product-icons/ProductIcon.vue';
import { hasProductIcon } from '@/components/product-icons/registry';
import { NavigationMenu, NavigationMenuItem, NavigationMenuLink, NavigationMenuList } from '@/components/ui/navigation-menu';
import type { AppPageProps, BreadcrumbItemType } from '@/types';

export interface ProductCategory {
  key: string;
  label: string;
  lead: string;
  count: number;
}

// The shell every /products page sits in: the Products heading, a breadcrumb
// that always starts at Products, and the category rail. It renders inside
// AppLayout like every other page in the main navigation; the app shell has
// its signed-out branches (a Log in button in place of the account menu), so
// a visitor without an account still reads it, the way /updates works.
// The rail links always lead to the listing, like a shop's category links
// do; a product page marks its own category as the place it belongs.
const props = defineProps<{
  categories: ProductCategory[];
  // The active rail entry: a category key, 'installed', or null for Show all.
  category: string | null;
  // Null for a visitor, who has no Installed link.
  installedCount: number | null;
  // Games not installed yet. Null for a visitor, like installedCount.
  notInstalledCount: number | null;
  // The page after Products in the breadcrumb: a product's name. Omitted on the listing.
  crumb?: string;
  // A product's page wears the product at the top: its own name and its own
  // description, in place of the catalogue's heading and lead. The listing
  // passes neither, so the shelf copy below is what it keeps. The name is
  // not a link back to /products - the breadcrumb already is one.
  heading?: string;
  lead?: string;
  // The product's slug, so the heading wears the product's own icon in place
  // of the generic badge. A product without an icon keeps the badge.
  slug?: string;
  // An installed product's page gets around by its own strip (the slot), so
  // the catalogue's rail stays off it, and so does the visible title.
  installed?: boolean;
}>();

const page = usePage<AppPageProps>();

// The app header draws the breadcrumb. The current page's crumb points at
// itself only to satisfy the type; the component renders the last one as text.
const breadcrumbs = computed<BreadcrumbItemType[]>(() => [
  { title: 'Products', href: '/products' },
  ...(props.crumb ? [{ title: props.crumb, href: page.url }] : []),
]);

// One icon per shelf, keyed like CATEGORIES on the server. A shelf added
// there without one here gets the generic blocks, not a blank.
const CATEGORY_ICONS: Record<string, Component> = {
  product: Gamepad2,
  alert: BellRing,
};

interface MenuEntry {
  key: string;
  label: string;
  count: number;
  href: string;
  icon: Component;
  // The Installed entry is the account's, not the catalogue's, and sits apart.
  separated?: boolean;
}

const entries = computed<MenuEntry[]>(() => {
  const items: MenuEntry[] = props.categories.map((category) => ({
    key: category.key,
    label: category.label,
    count: category.count,
    href: `/products?category=${category.key}`,
    icon: CATEGORY_ICONS[category.key] ?? Blocks,
  }));

  items.push({
    key: 'all',
    label: 'Show all',
    count: props.categories.reduce((sum, c) => sum + c.count, 0),
    href: '/products',
    icon: LayoutGrid,
  });

  if (props.installedCount !== null) {
    items.push({
      key: 'installed',
      label: 'Installed',
      count: props.installedCount,
      href: '/products?category=installed',
      icon: PackageCheck,
      separated: true,
    });
  }

  if (props.notInstalledCount !== null) {
    items.push({
      key: 'not-installed',
      label: 'Not installed',
      count: props.notInstalledCount,
      href: '/products?category=not-installed',
      icon: PackagePlus,
    });
  }

  return items;
});

const isActive = (key: string) => (props.category === null ? key === 'all' : key === props.category);
</script>

<template>
  <AppLayout :breadcrumbs="breadcrumbs">
    <!-- An installed product's own strip: above the padding, like on its Design and Settings pages. -->
    <slot name="strip" />
    <div class="p-4">
      <header class="mb-6 flex flex-col gap-2">
        <!-- An installed product's strip already shows its icon and name. -->
        <h1 v-if="installed" class="sr-only">{{ heading }}</h1>
        <div v-else class="flex items-center gap-2">
          <ProductIcon v-if="slug && hasProductIcon(slug)" :slug="slug" class="size-6 shrink-0 text-foreground" />
          <ProductBadge
            v-else
            :label="heading ? 'An official Overlabels product' : 'Official Overlabels products'"
            class="size-6 shrink-0 text-[#1DAAFF]"
          />
          <h1 class="text-2xl font-semibold text-foreground">
            <template v-if="heading">{{ heading }}</template>
            <Link v-else href="/products" class="hover:text-violet-400">Free stream upgrades</Link>
          </h1>
        </div>
        <p class="w-full text-foreground lg:max-w-2/3">
          {{
            lead ??
            'Everything here is free, made by Overlabels, and installed with one click. Pick something for your chat to play, or connect a service you already use so its support lands on your stream.'
          }}
        </p>
      </header>

      <div class="lg:flex lg:gap-8">
        <!-- A row of links on a phone, a column from lg up, with the divider
             turning from a rule under the row into a rule beside the column.
             Real links with the filter in the URL, so a category can be
             shared and comes back on the back button. -->
        <aside v-if="!installed" class="mb-6 border-b border-border pb-4 lg:mb-0 lg:w-52 lg:shrink-0 lg:border-r lg:border-b-0 lg:pr-6 lg:pb-0">
          <!-- One sticky block for the menu and the line under it, so the two
               scroll as one. Sticky on the menu alone left the line behind. -->
          <div class="lg:sticky lg:top-6">
            <NavigationMenu
              orientation="vertical"
              :viewport="false"
              aria-label="Product categories"
              class="w-full max-w-none items-stretch justify-start [&>div]:w-full"
            >
              <NavigationMenuList class="-mx-4 justify-start gap-1 overflow-x-auto px-4 lg:mx-0 lg:w-full lg:flex-col lg:items-stretch lg:px-0">
                <NavigationMenuItem
                  v-for="entry in entries"
                  :key="entry.key"
                  class="shrink-0"
                  :class="{ 'lg:mt-2 lg:border-t lg:border-border lg:pt-2': entry.separated }"
                >
                  <NavigationMenuLink
                    as-child
                    :active="isActive(entry.key)"
                    class="group/entry w-full cursor-pointer flex-row items-center gap-3 rounded-none border-l-2 border-transparent px-3 py-2 text-sm font-medium text-foreground transition-colors hover:border-sidebar-accent hover:bg-sidebar-accent/5 data-[active]:border-violet-500 data-[active]:bg-sidebar-accent data-[active]:text-violet-500 dark:data-[active]:text-violet-400"
                  >
                    <Link :href="entry.href" :aria-current="isActive(entry.key) ? 'page' : undefined">
                      <component
                        :is="entry.icon"
                        class="size-4 shrink-0 text-muted-foreground transition-colors group-hover/entry:text-foreground group-data-[active]/entry:text-violet-500 dark:group-data-[active]/entry:text-violet-400"
                      />
                      <span>{{ entry.label }}</span>
                      <span
                        class="ml-auto inline-flex h-5 min-w-5 items-center justify-center border border-border px-1.5 text-xs text-muted-foreground tabular-nums transition-colors group-data-[active]/entry:border-violet-500/60 group-data-[active]/entry:text-violet-500 dark:group-data-[active]/entry:text-violet-400"
                      >
                        {{ entry.count }}
                      </span>
                    </Link>
                  </NavigationMenuLink>
                </NavigationMenuItem>
              </NavigationMenuList>
            </NavigationMenu>
            <p class="mt-3 px-3 text-sm text-muted-foreground lg:mt-6">
              Got questions?
              <a :href="page.props.discordUrl" target="_blank" rel="noopener noreferrer" class="cursor-pointer text-sky-500 hover:underline"
                >Visit our Discord</a
              >
            </p>
          </div>
        </aside>

        <div class="min-w-0 flex-1">
          <slot />
        </div>
      </div>
    </div>
  </AppLayout>
</template>
