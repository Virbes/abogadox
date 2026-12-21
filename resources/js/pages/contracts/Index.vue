<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import DataTable from '@/components/DataTable.vue';
import DeleteRecordButton from '@/components/DeleteRecordButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import ListPagination from '@/components/ListPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import SearchField from '@/components/SearchField.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    bulk,
    destroy,
    index as contractsIndex,
    show,
} from '@/routes/contracts';
import { index as clientsIndex } from '@/routes/clients';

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
    <Head title="Contratos" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader
            title="Contratos"
        >
            <template #actions>
                <Button as-child>
                    <Link :href="bulk()">Generar desde Excel</Link>
                </Button>
            </template>
        </PageHeader>

        <SearchField
            :action="contractsIndex.url()"
            :search="filters.search"
            placeholder="Buscar por cliente o plantilla"
        />

        <EmptyState
            v-if="contracts.length === 0 && filters.search === ''"
            title="Aún no hay contratos. Crea el primero desde un cliente."
        >
            <Button as-child>
                <Link :href="clientsIndex()">Ver clientes</Link>
            </Button>
        </EmptyState>

        <EmptyState
            v-else-if="contracts.length === 0"
            title="No hay contratos que coincidan con la búsqueda."
        />

        <DataTable v-else>
            <thead>
                <tr>
                    <th>Cliente</th>
                    <th class="hidden sm:table-cell">Plantilla</th>
                    <th>Estado</th>
                    <th class="hidden sm:table-cell">Fecha</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="contract in contracts" :key="contract.id">
                    <td>
                        <Link
                            :href="show(contract.id)"
                            class="font-medium text-primary hover:underline"
                        >
                            {{ contract.client_name }}
                        </Link>
                    </td>
                    <td class="hidden sm:table-cell">
                        {{ contract.template_name }}
                    </td>
                    <td>
                        <StatusBadge :status="contract.status" />
                    </td>
                    <td class="hidden sm:table-cell">
                        <span v-if="contract.created_at">{{
                            contract.created_at
                        }}</span>
                    </td>
                    <td>
                        <div class="flex flex-wrap items-center gap-2">
                            <Button as-child size="sm" variant="outline">
                                <Link :href="show(contract.id)">
                                    Ver detalle
                                </Link>
                            </Button>
                            <DeleteRecordButton
                                :url="destroy.url(contract.id)"
                                :confirm-message="`¿Eliminar el contrato de ${contract.client_name}?`"
                            />
                        </div>
                    </td>
                </tr>
            </tbody>
        </DataTable>

        <ListPagination :pagination="pagination" />
    </div>
</template>
