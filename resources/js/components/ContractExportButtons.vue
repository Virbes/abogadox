<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { download } from '@/routes/contracts';

withDefaults(
    defineProps<{
        contractId: number;
        size?: 'default' | 'sm';
    }>(),
    {
        size: 'default',
    },
);
</script>

<template>
    <div class="flex flex-wrap gap-2">
        <Button as-child :size="size">
            <a :href="download.url(contractId)">Descargar Word</a>
        </Button>
        <Button as-child variant="outline" :size="size">
            <a :href="download.url(contractId, { query: { format: 'pdf' } })">
                Descargar PDF
            </a>
        </Button>
    </div>
</template>
