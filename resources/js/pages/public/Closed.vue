<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{
    title: string;
    message: string;
}>();
</script>

<template>
    <Head :title="title" />

    <div class="rounded-lg border bg-card p-6 text-center">
        <h1 class="text-2xl">{{ title }}</h1>
        <p class="mt-2 text-sm text-muted-foreground">{{ message }}</p>
    </div>
</template>
