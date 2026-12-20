<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirm, index as templatesIndex } from '@/routes/templates';

type Candidate = {
    id: string;
    text: string;
    occurrences: number;
    suggested_action: 'field' | 'fixed' | 'ignore';
};

type PreviewPart = {
    part: string;
    paragraphs: Array<{
        segments: Array<{
            text: string;
            candidate_id: string | null;
        }>;
    }>;
};

const props = defineProps<{
    draft: string;
    templateName: string;
    placeholders: string[];
    candidates: Candidate[];
    preview: PreviewPart[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Plantillas',
                href: templatesIndex(),
            },
            {
                title: 'Revisar campos',
                href: templatesIndex(),
            },
        ],
    },
});

const decisions = reactive(
    Object.fromEntries(
        props.candidates.map((candidate) => [
            candidate.id,
            {
                action: candidate.suggested_action,
                name: '',
                label: '',
            },
        ]),
    ) as Record<
        string,
        { action: Candidate['suggested_action']; name: string; label: string }
    >,
);

const partLabel = (part: string): string => {
    if (part.includes('header')) {
        return 'Encabezado';
    }

    if (part.includes('footer')) {
        return 'Pie de página';
    }

    return 'Contrato';
};

const fieldCount = computed(
    () =>
        Object.values(decisions).filter((decision) => decision.action === 'field')
            .length,
);

const displayText = (text: string): string => {
    if (text.trim() === '') {
        return '(espacio)';
    }

    return text;
};
</script>

<template>
    <Head title="Revisar plantilla" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">Revisar {{ templateName }}</h1>
            <p class="text-sm text-muted-foreground">
                Cada fragmento amarillo es un candidato. Ponle un nombre visible
                para el formulario y una clave interna en minúsculas con guion
                bajo. También puedes marcarlo como texto fijo o ignorarlo. El
                mismo texto repetido se trata como un solo campo.
            </p>
        </div>

        <p
            v-if="placeholders.length > 0"
            class="rounded-xl border p-4 text-sm"
        >
            El archivo ya trae estos marcadores:
            {{ placeholders.map((placeholder) => '${' + placeholder + '}').join(', ') }}
        </p>

        <Form
            v-bind="confirm.form(draft)"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <InputError :message="errors.decisions" />

            <div class="space-y-3">
                <div
                    v-for="candidate in candidates"
                    :key="candidate.id"
                    class="grid gap-3 rounded-xl border p-4 md:grid-cols-[1fr_160px_180px_220px]"
                >
                    <div>
                        <p class="whitespace-pre-wrap text-sm font-medium">
                            {{ displayText(candidate.text) }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Aparece {{ candidate.occurrences }}
                            {{
                                candidate.occurrences === 1 ? 'vez' : 'veces'
                            }}
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label :for="`action-${candidate.id}`">Qué hacer</Label>
                        <select
                            :id="`action-${candidate.id}`"
                            v-model="decisions[candidate.id].action"
                            :name="`decisions[${candidate.id}][action]`"
                            class="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                        >
                            <option value="field">Campo</option>
                            <option value="fixed">Texto fijo</option>
                            <option value="ignore">Ignorar</option>
                        </select>
                    </div>

                    <div class="grid gap-2">
                        <Label :for="`name-${candidate.id}`">Clave</Label>
                        <Input
                            :id="`name-${candidate.id}`"
                            v-model="decisions[candidate.id].name"
                            :name="`decisions[${candidate.id}][name]`"
                            :disabled="decisions[candidate.id].action !== 'field'"
                            placeholder="buyer_name"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label :for="`label-${candidate.id}`">
                            Nombre en el formulario
                        </Label>
                        <Input
                            :id="`label-${candidate.id}`"
                            v-model="decisions[candidate.id].label"
                            :name="`decisions[${candidate.id}][label]`"
                            :disabled="decisions[candidate.id].action !== 'field'"
                            :required="decisions[candidate.id].action === 'field'"
                            placeholder="Nombre del adquirente"
                        />
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="processing">
                    Guardar plantilla
                </Button>
                <Link
                    :href="templatesIndex()"
                    class="text-sm text-muted-foreground underline"
                >
                    Cancelar
                </Link>
                <span class="text-sm text-muted-foreground">
                    {{ fieldCount }} campos
                </span>
            </div>
        </Form>

        <div class="space-y-4">
            <h2 class="font-medium">Vista previa</h2>
            <div
                v-for="part in preview"
                :key="part.part"
                class="rounded-xl border p-4"
            >
                <p class="mb-3 text-xs tracking-wide text-muted-foreground uppercase">
                    {{ partLabel(part.part) }}
                </p>
                <div class="space-y-3 text-sm leading-6">
                    <p
                        v-for="(paragraph, paragraphIndex) in part.paragraphs"
                        :key="paragraphIndex"
                        class="whitespace-pre-wrap"
                    >
                        <template
                            v-for="(segment, segmentIndex) in paragraph.segments"
                            :key="segmentIndex"
                        >
                            <mark
                                v-if="segment.candidate_id"
                                class="rounded-sm bg-yellow-200 px-0.5 text-foreground"
                            >{{ segment.text }}</mark>
                            <span v-else>{{ segment.text }}</span>
                        </template>
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
