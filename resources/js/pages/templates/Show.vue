<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { reactive } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { edit, index as templatesIndex } from '@/routes/templates';
import { update as updateFields } from '@/routes/templates/fields';

const props = defineProps<{
    template: {
        id: number;
        name: string;
        fields: Array<{
            name: string;
            label: string;
            type: string;
            sample_text: string | null;
            male_text?: string | null;
            female_text?: string | null;
        }>;
        contracts_count: number;
        created_at: string | null;
        can_edit_document: boolean;
    };
}>();

const fieldTypes = reactive(
    Object.fromEntries(
        props.template.fields.map((field) => [field.name, field.type]),
    ) as Record<string, string>,
);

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
</script>

<template>
    <Head :title="template.name" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader :title="template.name">
            <template #meta>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ template.fields.length }} campos ·
                    {{ template.contracts_count }} contratos
                    <span v-if="template.created_at">
                        · {{ template.created_at }}
                    </span>
                </p>
            </template>
            <template #actions>
                <Button as-child variant="outline">
                    <Link :href="templatesIndex()">Volver a plantillas</Link>
                </Button>
            </template>
        </PageHeader>

        <div class="rounded-lg border bg-card p-4">
            <h2 class="mb-1 font-medium">Editar plantilla</h2>
            <p class="mb-4 text-sm text-muted-foreground">
                Puedes cambiar el nombre y volver a revisar los campos del Word
                original. Si el documento cambió, sube el .docx nuevo.
            </p>
            <p
                v-if="!template.can_edit_document"
                class="text-sm text-muted-foreground"
            >
                Esta plantilla ya tiene contratos. Puedes cambiar los campos de
                abajo, pero no volver a revisar el documento.
            </p>
            <Form
                v-else
                v-bind="edit.form(template.id)"
                class="max-w-xl space-y-4"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="template-name">Nombre</Label>
                    <Input
                        id="template-name"
                        name="name"
                        :default-value="template.name"
                        required
                    />
                    <InputError :message="errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="template-file">Nuevo archivo .docx</Label>
                    <Input
                        id="template-file"
                        name="file"
                        type="file"
                        accept=".docx"
                    />
                    <p class="text-xs text-muted-foreground">
                        Si no subes un archivo, se vuelve a revisar el Word
                        original.
                    </p>
                    <InputError :message="errors.file" />
                </div>
                <Button type="submit" :disabled="processing">
                    Volver a revisar campos
                </Button>
            </Form>
        </div>

        <div class="rounded-lg border bg-card p-4">
            <h2 class="mb-3 font-medium">Campos</h2>
            <p
                v-if="template.fields.length === 0"
                class="text-sm text-muted-foreground"
            >
                Esta plantilla no tiene campos.
            </p>
            <Form
                v-else
                v-bind="updateFields.form(template.id)"
                class="space-y-3"
                v-slot="{ errors, processing }"
            >
                <div
                    v-for="(field, index) in template.fields"
                    :key="field.name"
                    class="grid gap-2 md:grid-cols-[180px_1fr]"
                >
                    <div>
                        <p class="text-sm font-medium">{{ field.name }}</p>
                        <p
                            v-if="field.sample_text"
                            class="text-xs text-muted-foreground"
                        >
                            {{ field.sample_text }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <input
                            type="hidden"
                            :name="`fields[${index}][name]`"
                            :value="field.name"
                        />
                        <input
                            type="hidden"
                            :name="`fields[${index}][type]`"
                            :value="fieldTypes[field.name]"
                        />
                        <div class="grid gap-1">
                            <Label :for="`label-${field.name}`">
                                Nombre en el formulario
                            </Label>
                            <Input
                                :id="`label-${field.name}`"
                                :name="`fields[${index}][label]`"
                                :default-value="field.label"
                                required
                            />
                        </div>
                        <div class="grid gap-1">
                            <Label :for="`type-${field.name}`">
                                Cómo se llena
                            </Label>
                            <Select v-model="fieldTypes[field.name]">
                                <SelectTrigger
                                    :id="`type-${field.name}`"
                                    class="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="text">
                                        Lo escribe la persona
                                    </SelectItem>
                                    <SelectItem value="gender">
                                        Según el género
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div
                            v-if="fieldTypes[field.name] === 'gender'"
                            class="grid gap-2 md:grid-cols-2"
                        >
                            <div class="grid gap-1">
                                <Label :for="`male-${field.name}`">
                                    Palabra para hombre
                                </Label>
                                <Input
                                    :id="`male-${field.name}`"
                                    :name="`fields[${index}][male_text]`"
                                    :default-value="field.male_text || 'el'"
                                    required
                                />
                            </div>
                            <div class="grid gap-1">
                                <Label :for="`female-${field.name}`">
                                    Palabra para mujer
                                </Label>
                                <Input
                                    :id="`female-${field.name}`"
                                    :name="`fields[${index}][female_text]`"
                                    :default-value="field.female_text || 'la'"
                                    required
                                />
                            </div>
                        </div>
                    </div>
                </div>
                <InputError :message="errors.fields" />
                <Button type="submit" :disabled="processing">
                    Guardar campos
                </Button>
            </Form>
        </div>
    </div>
</template>
