<script setup lang="ts">
/**
 * "Disagree?": where to object to a removal or a ban. Until Conversations
 * exist these are Discord, email and a GitHub issue.
 *
 * WORDING PENDING (Jasper): the outside redress line is a draft and carries a
 * visible "Draft wording" tag until he writes it.
 */
defineProps<{
  contact: { discord: string; email: string; issues: string };
}>();
</script>

<template>
  <div class="text-sm text-foreground">
    <p class="font-semibold">Disagree?</p>
    <p class="mt-1">
      Tell us on
      <a :href="contact.discord" target="_blank" rel="noopener noreferrer" class="text-violet-400 hover:underline">Discord</a>, by email at
      <a :href="`mailto:${contact.email}`" class="text-violet-400 hover:underline">{{ contact.email }}</a
      >, or in a <a :href="contact.issues" target="_blank" rel="noopener noreferrer" class="text-violet-400 hover:underline">GitHub issue</a>.
    </p>
    <p class="mt-2 text-muted-foreground">
      You can also take this decision to a certified out-of-court dispute settlement body, or to the courts.
      <span class="ml-1 border border-dashed border-muted-foreground px-1 text-xs">Draft wording</span>
    </p>
  </div>
</template>
