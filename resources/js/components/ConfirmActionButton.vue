<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

const props = withDefaults(
    defineProps<{
        label: string;
        title: string;
        description: string;
        confirmLabel?: string;
        tone?: 'default' | 'destructive';
    }>(),
    {
        confirmLabel: 'Confirmar',
        tone: 'default',
    },
);

const emit = defineEmits<{
    confirm: [];
}>();

const open = ref(false);

function confirm(): void {
    open.value = false;
    emit('confirm');
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button
                type="button"
                size="sm"
                variant="ghost"
                :class="
                    props.tone === 'destructive'
                        ? 'text-destructive hover:bg-destructive/10 hover:text-destructive'
                        : ''
                "
            >
                {{ label }}
            </Button>
        </DialogTrigger>
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>{{ description }}</DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="outline">Cancelar</Button>
                </DialogClose>
                <Button
                    type="button"
                    variant="ghost"
                    :class="
                        props.tone === 'destructive'
                            ? 'text-destructive hover:bg-destructive/10 hover:text-destructive'
                            : ''
                    "
                    @click="confirm"
                >
                    {{ confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
