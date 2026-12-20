<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { show as showClient } from '@/routes/clients';
import {
    download,
    index as contractsIndex,
    link,
} from '@/routes/contracts';

defineProps<{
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
        sample_text: string | null;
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

        <div v-if="form_request" class="space-y-3 rounded-xl border p-4">
            <h2 class="font-medium">Enlace para el cliente</h2>
            <p class="break-all text-sm">{{ form_request.url }}</p>
            <p class="text-sm text-muted-foreground">
                Vence el {{ form_request.expires_at }}
                <span v-if="form_request.submitted">
                    · Enviado el {{ form_request.submitted_at }}
                </span>
                <span v-else-if="form_request.expired"> · Vencido</span>
            </p>
            <div class="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    @click="copyLink(form_request.url)"
                >
                    Copiar enlace
                </Button>
                <Form v-bind="link.form(contract.id)">
                    <Button type="submit" variant="outline">
                        Generar enlace nuevo
                    </Button>
                </Form>
            </div>
        </div>

        <div class="rounded-xl border p-4">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="font-medium">Datos del contrato</h2>
                <Button v-if="contract.can_download" as-child>
                    <a :href="download.url(contract.id)">Descargar .docx</a>
                </Button>
            </div>
            <p
                v-if="fields.every((field) => !field.value)"
                class="text-sm text-muted-foreground"
            >
                El cliente todavía no ha enviado el formulario.
            </p>
            <dl v-else class="grid gap-3 md:grid-cols-2">
                <div v-for="field in fields" :key="field.name">
                    <dt class="text-xs text-muted-foreground">
                        {{ field.sample_text || field.label }}
                    </dt>
                    <dd class="text-sm">{{ field.value ?? '—' }}</dd>
                </div>
            </dl>
        </div>
    </div>
</template>
