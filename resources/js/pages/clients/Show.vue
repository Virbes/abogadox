<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import DeleteRecordButton from '@/components/DeleteRecordButton.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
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
            <div v-else class="overflow-hidden rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="px-4 py-3 font-medium">Plantilla</th>
                            <th class="px-4 py-3 font-medium">Estado</th>
                            <th class="px-4 py-3 font-medium">Fecha</th>
                            <th class="px-4 py-3 font-medium">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="contract in contracts"
                            :key="contract.id"
                            class="border-t"
                        >
                            <td class="px-4 py-3 font-medium">
                                {{ contract.template_name }}
                            </td>
                            <td class="px-4 py-3">
                                <Badge variant="secondary">
                                    {{
                                        statusLabel[contract.status] ??
                                        contract.status
                                    }}
                                </Badge>
                            </td>
                            <td class="px-4 py-3">{{ contract.created_at }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Button
                                        as-child
                                        size="sm"
                                        variant="outline"
                                    >
                                        <Link :href="showContract(contract.id)">
                                            Ver detalle
                                        </Link>
                                    </Button>
                                    <DeleteRecordButton
                                        :url="destroy.url(contract.id)"
                                        confirm-message="¿Eliminar este contrato?"
                                    />
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
