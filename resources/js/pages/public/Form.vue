<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/public-forms';

defineProps<{
    token: string;
    client_name: string;
    fields: Array<{
        name: string;
        label: string;
        sample_text: string | null;
    }>;
}>();
</script>

<template>
    <Head title="Formulario de contrato" />

    <div class="rounded-xl border bg-card p-6 shadow-sm">
        <h1 class="text-xl font-semibold">Datos para tu contrato</h1>
        <p class="mt-1 text-sm text-muted-foreground">
            {{ client_name }}, completa los campos y envía el formulario.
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
                <textarea
                    :id="field.name"
                    :name="`data[${field.name}]`"
                    rows="2"
                    required
                    class="border-input min-h-16 w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                />
                <InputError :message="errors[`data.${field.name}`]" />
            </div>
            <Button type="submit" class="w-full" :disabled="processing">
                Enviar datos
            </Button>
        </Form>
    </div>
</template>
