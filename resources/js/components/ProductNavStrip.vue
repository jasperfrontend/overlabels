<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import AddToObsButton from '@/components/AddToObsButton.vue';
import ProductBadge from '@/components/ProductBadge.vue';
import ProductIcon from '@/components/product-icons/ProductIcon.vue';
import { hasProductIcon } from '@/components/product-icons/registry';
import ServiceLogo from '@/components/ServiceLogo.vue';
import { useEventColors } from '@/composables/useEventColors';
import type { ProductNav, ProductNavTab } from '@/types';

// The one navigation an installed product has, the same on its Overview,
// Design and Settings pages (App\Support\ProductNav). It goes directly under
// the breadcrumb bar, before the page's own padding, so nothing a page does
// below can move it. Everything on the left keeps its place whether or not
// the page has a scrollbar; only the OBS button hangs off the right edge.
//
// Not to be confused with ProductStrip, the dashboard's row of installed
// products.
defineProps<{
  nav: ProductNav;
  active: ProductNavTab['key'];
}>();

// "Close this screen and continue" in the OBS dialog. The strip asks again
// whether the overlay has loaded, for its own wording; Overview listens too,
// for its OBS step.
const emit = defineEmits<{ done: [] }>();

const { eventTypeDotClass } = useEventColors();

function onDone(): void {
  router.reload({ only: ['nav'] });
  emit('done');
}
</script>

<template>
  <!-- Sticky: once the breadcrumb bar has scrolled away it stays at the top of the page. Under the dialogs and the help button. -->
  <div class="product-nav-strip @container sticky top-0 z-30 shrink-0 border-b border-sidebar-border/70 bg-sidebar">
    <!-- One row when there is room. When there is not, the tabs get a row of
         their own under the name and the button. -->
    <div class="flex flex-wrap items-center gap-x-6 px-4 @2xl:h-14 @2xl:flex-nowrap">
      <div class="flex h-14 min-w-0 flex-1 items-center gap-2 @2xl:flex-none">
        <ProductIcon v-if="hasProductIcon(nav.slug)" :slug="nav.slug" class="size-6 shrink-0 text-foreground" />
        <ServiceLogo
          v-else-if="nav.category === 'alert' && nav.service"
          :source="nav.service"
          class="size-5 shrink-0"
          :class="eventTypeDotClass('product', nav.service)"
          aria-hidden="true"
        />
        <ProductBadge v-else class="size-6 shrink-0 text-[#1DAAFF]" />
        <span class="truncate font-semibold text-foreground">{{ nav.name }}</span>
        <Check class="size-4 shrink-0 text-green-600 dark:text-green-400" stroke-width="3" aria-hidden="true" />
        <span class="sr-only">Installed</span>
      </div>

      <nav
        v-if="nav.tabs.length"
        :aria-label="`${nav.name} pages`"
        class="order-last -mx-4 flex h-11 w-[calc(100%+2rem)] overflow-x-auto px-2 @2xl:order-none @2xl:mx-0 @2xl:h-full @2xl:w-auto @2xl:px-0"
      >
        <Link
          v-for="tab in nav.tabs"
          :key="tab.key"
          :href="tab.url"
          :aria-current="tab.key === active ? 'page' : undefined"
          class="flex shrink-0 cursor-pointer items-center border-y-2 border-transparent px-4 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-[#1DAAFF] focus-visible:ring-inset"
          :class="tab.key === active ? 'border-b-[#1DAAFF] text-[#0A78BE] dark:text-[#1DAAFF]' : 'text-foreground hover:border-b-foreground/30'"
        >
          {{ tab.label }}
        </Link>
      </nav>

      <div v-if="nav.obs" class="ml-auto shrink-0">
        <AddToObsButton
          :template="nav.obs.template"
          :variant="nav.obs.loaded ? 'again' : 'compact'"
          :hint="nav.obs.hint"
          :size="nav.obs.size"
          @done="onDone"
        />
      </div>
    </div>
  </div>
</template>

<style>
/* Whatever the browser scrolls into view (Tab, Shift+Tab, an anchor) stops
   below the strip instead of under it. Room for its two rows on a phone. */
html:has(.product-nav-strip) {
  scroll-padding-top: 7rem;
}
</style>
