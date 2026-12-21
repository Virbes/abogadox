<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import DeleteRecordButton from '@/components/DeleteRecordButton.vue';
import { Button } from '@/components/ui/button';
import {
    create,
    destroy,
    index as clientsIndex,
    show,
} from '@/routes/clients';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Clientes',
                href: clientsIndex(),
            },
        ],
    },
});

defineProps<{
    clients: Array<{
        id: number;
        name: string;
        email: string | null;
        phone: string | null;
        contracts_count: number;
    }>;
}>();
</script>

<template>
    <Head title="Clientes" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Clientes</h1>
                <p class="text-sm text-muted-foreground">
                    Crea un cliente y luego un contrato para enviarle el
                    formulario.
                </p>
            </div>
            <Button as-child>
                <Link :href="create()">Nuevo cliente</Link>
            </Button>
        </div>

        <div v-if="clients.length === 0" class="text-sm text-muted-foreground">
            No hay clientes todavía.
        </div>

        <div v-else class="overflow-hidden rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="px-4 py-3 font-medium">Nombre</th>
                        <th class="px-4 py-3 font-medium">Correo</th>
                        <th class="px-4 py-3 font-medium">Teléfono</th>
                        <th class="px-4 py-3 font-medium">Contratos</th>
                        <th class="px-4 py-3 font-medium">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="client in clients"
                        :key="client.id"
                        class="border-t"
                    >
                        <td class="px-4 py-3">
                            <Link
                                :href="show(client.id)"
                                class="font-medium hover:underline"
                            >
                                {{ client.name }}
                            </Link>
                        </td>
                        <td class="px-4 py-3">{{ client.email ?? '—' }}</td>
                        <td class="px-4 py-3">{{ client.phone ?? '—' }}</td>
                        <td class="px-4 py-3">{{ client.contracts_count }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <Button as-child size="sm" variant="outline">
                                    <Link :href="show(client.id)">
                                        Ver detalle
                                    </Link>
                                </Button>
                                <DeleteRecordButton
                                    :url="destroy.url(client.id)"
                                    :confirm-message="`¿Eliminar a ${client.name}? También se eliminarán sus contratos.`"
                                />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
