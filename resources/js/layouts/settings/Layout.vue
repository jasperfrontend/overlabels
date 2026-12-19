<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import { type NavItem } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { LogOut, Menu, X } from '@lucide/vue';
import { onClickOutside, onKeyStroke } from '@vueuse/core';
import { ref, useTemplateRef } from 'vue';

interface NavGroup {
  label: string | null;
  hint?: string;
  items: NavItem[];
}

const sidebarNavGroups: NavGroup[] = [
  {
    label: null,
    items: [
      { title: 'Account', href: '/settings/account' },
      { title: 'Chat', href: '/settings/chat' },
      { title: 'Notifications', href: '/settings/notifications' },
      { title: 'Stream title', href: '/settings/title' },
      { title: 'Overload Report', href: '/settings/overload-report' },
      { title: 'Integrations', href: '/settings/integrations' },
      { title: 'Bot commands', href: '/settings/bot/commands' },
      { title: 'Bot aliases', href: '/settings/bot/aliases' },
      { title: 'Built-in commands', href: '/settings/bot/builtins' },
      { title: 'Triggers', href: '/settings/triggers' },
      { title: 'Wiring', href: '/settings/wiring' },
      { title: 'Usage', href: '/settings/usage' },
      { title: 'Controls', href: '/settings/controls' },
    ],
  },
  {
    label: 'Developer tools',
    hint: 'Sensitive data. Do not open on stream.',
    items: [
      { title: 'Token Generator', href: '/settings/tokens' },
      { title: 'Tags Generator', href: '/settings/tags' },
      { title: 'Your Twitch Data', href: '/settings/twitchdata' },
      { title: 'Testing Guide', href: '/settings/testing' },
    ],
  },
];

const page = usePage();

const currentPath = page.url.split('?')[0];

// Prefix match, so /settings/integrations/kofi and /settings/bot/commands/create
// still light up their menu item. Exact match left every sub-page unhighlighted.
const isActive = (href: string) => currentPath === href || currentPath.startsWith(href + '/');

// Below lg the menu is a drawer that slides in from the right, opened from the
// "All settings" footer. It sits at z-45: above the HelpBeacon (z-40), under the
// app's mobile sidebar sheet (z-50, portalled to body), so opening the main menu
// while this one is open still covers it. No backdrop on purpose: one would
// cover the main menu toggle in the top-left corner.
const menuOpen = ref(false);
const drawer = useTemplateRef<HTMLElement>('drawer');
const toggle = useTemplateRef<HTMLElement>('toggle');

onClickOutside(drawer, () => (menuOpen.value = false), { ignore: [toggle] });
onKeyStroke('Escape', () => (menuOpen.value = false));
</script>

<template>
  <div class="px-4 py-6">
    <Heading title="Settings" description="Manage your account, integrations, and overlay defaults." />

    <div class="mt-4 flex flex-col space-y-8 md:space-y-0 lg:flex-row lg:space-y-0 lg:space-x-12">
      <aside
        id="settings-menu"
        ref="drawer"
        class="max-lg:fixed max-lg:inset-y-0 max-lg:right-0 max-lg:z-45 max-lg:w-72 max-lg:max-w-[85vw] max-lg:overflow-y-auto max-lg:border-l max-lg:border-sidebar-border max-lg:bg-background max-lg:p-4 max-lg:shadow-xl max-lg:transition-[translate,visibility] max-lg:duration-200 max-lg:ease-out lg:w-48"
        :class="{ 'max-lg:invisible max-lg:translate-x-full': !menuOpen }"
      >
        <div class="mb-2 flex items-center justify-between lg:hidden">
          <span class="px-4 text-sm font-semibold">Settings</span>
          <button type="button" class="btn btn-sm btn-plain cursor-pointer" @click="menuOpen = false">
            <X class="size-4" />
            <span class="sr-only">Close settings menu</span>
          </button>
        </div>

        <nav class="flex flex-col space-y-1 space-x-0">
          <template v-for="(group, index) in sidebarNavGroups" :key="group.label ?? index">
            <div v-if="group.label" class="px-4 pt-4 pb-1 text-xs font-medium tracking-wide text-muted-foreground uppercase">
              {{ group.label }}
            </div>
            <p v-if="group.hint" class="px-4 pb-1 text-xs text-muted-foreground">
              {{ group.hint }}
            </p>

            <Link
              v-for="item in group.items"
              :key="item.href"
              :href="item.href"
              class="btn btn-sm btn-ghost justify-start border-l-2 border-transparent px-4 py-2 text-sm font-medium hover:border-sidebar-accent hover:bg-sidebar-accent/5"
              :class="{ 'bg-sidebar-accent text-violet-500 dark:text-violet-400': isActive(item.href) }"
              @click="menuOpen = false"
            >
              {{ item.title }}
            </Link>
          </template>

          <!-- The one desktop route to logging out: it is rare enough not to need header space. -->
          <Link
            method="post"
            :href="route('logout')"
            as="button"
            class="btn btn-sm btn-ghost mt-4 cursor-pointer justify-start border-l-2 border-transparent px-4 py-2 text-sm font-medium hover:border-sidebar-accent hover:bg-sidebar-accent/5"
            @click="router.flushAll()"
          >
            <LogOut class="size-4" />
            Log out
          </Link>
        </nav>
      </aside>

      <div class="min-w-0 flex-1">
        <section class="max-w-4xl space-y-12">
          <slot />
        </section>
      </div>
    </div>

    <!-- Sticky, not fixed: it stays inside the content column, so it never runs
         under the docked app sidebar between md and lg. The right padding keeps
         the button clear of the HelpBeacon, which floats over this bar. -->
    <div
      class="sticky bottom-0 z-30 -mx-4 mt-12 -mb-6 border-t border-sidebar-border bg-background px-4 pt-3 pr-20 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:hidden"
    >
      <button
        ref="toggle"
        type="button"
        class="btn btn-sm btn-secondary cursor-pointer"
        aria-controls="settings-menu"
        :aria-expanded="menuOpen"
        @click="menuOpen = !menuOpen"
      >
        <Menu class="size-4" />
        All settings
      </button>
    </div>
  </div>
</template>
