<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    bulk,
    download as downloadContract,
    index as contractsIndex,
    show as showContract,
} from '@/routes/contracts';
import { sample, store, zip } from '@/routes/contracts/bulk';

const props = defineProps<{
    templates: Array<{ id: number; name: string }>;
    result: {
        created: Array<{ id: number; client_name: string }>;
        errors: Array<{ row: number; message: string }>;
    } | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Contratos',
                href: contractsIndex(),
            },
            {
                title: 'Excel',
                href: bulk(),
            },
        ],
    },
});

const templateId = ref(props.templates[0]?.id ?? 0);

const sampleUrl = computed(() =>
    templateId.value ? sample.url(templateId.value) : '',
);
</script>

<template>
    <Head title="Contratos desde Excel" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">Contratos desde Excel</h1>
            <p class="text-sm text-muted-foreground">
                Descarga el archivo de ejemplo, llena una fila por contrato y
                súbelo. La primera columna es el nombre del cliente. Las demás
                columnas usan el nombre de cada campo en el formulario. Cada
                fila válida genera un contrato listo para descargar.
            </p>
        </div>

        <div
            v-if="templates.length === 0"
            class="text-sm text-muted-foreground"
        >
            Primero sube una plantilla.
        </div>

        <div v-else class="max-w-xl space-y-4 rounded-xl border p-4">
            <div class="grid gap-2">
                <Label for="contract_template_id">Plantilla</Label>
                <select
                    id="contract_template_id"
                    v-model.number="templateId"
                    class="h-9 rounded-md border bg-background px-3 text-sm"
                >
                    <option
                        v-for="template in templates"
                        :key="template.id"
                        :value="template.id"
                    >
                        {{ template.name }}
                    </option>
                </select>
            </div>

            <Button v-if="sampleUrl" variant="outline" as-child>
                <a :href="sampleUrl">Descargar Excel de ejemplo</a>
            </Button>

            <Form
                v-bind="store.form()"
                class="space-y-4"
                v-slot="{ errors, processing }"
            >
                <input
                    type="hidden"
                    name="contract_template_id"
                    :value="templateId"
                />
                <div class="grid gap-2">
                    <Label for="file">Archivo Excel</Label>
                    <Input
                        id="file"
                        name="file"
                        type="file"
                        accept=".xlsx,.xls,.csv"
                        required
                    />
                    <InputError :message="errors.file" />
                    <InputError :message="errors.contract_template_id" />
                </div>
                <Button type="submit" :disabled="processing">
                    Generar contratos
                </Button>
            </Form>
        </div>

        <div v-if="result" class="space-y-4">
            <div
                v-if="result.errors.length > 0"
                class="rounded-xl border p-4"
            >
                <h2 class="mb-3 font-medium">Filas con error</h2>
                <ul class="space-y-1 text-sm">
                    <li v-for="error in result.errors" :key="error.row">
                        Fila {{ error.row }}: {{ error.message }}
                    </li>
                </ul>
            </div>

            <div
                v-if="result.created.length > 0"
                class="rounded-xl border p-4"
            >
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-medium">Contratos generados</h2>
                    <Button variant="outline" as-child>
                        <a :href="zip.url()">Descargar ZIP</a>
                    </Button>
                </div>
                <ul class="space-y-2 text-sm">
                    <li
                        v-for="contract in result.created"
                        :key="contract.id"
                        class="flex items-center justify-between gap-3"
                    >
                        <Link
                            :href="showContract(contract.id)"
                            class="hover:underline"
                        >
                            {{ contract.client_name }}
                        </Link>
                        <a
                            :href="downloadContract.url(contract.id)"
                            class="underline"
                        >
                            Descargar .docx
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
