<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import DataTable from '@/components/DataTable.vue';
import DeleteRecordButton from '@/components/DeleteRecordButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    destroy,
    index as templatesIndex,
    show,
    store,
} from '@/routes/templates';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Plantillas',
                href: templatesIndex(),
            },
        ],
    },
});

defineProps<{
    templates: Array<{
        id: number;
        name: string;
        fields_count: number;
        contracts_count: number;
        created_at: string | null;
    }>;
}>();
</script>

<template>
    <Head title="Plantillas" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader
            title="Plantillas"
        />

        <Form
            v-bind="store.form()"
            class="max-w-xl space-y-4 rounded-lg border bg-card p-4"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Nombre</Label>
                <Input
                    id="name"
                    name="name"
                    required
                    placeholder="Arrendamiento"
                />
                <InputError :message="errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="file">Archivo .docx</Label>
                <Input
                    id="file"
                    name="file"
                    type="file"
                    accept=".docx"
                    required
                />
                <InputError :message="errors.file" />
            </div>
            <Button type="submit" :disabled="processing"
                >Subir plantilla</Button
            >
        </Form>

        <EmptyState
            v-if="templates.length === 0"
            title="Aún no hay plantillas. Sube el primer archivo .docx."
        />

        <DataTable v-else>
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th class="hidden sm:table-cell">Campos</th>
                    <th class="hidden sm:table-cell">Contratos</th>
                    <th class="hidden md:table-cell">Fecha</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="template in templates" :key="template.id">
                    <td class="font-medium">{{ template.name }}</td>
                    <td class="hidden sm:table-cell">
                        {{ template.fields_count }}
                    </td>
                    <td class="hidden sm:table-cell">
                        {{ template.contracts_count }}
                    </td>
                    <td class="hidden md:table-cell">
                        <span v-if="template.created_at">{{
                            template.created_at
                        }}</span>
                    </td>
                    <td>
                        <div class="flex flex-wrap items-center gap-2">
                            <Button as-child size="sm" variant="outline">
                                <Link :href="show(template.id)">
                                    Ver detalle
                                </Link>
                            </Button>
                            <DeleteRecordButton
                                :url="destroy.url(template.id)"
                                :confirm-message="`¿Eliminar la plantilla ${template.name}?`"
                            />
                        </div>
                    </td>
                </tr>
            </tbody>
        </DataTable>
    </div>
</template>
