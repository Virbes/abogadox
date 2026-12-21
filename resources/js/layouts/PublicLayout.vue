<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

const name = usePage().props.name;
</script>

<template>
    <div class="min-h-svh bg-background px-4 py-8 sm:py-10">
        <div class="mx-auto w-full max-w-lg">
            <div class="mb-6 flex flex-col items-center gap-2">
                <img src="/abogadox-logo.svg" alt="Abogadox" class="size-10" />
                <p class="text-sm font-medium text-muted-foreground">
                    {{ name }}
                </p>
            </div>
            <slot />
        </div>
    </div>
</template>
