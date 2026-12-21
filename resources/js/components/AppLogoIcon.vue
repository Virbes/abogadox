<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="10 6 50 50"
        fill="currentColor"
        :class="className"
        v-bind="$attrs"
        aria-hidden="true"
    >
        <path
            fill-rule="evenodd"
            d="M19 12H37L47 22V31.03A15 15 0 0 0 31.3 49H19a3 3 0 0 1-3-3V15a3 3 0 0 1 3-3ZM22 25H41V27.6H22ZM22 31H38V33.6H22ZM22 37H31V39.6H22Z"
        />
        <path
            fill-rule="evenodd"
            d="M46 35a11 11 0 1 0 0 22a11 11 0 1 0 0-22ZM40.2 46.6L42.1 44.7L44.8 47.4L50.4 41.4L52.4 43.3L44.8 51.4Z"
        />
    </svg>
</template>
