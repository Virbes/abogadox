<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index as clientsIndex, store } from '@/routes/clients';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Clientes',
                href: clientsIndex(),
            },
            {
                title: 'Nuevo cliente',
                href: create(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Nuevo cliente" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader
            title="Nuevo cliente"
            description="El correo y el teléfono son opcionales."
        />

        <Form
            v-bind="store.form()"
            class="max-w-xl space-y-4 rounded-lg border bg-card p-4"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Nombre</Label>
                <Input id="name" name="name" required />
                <InputError :message="errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="email">Correo</Label>
                <Input id="email" name="email" type="email" />
                <InputError :message="errors.email" />
            </div>
            <div class="grid gap-2">
                <Label for="phone">Teléfono</Label>
                <Input id="phone" name="phone" />
                <InputError :message="errors.phone" />
            </div>
            <Button type="submit" :disabled="processing"
                >Guardar cliente</Button
            >
        </Form>
    </div>
</template>
