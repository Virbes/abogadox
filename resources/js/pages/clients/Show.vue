<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { index as clientsIndex } from '@/routes/clients';
import { store as storeContract } from '@/routes/clients/contracts';
import { show as showContract } from '@/routes/contracts';
import { index as templatesIndex } from '@/routes/templates';

defineProps<{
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

const statusLabel: Record<string, string> = {
    draft: 'Borrador',
    pending_client: 'Pendiente del cliente',
    completed: 'Completado',
};
</script>

<template>
    <Head :title="client.name" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">{{ client.name }}</h1>
            <p class="text-sm text-muted-foreground">
                {{ client.email ?? 'Sin correo' }} ·
                {{ client.phone ?? 'Sin teléfono' }}
            </p>
        </div>

        <div class="max-w-xl rounded-xl border p-4">
            <h2 class="mb-3 font-medium">Nuevo contrato</h2>
            <p
                v-if="templates.length === 0"
                class="text-sm text-muted-foreground"
            >
                Primero
                <Link :href="templatesIndex()" class="underline">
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
                    <select
                        id="contract_template_id"
                        name="contract_template_id"
                        class="h-9 rounded-md border bg-background px-3 text-sm"
                        required
                    >
                        <option
                            v-for="template in templates"
                            :key="template.id"
                            :value="template.id"
                        >
                            {{ template.name }}
                        </option>
                    </select>
                    <InputError :message="errors.contract_template_id" />
                </div>
                <Button type="submit" :disabled="processing">
                    Crear contrato y generar enlace
                </Button>
            </Form>
        </div>

        <div>
            <h2 class="mb-3 font-medium">Contratos</h2>
            <p
                v-if="contracts.length === 0"
                class="text-sm text-muted-foreground"
            >
                Este cliente todavía no tiene contratos.
            </p>
            <div v-else class="space-y-2">
                <Link
                    v-for="contract in contracts"
                    :key="contract.id"
                    :href="showContract(contract.id)"
                    class="flex items-center justify-between rounded-xl border px-4 py-3 hover:bg-muted/40"
                >
                    <span>
                        {{ contract.template_name }} ·
                        {{ contract.created_at }}
                    </span>
                    <Badge variant="secondary">
                        {{ statusLabel[contract.status] ?? contract.status }}
                    </Badge>
                </Link>
            </div>
        </div>
    </div>
</template>
