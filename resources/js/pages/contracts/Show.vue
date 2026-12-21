<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { reactive } from 'vue';
import ContractExportButtons from '@/components/ContractExportButtons.vue';
import GenderChoice from '@/components/GenderChoice.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { show as showClient } from '@/routes/clients';
import { index as contractsIndex, link, update } from '@/routes/contracts';

const props = defineProps<{
    contract: {
        id: number;
        status: string;
        client: { id: number; name: string };
        template_name: string;
        can_download: boolean;
    };
    fields: Array<{
        name: string;
        label: string;
        type: string;
        sample_text: string | null;
        male_text: string | null;
        female_text: string | null;
        value: string | null;
    }>;
    form_request: {
        url: string;
        expires_at: string;
        submitted_at: string | null;
        expired: boolean;
        submitted: boolean;
    } | null;
}>();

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

const statusLabel: Record<string, string> = {
    draft: 'Borrador',
    pending_client: 'Pendiente del cliente',
    completed: 'Completado',
};

async function copyLink(url: string): Promise<void> {
    await navigator.clipboard.writeText(url);
}

const genderValues = reactive(
    Object.fromEntries(
        props.fields
            .filter((field) => field.type === 'gender')
            .map((field) => [field.name, field.value ?? '']),
    ) as Record<string, string>,
);
</script>

<template>
    <Head :title="`Contrato de ${contract.client.name}`" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">
                    Contrato de
                    <Link
                        :href="showClient(contract.client.id)"
                        class="hover:underline"
                    >
                        {{ contract.client.name }}
                    </Link>
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ contract.template_name }}
                </p>
            </div>
            <Badge variant="secondary">
                {{ statusLabel[contract.status] ?? contract.status }}
            </Badge>
        </div>

        <div class="space-y-3 rounded-xl border p-4">
            <h2 class="font-medium">Enlace para el cliente</h2>
            <template v-if="form_request">
                <p class="text-sm break-all">{{ form_request.url }}</p>
                <p class="text-sm text-muted-foreground">
                    Vence el {{ form_request.expires_at }}
                    <span v-if="form_request.submitted">
                        · Enviado el {{ form_request.submitted_at }}
                    </span>
                    <span v-else-if="form_request.expired"> · Vencido</span>
                </p>
            </template>
            <p v-else class="text-sm text-muted-foreground">
                Genera un enlace para que el cliente revise o complete los
                datos.
            </p>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="form_request"
                    type="button"
                    variant="outline"
                    @click="copyLink(form_request.url)"
                >
                    Copiar enlace
                </Button>
                <Form v-bind="link.form(contract.id)">
                    <Button type="submit" variant="outline">
                        {{
                            form_request?.submitted
                                ? 'Generar enlace para editar'
                                : 'Generar enlace nuevo'
                        }}
                    </Button>
                </Form>
            </div>
        </div>

        <div class="rounded-xl border p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-medium">Datos del contrato</h2>
                <ContractExportButtons
                    v-if="contract.can_download"
                    :contract-id="contract.id"
                />
            </div>
            <Form
                v-bind="update.form(contract.id)"
                class="space-y-4"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-4 md:grid-cols-2">
                    <div
                        v-for="field in fields"
                        :key="field.name"
                        class="grid gap-2"
                    >
                        <Label :for="field.name">{{ field.label }}</Label>
                        <GenderChoice
                            v-if="field.type === 'gender'"
                            :id="field.name"
                            :name="`data[${field.name}]`"
                            :male-text="field.male_text ?? ''"
                            :female-text="field.female_text ?? ''"
                            v-model="genderValues[field.name]"
                        />
                        <textarea
                            v-else
                            :id="field.name"
                            :name="`data[${field.name}]`"
                            rows="2"
                            required
                            class="min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm"
                            >{{ field.value ?? '' }}</textarea>
                        <InputError :message="errors[`data.${field.name}`]" />
                    </div>
                </div>
                <Button type="submit" :disabled="processing">
                    Guardar cambios
                </Button>
            </Form>
        </div>
    </div>
</template>
