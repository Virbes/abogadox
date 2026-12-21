<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';

withDefaults(
    defineProps<{
        title: string;
        message?: string;
        success?: boolean;
    }>(),
    {
        message: '',
        success: false,
    },
);
</script>

<template>
    <Head :title="title" />

    <div class="rounded-lg border bg-card p-6 text-center">
        <CircleCheck
            v-if="success"
            class="mx-auto mb-3 size-12 text-status-completed-foreground"
            aria-hidden="true"
        />
        <h1 class="text-2xl">{{ title }}</h1>
        <p v-if="message" class="mt-2 text-sm text-muted-foreground">
            {{ message }}
        </p>
    </div>
</template>
