<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    action: string;
    search: string;
    placeholder: string;
}>();

const query = ref(props.search);

watch(
    () => props.search,
    (value) => {
        query.value = value;
    },
);

function submit(): void {
    router.get(
        props.action,
        query.value.trim() === '' ? {} : { search: query.value.trim() },
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <form class="flex flex-col gap-2 sm:flex-row" @submit.prevent="submit">
        <Input
            v-model="query"
            type="search"
            :placeholder="placeholder"
            class="sm:max-w-sm"
        />
        <Button type="submit" variant="outline">Buscar</Button>
    </form>
</template>
