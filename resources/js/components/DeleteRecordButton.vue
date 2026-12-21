<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import ConfirmActionButton from '@/components/ConfirmActionButton.vue';

const props = defineProps<{
    url: string;
    confirmMessage: string;
}>();

function destroy(): void {
    router.delete(props.url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <ConfirmActionButton
        label="Eliminar"
        title="Eliminar"
        :description="confirmMessage"
        confirm-label="Eliminar"
        tone="destructive"
        @confirm="destroy"
    />
</template>
