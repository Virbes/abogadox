<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

const name = usePage().props.name;
</script>

<template>
    <div class="min-h-svh bg-background px-4 py-10">
        <div class="mx-auto w-full max-w-lg">
            <p class="mb-6 text-center text-sm font-medium text-muted-foreground">
                {{ name }}
            </p>
            <slot />
        </div>
    </div>
</template>
