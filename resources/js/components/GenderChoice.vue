<script setup lang="ts">
import { computed } from 'vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

const props = defineProps<{
    id: string;
    name: string;
    maleText: string;
    femaleText: string;
    modelValue: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const selected = computed({
    get: (): string => {
        const value = props.modelValue.trim().toLowerCase();

        if (
            value === props.maleText.trim().toLowerCase() ||
            value === 'hombre'
        ) {
            return props.maleText;
        }

        if (
            value === props.femaleText.trim().toLowerCase() ||
            value === 'mujer'
        ) {
            return props.femaleText;
        }

        return '';
    },
    set: (value: string) => emit('update:modelValue', value),
});
</script>

<template>
    <div class="grid gap-2">
        <input type="hidden" :name="name" :value="selected" />
        <Select v-model="selected">
            <SelectTrigger :id="id" class="w-full">
                <SelectValue placeholder="Elige hombre o mujer" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem :value="maleText">Hombre</SelectItem>
                <SelectItem :value="femaleText">Mujer</SelectItem>
            </SelectContent>
        </Select>
    </div>
</template>
