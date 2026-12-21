<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    status: string;
}>();

const labels: Record<string, string> = {
    draft: 'Borrador',
    pending_client: 'Pendiente del cliente',
    completed: 'Completado',
    active: 'Activo',
    inactive: 'Inactivo',
};

const classes: Record<string, string> = {
    draft: 'border-transparent bg-status-draft text-status-draft-foreground',
    pending_client:
        'border-transparent bg-status-pending text-status-pending-foreground',
    completed:
        'border-transparent bg-status-completed text-status-completed-foreground',
    active: 'border-transparent bg-status-completed text-status-completed-foreground',
    inactive: 'border-transparent bg-status-draft text-status-draft-foreground',
};

const label = computed(() => labels[props.status] ?? props.status);
const tone = computed(
    () =>
        classes[props.status] ??
        'border-transparent bg-status-draft text-status-draft-foreground',
);
</script>

<template>
    <Badge variant="outline" :class="tone">{{ label }}</Badge>
</template>
