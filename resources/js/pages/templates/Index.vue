<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as templatesIndex, store } from '@/routes/templates';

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
        fields: Array<{
            name: string;
            label: string;
            type: string;
            sample_text: string | null;
        }>;
        created_at: string | null;
    }>;
}>();

const typeLabel: Record<string, string> = {
    date: 'Fecha',
    currency: 'Moneda',
    text: 'Texto',
};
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

        <div v-else class="space-y-4">
            <div
                v-for="template in templates"
                :key="template.id"
                class="rounded-xl border p-4"
            >
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-medium">{{ template.name }}</h2>
                    <span class="text-xs text-muted-foreground">{{
                        template.created_at
                    }}</span>
                </div>
                <ul class="grid gap-1 text-sm md:grid-cols-2">
                    <li v-for="field in template.fields" :key="field.name">
                        {{ field.name }}
                        <span class="text-muted-foreground">
                            · {{ typeLabel[field.type] ?? field.type }}
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
