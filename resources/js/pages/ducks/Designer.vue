<script setup lang="ts">
// Duck Designer (D2 stub): the page the viewer login lands on. D3 builds the designer itself.
defineProps<{ loggedIn: boolean }>();
</script>

<template>
  <main class="mx-auto max-w-3xl p-8">
    <h1 class="text-3xl font-bold">Design your duck</h1>
    <a v-if="!loggedIn" href="/ducks/login" class="btn btn-primary mt-6 inline-flex cursor-pointer">Log in with Twitch</a>
  </main>
</template>
