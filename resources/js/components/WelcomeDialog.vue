<script setup lang="ts">
import { ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import type { WelcomeProduct } from '@/types';

// Opened by the dashboard on a new account's first visit (see
// DashboardController::claimWelcomeDialog). The server decides when; this only
// owns the open state, so a later re-render cannot pop it open again. Which
// products are on the cards is config/welcome.php.
const props = defineProps<{ show: boolean; products: WelcomeProduct[] }>();

const open = ref(props.show);

// Only closing changes `open`: Maybe later, Escape or a click outside. A card
// and "See all products" leave the page, and the page they open records them.
watch(open, () => {
  void fetch(route('dashboard.welcome-dialog.dismiss'), {
    method: 'POST',
    headers: { 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' },
    credentials: 'same-origin',
    keepalive: true,
  }).catch(() => {});
});
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-h-[90dvh] overflow-y-auto p-4 sm:max-w-4xl sm:p-6">
      <DialogHeader class="text-left">
        <DialogTitle class="text-xl sm:text-2xl">What do you want on your stream?</DialogTitle>
        <DialogDescription class="sm:text-base">Pick one to start. It's free, and we guide you through the setup.</DialogDescription>
      </DialogHeader>

      <!-- Side by side from sm up. On a phone each card is a row, image left,
           so all of them fit without much scrolling. -->
      <ul class="grid gap-3 sm:grid-cols-3 sm:gap-4">
        <li v-for="product in products" :key="product.slug" class="flex">
          <Link
            :href="route('products.manage', { slug: product.slug, from: 'welcome-dialog' })"
            class="group flex w-full cursor-pointer items-center border border-border bg-sidebar-accent transition-colors hover:border-[#1DAAFF] focus-visible:border-[#1DAAFF] focus-visible:ring-2 focus-visible:ring-[#1DAAFF] focus-visible:outline-none sm:flex-col sm:items-stretch"
          >
            <img :src="product.hero" alt="" class="aspect-video w-2/5 shrink-0 object-cover sm:w-full" />
            <span class="flex min-w-0 flex-1 flex-col gap-1 p-3 sm:p-4">
              <span class="font-semibold text-foreground sm:text-lg">{{ product.name }}</span>
              <span class="text-sm text-foreground">{{ product.line }}</span>
            </span>
          </Link>
        </li>
      </ul>

      <DialogFooter class="flex-row justify-end">
        <button type="button" class="btn btn-sm btn-chill" @click="open = false">Maybe later</button>
        <Link :href="route('products.index', { from: 'welcome-dialog' })" class="btn btn-sm btn-secondary">
          See all products
          <ArrowRight class="ml-1.5 h-4 w-4" />
        </Link>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
