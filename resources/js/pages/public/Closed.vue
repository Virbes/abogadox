<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{
    title: string;
    message: string;
}>();
</script>

<template>
    <Head :title="title" />

    <div class="rounded-xl border bg-card p-6 text-center shadow-sm">
        <h1 class="text-xl font-semibold">{{ title }}</h1>
        <p class="mt-2 text-sm text-muted-foreground">{{ message }}</p>
    </div>
</template>
