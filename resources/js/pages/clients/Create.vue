<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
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

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">Nuevo cliente</h1>
            <p class="text-sm text-muted-foreground">
                El correo y el teléfono son opcionales.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            class="max-w-xl space-y-4"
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
            <Button type="submit" :disabled="processing">Guardar cliente</Button>
        </Form>
    </div>
</template>
