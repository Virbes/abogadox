<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import DeleteRecordButton from '@/components/DeleteRecordButton.vue';
import InputError from '@/components/InputError.vue';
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

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">Plantillas</h1>
            <p class="text-sm text-muted-foreground">
                Sube un .docx con el texto variable resaltado en amarillo. En el
                siguiente paso nombras cada campo. Si el archivo ya trae
                marcadores como ${client_name}, también se detectan.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            class="max-w-xl space-y-4 rounded-xl border p-4"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Nombre</Label>
                <Input id="name" name="name" required placeholder="Arrendamiento" />
                <InputError :message="errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="file">Archivo .docx</Label>
                <Input id="file" name="file" type="file" accept=".docx" required />
                <InputError :message="errors.file" />
            </div>
            <Button type="submit" :disabled="processing">Subir plantilla</Button>
        </Form>

        <div v-if="templates.length === 0" class="text-sm text-muted-foreground">
            Todavía no hay plantillas.
        </div>

        <div v-else class="overflow-hidden rounded-xl border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="px-4 py-3 font-medium">Nombre</th>
                        <th class="px-4 py-3 font-medium">Campos</th>
                        <th class="px-4 py-3 font-medium">Contratos</th>
                        <th class="px-4 py-3 font-medium">Fecha</th>
                        <th class="px-4 py-3 font-medium">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="template in templates"
                        :key="template.id"
                        class="border-t"
                    >
                        <td class="px-4 py-3 font-medium">
                            {{ template.name }}
                        </td>
                        <td class="px-4 py-3">
                            {{ template.fields_count }}
                        </td>
                        <td class="px-4 py-3">
                            {{ template.contracts_count }}
                        </td>
                        <td class="px-4 py-3">{{ template.created_at }}</td>
                        <td class="px-4 py-3">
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
            </table>
        </div>
    </div>
</template>
