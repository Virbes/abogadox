<script setup lang="ts">
defineProps<{
    title: string;
}>();
</script>

<template>
    <div class="rounded-lg border bg-card px-6 py-10 text-center">
        <p class="text-sm text-muted-foreground">{{ title }}</p>
        <div v-if="$slots.default" class="mt-4 flex justify-center">
            <slot />
        </div>
    </div>
</template>
