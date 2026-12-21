<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import ContractExportButtons from '@/components/ContractExportButtons.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { downloadFromUrl } from '@/lib/downloadFile';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    bulk,
    index as contractsIndex,
    show as showContract,
} from '@/routes/contracts';
import { sample, store, zip } from '@/routes/contracts/bulk';
import { index as templatesIndex } from '@/routes/templates';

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
const downloadingZip = ref<'docx' | 'pdf' | null>(null);

const sampleUrl = computed(() =>
    templateId.value ? sample.url(templateId.value) : '',
);

async function downloadZip(format: 'docx' | 'pdf'): Promise<void> {
    if (downloadingZip.value) {
        return;
    }

    downloadingZip.value = format;

    const url =
        format === 'pdf' ? zip.url({ query: { format: 'pdf' } }) : zip.url();

    try {
        await downloadFromUrl(
            url,
            format === 'pdf' ? 'contratos-pdf.zip' : 'contratos.zip',
        );
    } catch {
        toast.error(
            format === 'pdf'
                ? 'No se pudo generar el ZIP en PDF.'
                : 'No se pudo descargar el ZIP.',
        );
    } finally {
        downloadingZip.value = null;
    }
}
</script>

<template>
    <Head title="Contratos desde Excel" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader title="Excel" />

        <EmptyState
            v-if="templates.length === 0"
            title="Aún no hay plantillas. Sube una para generar contratos desde Excel."
        >
            <Button as-child>
                <Link :href="templatesIndex()">Ir a plantillas</Link>
            </Button>
        </EmptyState>

        <div v-else class="max-w-xl space-y-4 rounded-lg border bg-card p-4">
            <div class="grid gap-2">
                <Label for="contract_template_id">Plantilla</Label>
                <Select
                    :model-value="String(templateId)"
                    @update:model-value="templateId = Number($event)"
                >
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
                class="rounded-lg border bg-card p-4"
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
                class="rounded-lg border bg-card p-4"
            >
                <div
                    class="mb-3 flex flex-wrap items-center justify-between gap-3"
                >
                    <h2 class="font-medium">Contratos generados</h2>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="downloadingZip !== null"
                            @click="downloadZip('docx')"
                        >
                            <Spinner v-if="downloadingZip === 'docx'" />
                            {{
                                downloadingZip === 'docx'
                                    ? 'Generando ZIP Word...'
                                    : 'Descargar ZIP Word'
                            }}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="downloadingZip !== null"
                            @click="downloadZip('pdf')"
                        >
                            <Spinner v-if="downloadingZip === 'pdf'" />
                            {{
                                downloadingZip === 'pdf'
                                    ? 'Generando ZIP PDF...'
                                    : 'Descargar ZIP PDF'
                            }}
                        </Button>
                    </div>
                </div>
                <ul class="space-y-2 text-sm">
                    <li
                        v-for="contract in result.created"
                        :key="contract.id"
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <Link
                            :href="showContract(contract.id)"
                            class="text-primary hover:underline"
                        >
                            {{ contract.client_name }}
                        </Link>
                        <ContractExportButtons
                            :contract-id="contract.id"
                            size="sm"
                        />
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
