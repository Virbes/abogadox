<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { reactive } from 'vue';
import GenderChoice from '@/components/GenderChoice.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/public-forms';

const props = defineProps<{
    token: string;
    client_name: string;
    editing: boolean;
    fields: Array<{
        name: string;
        label: string;
        type: string;
        sample_text: string | null;
        male_text: string | null;
        female_text: string | null;
        value: string;
    }>;
}>();

const genderValues = reactive(
    Object.fromEntries(
        props.fields
            .filter((field) => field.type === 'gender')
            .map((field) => [field.name, field.value]),
    ) as Record<string, string>,
);
</script>

<template>
    <Head title="Formulario de contrato" />

    <div class="rounded-lg border bg-card p-4 sm:p-6">
        <h1 class="text-2xl sm:text-3xl">Datos para tu contrato</h1>
        <p class="mt-1 text-sm text-muted-foreground">
            <template v-if="editing">
                {{ client_name }}, revisa y corrige los datos. Luego envía el
                formulario.
            </template>
            <template v-else>
                {{ client_name }}, completa los campos y envía el formulario.
            </template>
        </p>

        <Form
            v-bind="store.form(token)"
            class="mt-6 space-y-4"
            v-slot="{ errors, processing }"
        >
            <div v-for="field in fields" :key="field.name" class="grid gap-2">
                <Label :for="field.name">{{ field.label }}</Label>
                <p
                    v-if="field.sample_text"
                    class="text-xs text-muted-foreground"
                >
                    Ejemplo: {{ field.sample_text }}
                </p>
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
                    class="min-h-16 w-full rounded-sm border border-input bg-card px-3 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >{{ field.value }}</textarea>
                <InputError :message="errors[`data.${field.name}`]" />
            </div>
            <Button type="submit" class="w-full" :disabled="processing">
                {{ editing ? 'Guardar cambios' : 'Enviar datos' }}
            </Button>
        </Form>
    </div>
</template>
