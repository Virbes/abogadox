<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index as usersIndex, store } from '@/routes/users';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Usuarios',
                href: usersIndex(),
            },
            {
                title: 'Nuevo usuario',
                href: create(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Nuevo usuario" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader
            title="Nuevo usuario"
            description="El usuario podrá usar todo el sistema, excepto este módulo."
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
                <Input id="email" name="email" type="email" required />
                <InputError :message="errors.email" />
            </div>
            <div class="grid gap-2">
                <Label for="password">Contraseña</Label>
                <Input
                    id="password"
                    name="password"
                    type="password"
                    required
                    autocomplete="new-password"
                />
                <InputError :message="errors.password" />
            </div>
            <div class="grid gap-2">
                <Label for="password_confirmation">Confirmar contraseña</Label>
                <Input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    required
                    autocomplete="new-password"
                />
                <InputError :message="errors.password_confirmation" />
            </div>
            <Button type="submit" :disabled="processing"
                >Guardar usuario</Button
            >
        </Form>
    </div>
</template>
