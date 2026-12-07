<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { useConfirm } from '@/composables/useConfirm';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

const { confirm } = useConfirm();

interface ReportRow {
  id: number;
  reason: string;
  status: 'open' | 'read';
  ip_address: string | null;
  created_at: string;
  reviewed_at: string | null;
  reviewer_id: number | null;
  reviewer_name: string | null;
  reporter: {
    label: string | null;
    user_id: number | null;
    is_authenticated: boolean;
  };
  template: {
    name: string;
    slug: string;
    id: number | null;
    url: string | null;
    admin_url: string | null;
    is_public: boolean;
  };
}

defineProps<{
  rows: AdminPaginator<ReportRow>;
  table: AdminTableSpec;
  stats: {
    open: number;
    read: number;
  };
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'User Reports', href: route('admin.reports.index') },
];

function setStatus(report: ReportRow, next: 'open' | 'read') {
  router.patch(route('admin.reports.update', report.id), { status: next }, { preserveScroll: true });
}

async function deleteReport(id: number) {
  if (await confirm({ message: 'Delete this report? The reason is copied to the audit log first.', confirmLabel: 'Delete' })) {
    router.delete(route('admin.reports.destroy', id), { preserveScroll: true });
  }
}
</script>

<template>
  <Head><title>Admin - User Reports</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="User Reports" description="Reports submitted about publicly listed overlays." title-class="text-2xl font-bold">
        <template #actions>
          <div class="flex items-center gap-3 text-sm">
            <Badge variant="outline">{{ stats.open }} open</Badge>
            <Badge variant="secondary">{{ stats.read }} read</Badge>
          </div>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="No reports found.">
        <template #cell-template_name="{ row }">
          <a v-if="row.template.url" :href="row.template.url" target="_blank" rel="noopener" class="cursor-pointer font-medium hover:underline">{{
            row.template.name
          }}</a>
          <span v-else class="font-medium line-through">{{ row.template.name }}</span>
          <div class="mt-1 font-mono text-[10px] text-muted-foreground">{{ row.template.slug }}</div>
          <Badge v-if="row.template.id && !row.template.is_public" variant="outline" class="mt-1 text-[10px]">now private</Badge>
          <div v-if="!row.template.id" class="mt-1 text-[10px] text-muted-foreground">overlay deleted</div>
        </template>
        <template #cell-status="{ row }">
          <Badge :variant="row.status === 'open' ? 'destructive' : 'secondary'">{{ row.status }}</Badge>
        </template>
        <template #cell-reporter="{ row }">
          <Link v-if="row.reporter.user_id" :href="route('admin.users.show', row.reporter.user_id)" class="hover:underline">{{
            row.reporter.label
          }}</Link>
          <span v-else>{{ row.reporter.label }}</span>
          <!-- Anonymous reporters are unverified: the email was typed into a public form, never confirmed. -->
          <Badge v-if="!row.reporter.is_authenticated" variant="outline" class="ml-1 text-[10px]">unverified</Badge>
          <div v-if="row.ip_address" class="mt-1 font-mono text-[10px] text-muted-foreground">{{ row.ip_address }}</div>
        </template>
        <template #cell-reason="{ row }">
          <p class="max-w-md whitespace-pre-wrap text-foreground">{{ row.reason }}</p>
        </template>
        <template #actions="{ row }">
          <div class="flex flex-col items-end gap-1">
            <button v-if="row.status === 'open'" type="button" class="cursor-pointer text-xs hover:underline" @click="setStatus(row, 'read')">
              Mark as read
            </button>
            <button v-else type="button" class="cursor-pointer text-xs hover:underline" @click="setStatus(row, 'open')">Reopen</button>
            <a v-if="row.template.admin_url" :href="row.template.admin_url" class="cursor-pointer text-xs hover:underline">Inspect</a>
            <button type="button" class="cursor-pointer text-xs text-red-500 hover:underline" @click="deleteReport(row.id)">Delete</button>
          </div>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
