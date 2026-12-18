<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Users, Layers, Zap, Radio, ShieldBan } from '@lucide/vue';
import { adminNavGroups } from '@/utils/adminNav';

interface StatCards {
  users: number;
  templates: number;
  events: number;
  live_now: number;
  active_bans: number;
}

defineProps<{
  stats: StatCards;
}>();

// The sidebar's admin menu, minus the dashboard itself, one card per topic.
const topics = adminNavGroups().slice(1);

const breadcrumbs = [{ title: 'Admin', href: route('admin.dashboard') }];
</script>

<template>
  <Head><title>Admin Dashboard</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-6 p-4">
      <h1 class="text-2xl font-bold">Admin Dashboard</h1>

      <!-- Stat cards -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <Link :href="route('admin.users.index')" class="block">
          <Card>
            <CardHeader class="flex flex-row items-center justify-between pb-2">
              <CardTitle class="text-sm font-medium">Total Users</CardTitle>
              <Users class="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div class="text-2xl font-bold">{{ stats.users }}</div>
            </CardContent>
          </Card>
        </Link>
        <Link :href="route('admin.templates.index')" class="block">
          <Card>
            <CardHeader class="flex flex-row items-center justify-between pb-2">
              <CardTitle class="text-sm font-medium">Templates</CardTitle>
              <Layers class="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div class="text-2xl font-bold">{{ stats.templates }}</div>
            </CardContent>
          </Card>
        </Link>
        <Link :href="route('admin.events.index')" class="block">
          <Card>
            <CardHeader class="flex flex-row items-center justify-between pb-2">
              <CardTitle class="text-sm font-medium">Total Events</CardTitle>
              <Zap class="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div class="text-2xl font-bold">{{ stats.events }}</div>
            </CardContent>
          </Card>
        </Link>
        <Link :href="route('admin.live.index')" class="block">
          <Card>
            <CardHeader class="flex flex-row items-center justify-between pb-2">
              <CardTitle class="text-sm font-medium">Live right now</CardTitle>
              <Radio class="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div class="text-2xl font-bold">{{ stats.live_now }}</div>
            </CardContent>
          </Card>
        </Link>
        <Link :href="route('admin.bans.index')" class="block">
          <Card>
            <CardHeader class="flex flex-row items-center justify-between pb-2">
              <CardTitle class="text-sm font-medium">Active Bans</CardTitle>
              <ShieldBan class="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div class="text-2xl font-bold">{{ stats.active_bans }}</div>
            </CardContent>
          </Card>
        </Link>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <Card v-for="topic in topics" :key="topic.label">
          <CardHeader class="pb-2">
            <CardTitle class="text-sm font-medium">{{ topic.label }}</CardTitle>
          </CardHeader>
          <CardContent>
            <ul class="space-y-1 text-sm">
              <li v-for="item in topic.items" :key="item.title">
                <Link :href="item.href" class="flex items-center gap-2 hover:underline">
                  <component :is="item.icon" class="h-4 w-4 text-muted-foreground" />
                  {{ item.title }}
                </Link>
              </li>
            </ul>
          </CardContent>
        </Card>
      </div>
    </div>
  </AppLayout>
</template>
