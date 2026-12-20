<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import DeleteRecordButton from '@/components/DeleteRecordButton.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    bulk,
    destroy,
    index as contractsIndex,
    show,
} from '@/routes/contracts';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Contratos',
                href: contractsIndex(),
            },
        ],
    },
});

defineProps<{
    contracts: Array<{
        id: number;
        status: string;
        client_name: string;
        template_name: string;
        created_at: string | null;
    }>;
}>();

const statusLabel: Record<string, string> = {
    draft: 'Borrador',
    pending_client: 'Pendiente del cliente',
    completed: 'Completado',
};
</script>

<template>
    <Head title="Contratos" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Contratos</h1>
                <p class="text-sm text-muted-foreground">
                    Revisa el estado y abre el detalle para copiar el enlace o
                    descargar el documento.
                </p>
            </div>
            <Button as-child>
                <Link :href="bulk()">Generar desde Excel</Link>
            </Button>
        </div>

        <div v-if="contracts.length === 0" class="text-sm text-muted-foreground">
            No hay contratos todavía.
        </div>

        <div v-else class="overflow-hidden rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="px-4 py-3 font-medium">Cliente</th>
                        <th class="px-4 py-3 font-medium">Plantilla</th>
                        <th class="px-4 py-3 font-medium">Estado</th>
                        <th class="px-4 py-3 font-medium">Fecha</th>
                        <th class="px-4 py-3 font-medium">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="contract in contracts"
                        :key="contract.id"
                        class="border-t"
                    >
                        <td class="px-4 py-3">
                            <Link
                                :href="show(contract.id)"
                                class="font-medium hover:underline"
                            >
                                {{ contract.client_name }}
                            </Link>
                        </td>
                        <td class="px-4 py-3">{{ contract.template_name }}</td>
                        <td class="px-4 py-3">
                            <Badge variant="secondary">
                                {{
                                    statusLabel[contract.status] ??
                                    contract.status
                                }}
                            </Badge>
                        </td>
                        <td class="px-4 py-3">{{ contract.created_at }}</td>
                        <td class="px-4 py-3">
                            <DeleteRecordButton
                                :url="destroy.url(contract.id)"
                                confirm-message="¿Eliminar este contrato?"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
