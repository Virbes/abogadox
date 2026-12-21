<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as usersIndex, update } from '@/routes/users';

defineProps<{
    user: {
        id: number;
        name: string;
        email: string;
        is_admin: boolean;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Usuarios',
                href: usersIndex(),
            },
            {
                title: 'Editar usuario',
                href: usersIndex(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Editar usuario" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader
            title="Editar usuario"
            :description="
                user.is_admin
                    ? 'Actualiza el nombre, el correo o la contraseña. Esta cuenta es administrador.'
                    : 'Actualiza el nombre, el correo o la contraseña.'
            "
        />

        <Form
            v-bind="update.form(user.id)"
            class="max-w-xl space-y-4 rounded-lg border bg-card p-4"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Nombre</Label>
                <Input
                    id="name"
                    name="name"
                    required
                    :default-value="user.name"
                />
                <InputError :message="errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="email">Correo</Label>
                <Input
                    id="email"
                    name="email"
                    type="email"
                    required
                    :default-value="user.email"
                />
                <InputError :message="errors.email" />
            </div>
            <div class="grid gap-2">
                <Label for="password">Nueva contraseña</Label>
                <Input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="new-password"
                />
                <p class="text-sm text-muted-foreground">
                    Déjala vacía si no quieres cambiarla.
                </p>
                <InputError :message="errors.password" />
            </div>
            <div class="grid gap-2">
                <Label for="password_confirmation">Confirmar contraseña</Label>
                <Input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    autocomplete="new-password"
                />
                <InputError :message="errors.password_confirmation" />
            </div>
            <Button type="submit" :disabled="processing"
                >Guardar cambios</Button
            >
        </Form>
    </div>
</template>
