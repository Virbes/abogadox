<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { login } from '@/routes';

defineOptions({
    layout: {
        title: 'Registro cerrado',
        description: 'Solo el abogado puede iniciar sesión.',
    },
});
</script>

<template>
    <Head title="Registro cerrado" />

    <p class="text-center text-sm text-muted-foreground">
        El registro público está deshabilitado.
        <TextLink :href="login()">Iniciar sesión</TextLink>
    </p>
</template>
