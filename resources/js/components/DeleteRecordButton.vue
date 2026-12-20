<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    url: string;
    confirmMessage: string;
}>();

function destroy(): void {
    if (!window.confirm(props.confirmMessage)) {
        return;
    }

    router.delete(props.url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Button type="button" variant="destructive" size="sm" @click="destroy">
        Eliminar
    </Button>
</template>
