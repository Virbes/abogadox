<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as clientsIndex } from '@/routes/clients';
import { index as contractsIndex } from '@/routes/contracts';
import { index as templatesIndex } from '@/routes/templates';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Inicio',
                href: dashboard(),
            },
        ],
    },
});

defineProps<{
    stats: {
        clients: number;
        contracts: number;
        pending: number;
        templates: number;
    };
}>();
</script>

<template>
    <Head title="Inicio" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">Generador de contratos</h1>
            <p class="text-sm text-muted-foreground">
                Crea clientes, comparte el formulario y descarga el contrato
                lleno.
            </p>
        </div>

        <div class="grid gap-4 md:grid-cols-4">
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Clientes</p>
                <p class="text-2xl font-semibold">{{ stats.clients }}</p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Contratos</p>
                <p class="text-2xl font-semibold">{{ stats.contracts }}</p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Pendientes</p>
                <p class="text-2xl font-semibold">{{ stats.pending }}</p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Plantillas</p>
                <p class="text-2xl font-semibold">{{ stats.templates }}</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-3">
            <Button as-child>
                <Link :href="clientsIndex()">Ver clientes</Link>
            </Button>
            <Button variant="outline" as-child>
                <Link :href="contractsIndex()">Ver contratos</Link>
            </Button>
            <Button variant="outline" as-child>
                <Link :href="templatesIndex()">Plantillas</Link>
            </Button>
        </div>
    </div>
</template>
