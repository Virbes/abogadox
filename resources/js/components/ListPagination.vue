<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

defineProps<{
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        prev_url: string | null;
        next_url: string | null;
    };
}>();
</script>

<template>
    <div
        v-if="pagination.last_page > 1"
        class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
    >
        <p class="text-sm text-muted-foreground">
            Página {{ pagination.current_page }} de {{ pagination.last_page }}
        </p>
        <div class="flex gap-2">
            <Button
                v-if="pagination.prev_url"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="pagination.prev_url">Anterior</Link>
            </Button>
            <Button v-else variant="outline" size="sm" disabled>
                Anterior
            </Button>
            <Button
                v-if="pagination.next_url"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="pagination.next_url">Siguiente</Link>
            </Button>
            <Button v-else variant="outline" size="sm" disabled>
                Siguiente
            </Button>
        </div>
    </div>
</template>
