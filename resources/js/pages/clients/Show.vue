<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import DataTable from '@/components/DataTable.vue';
import DeleteRecordButton from '@/components/DeleteRecordButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index as clientsIndex } from '@/routes/clients';
import { store as storeContract } from '@/routes/clients/contracts';
import { destroy, show as showContract } from '@/routes/contracts';
import { index as templatesIndex } from '@/routes/templates';

const props = defineProps<{
    client: {
        id: number;
        name: string;
        email: string | null;
        phone: string | null;
    };
    contracts: Array<{
        id: number;
        status: string;
        template_name: string;
        created_at: string | null;
    }>;
    templates: Array<{ id: number; name: string }>;
}>();

const templateId = ref(String(props.templates[0]?.id ?? ''));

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
</script>

<template>
    <Head :title="client.name" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader :title="client.name">
            <template #meta>
                <p class="mt-1 text-sm text-muted-foreground">
                    <span v-if="client.email">{{ client.email }}</span>
                    <span v-if="client.email && client.phone"> · </span>
                    <span v-if="client.phone">{{ client.phone }}</span>
                </p>
            </template>
        </PageHeader>

        <div class="max-w-xl rounded-lg border bg-card p-4">
            <h2 class="mb-3 font-medium">Nuevo contrato</h2>
            <p
                v-if="templates.length === 0"
                class="text-sm text-muted-foreground"
            >
                Primero
                <Link :href="templatesIndex()" class="text-primary underline">
                    sube una plantilla</Link
                >.
            </p>
            <Form
                v-else
                v-bind="storeContract.form(client.id)"
                class="space-y-4"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="contract_template_id">Plantilla</Label>
                    <input
                        type="hidden"
                        name="contract_template_id"
                        :value="templateId"
                    />
                    <Select v-model="templateId">
                        <SelectTrigger id="contract_template_id" class="w-full">
                            <SelectValue placeholder="Elige una plantilla" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="template in templates"
                                :key="template.id"
                                :value="String(template.id)"
                            >
                                {{ template.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="errors.contract_template_id" />
                </div>
                <Button type="submit" :disabled="processing">
                    Generar contrato
                </Button>
            </Form>
        </div>

        <div class="space-y-3">
            <h2 class="font-medium">Contratos</h2>
            <EmptyState
                v-if="contracts.length === 0"
                title="Este cliente aún no tiene contratos. Crea el primero con el formulario de arriba."
            />
            <DataTable v-else>
                <thead>
                    <tr>
                        <th>Plantilla</th>
                        <th>Estado</th>
                        <th>Fecha</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="contract in contracts" :key="contract.id">
                        <td class="font-medium">
                            {{ contract.template_name }}
                        </td>
                        <td>
                            <StatusBadge :status="contract.status" />
                        </td>
                        <td>
                            <span v-if="contract.created_at">{{
                                contract.created_at
                            }}</span>
                        </td>
                        <td>
                            <div class="flex flex-wrap items-center gap-2">
                                <Button as-child size="sm" variant="outline">
                                    <Link :href="showContract(contract.id)">
                                        Ver detalle
                                    </Link>
                                </Button>
                                <DeleteRecordButton
                                    :url="destroy.url(contract.id)"
                                    :confirm-message="`¿Eliminar el contrato de ${contract.template_name}?`"
                                />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </div>
    </div>
</template>
