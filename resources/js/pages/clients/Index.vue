<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import DataTable from '@/components/DataTable.vue';
import DeleteRecordButton from '@/components/DeleteRecordButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import ListPagination from '@/components/ListPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import SearchField from '@/components/SearchField.vue';
import { Button } from '@/components/ui/button';
import { create, destroy, index as clientsIndex, show } from '@/routes/clients';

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
    filters: {
        search: string;
    };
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
    <Head title="Clientes" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader title="Clientes">
            <template #actions>
                <Button as-child>
                    <Link :href="create()">Nuevo cliente</Link>
                </Button>
            </template>
        </PageHeader>

        <SearchField
            :action="clientsIndex.url()"
            :search="filters.search"
            placeholder="Buscar por nombre, correo o teléfono"
        />

        <EmptyState
            v-if="clients.length === 0 && filters.search === ''"
            title="Aún no hay clientes. Crea el primero"
        >
            <Button as-child>
                <Link :href="create()">Nuevo cliente</Link>
            </Button>
        </EmptyState>

        <EmptyState
            v-else-if="clients.length === 0"
            title="No hay clientes que coincidan con la búsqueda."
        />

        <DataTable v-else>
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th class="hidden sm:table-cell">Correo</th>
                    <th class="hidden sm:table-cell">Teléfono</th>
                    <th class="hidden md:table-cell">Contratos</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="client in clients" :key="client.id">
                    <td>
                        <Link
                            :href="show(client.id)"
                            class="font-medium text-primary hover:underline"
                        >
                            {{ client.name }}
                        </Link>
                    </td>
                    <td class="hidden sm:table-cell">
                        <span v-if="client.email">{{ client.email }}</span>
                    </td>
                    <td class="hidden sm:table-cell">
                        <span v-if="client.phone">{{ client.phone }}</span>
                    </td>
                    <td class="hidden md:table-cell">
                        {{ client.contracts_count }}
                    </td>
                    <td>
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
        </DataTable>

        <ListPagination :pagination="pagination" />
    </div>
</template>
