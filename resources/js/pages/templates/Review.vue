<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    confirm,
    index as templatesIndex,
    show as showTemplate,
} from '@/routes/templates';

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

type Decision = {
    action: Candidate['suggested_action'];
    name: string;
    label: string;
    fill_mode: 'user' | 'gender';
    male_text: string;
    female_text: string;
};

const props = defineProps<{
    draft: string;
    templateName: string;
    placeholders: string[];
    candidates: Candidate[];
    preview: PreviewPart[];
    editingTemplateId: number | null;
    existingFields: Array<{
        name: string;
        label: string;
        type: string;
        sample_text: string | null;
        male_text: string | null;
        female_text: string | null;
    }>;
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

const genderPair = (text: string): { male: string; female: string } | null => {
    const trimmed = text.trim();
    const lower = trimmed.toLowerCase();
    const pairs: Record<string, { male: string; female: string }> = {
        el: { male: 'el', female: 'la' },
        la: { male: 'el', female: 'la' },
        los: { male: 'los', female: 'las' },
        las: { male: 'los', female: 'las' },
    };
    const pair = pairs[lower];

    if (!pair) {
        return null;
    }

    const matchCase = (word: string): string => {
        if (trimmed === trimmed.toUpperCase()) {
            return word.toUpperCase();
        }

        if (trimmed[0] === trimmed[0]?.toUpperCase()) {
            return word[0].toUpperCase() + word.slice(1);
        }

        return word;
    };

    return {
        male: matchCase(pair.male),
        female: matchCase(pair.female),
    };
};

const decisions = reactive(
    Object.fromEntries(
        props.candidates.map((candidate) => {
            const existing = props.existingFields.find(
                (field) => field.sample_text === candidate.text,
            );
            const pair = genderPair(candidate.text);

            return [
                candidate.id,
                {
                    action: existing ? 'field' : candidate.suggested_action,
                    name: existing?.name ?? '',
                    label: existing?.label ?? '',
                    fill_mode:
                        existing?.type === 'gender' || (!existing && pair)
                            ? 'gender'
                            : 'user',
                    male_text: existing?.male_text ?? pair?.male ?? '',
                    female_text: existing?.female_text ?? pair?.female ?? '',
                },
            ];
        }),
    ) as Record<string, Decision>,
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
        Object.values(decisions).filter(
            (decision) => decision.action === 'field',
        ).length,
);

const displayText = (text: string): string => {
    if (text.trim() === '') {
        return '(espacio)';
    }

    return text;
};

const slugFromLabel = (label: string): string => {
    const slug = label
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '');

    if (slug === '') {
        return '';
    }

    const key = /^[a-z]/.test(slug) ? slug : `campo_${slug}`;

    return key.slice(0, 64);
};

const syncFieldKeys = (): void => {
    const used = new Set<string>();

    for (const candidate of props.candidates) {
        const decision = decisions[candidate.id];

        if (decision.action !== 'field') {
            if (decision.name !== '') {
                decision.name = '';
            }
            continue;
        }

        if (
            decision.fill_mode === 'gender' &&
            decision.male_text === '' &&
            decision.female_text === ''
        ) {
            const pair = genderPair(candidate.text);
            decision.male_text = pair?.male ?? '';
            decision.female_text = pair?.female ?? candidate.text.trim();
        }

        const base = slugFromLabel(decision.label);

        if (base === '') {
            if (decision.name !== '') {
                decision.name = '';
            }
            continue;
        }

        let name = base;
        let suffix = 2;

        while (used.has(name)) {
            const ending = `_${suffix}`;
            name = `${base.slice(0, 64 - ending.length)}${ending}`;
            suffix += 1;
        }

        used.add(name);

        if (decision.name !== name) {
            decision.name = name;
        }
    }
};

watch(decisions, syncFieldKeys, { deep: true, immediate: true });
</script>

<template>
    <Head title="Revisar plantilla" />

    <div class="flex h-full flex-1 flex-col gap-6 px-4 py-6 md:px-6">
        <PageHeader
            :title="`Revisar ${templateName}`"
            :description="
                editingTemplateId
                    ? 'Estás editando esta plantilla. Al guardar se reemplazan sus campos.'
                    : undefined
            "
        />

        <p
            v-if="placeholders.length > 0"
            class="rounded-lg border bg-card p-4 text-sm"
        >
            El archivo ya trae estos marcadores:
            {{
                placeholders
                    .map((placeholder) => '${' + placeholder + '}')
                    .join(', ')
            }}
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
                    class="space-y-3 rounded-lg border bg-card p-4"
                >
                    <div
                        class="grid gap-3 md:grid-cols-[1fr_160px_220px_180px]"
                    >
                        <div>
                            <p class="text-sm font-medium whitespace-pre-wrap">
                                {{ displayText(candidate.text) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Aparece {{ candidate.occurrences }}
                                {{
                                    candidate.occurrences === 1
                                        ? 'vez'
                                        : 'veces'
                                }}
                            </p>
                        </div>

                        <div class="grid gap-2">
                            <Label :for="`action-${candidate.id}`"
                                >Qué hacer</Label
                            >
                            <input
                                type="hidden"
                                :name="`decisions[${candidate.id}][action]`"
                                :value="decisions[candidate.id].action"
                            />
                            <Select v-model="decisions[candidate.id].action">
                                <SelectTrigger
                                    :id="`action-${candidate.id}`"
                                    class="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="field">Campo</SelectItem>
                                    <SelectItem value="fixed"
                                        >Texto fijo</SelectItem
                                    >
                                    <SelectItem value="ignore"
                                        >Ignorar</SelectItem
                                    >
                                </SelectContent>
                            </Select>
                        </div>

                        <div class="grid gap-2">
                            <Label :for="`label-${candidate.id}`">
                                Nombre en el formulario
                            </Label>
                            <Input
                                :id="`label-${candidate.id}`"
                                v-model="decisions[candidate.id].label"
                                :name="`decisions[${candidate.id}][label]`"
                                :disabled="
                                    decisions[candidate.id].action !== 'field'
                                "
                                :required="
                                    decisions[candidate.id].action === 'field'
                                "
                                placeholder="Nombre del adquirente"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label :for="`name-${candidate.id}`">Clave</Label>
                            <input
                                type="hidden"
                                :name="`decisions[${candidate.id}][name]`"
                                :value="decisions[candidate.id].name"
                            />
                            <Input
                                :id="`name-${candidate.id}`"
                                :model-value="decisions[candidate.id].name"
                                readonly
                                tabindex="-1"
                                class="bg-muted/40"
                                placeholder="nombre_del_adquirente"
                            />
                        </div>
                    </div>

                    <div
                        v-if="decisions[candidate.id].action === 'field'"
                        class="grid gap-3 md:grid-cols-[220px_1fr_1fr]"
                    >
                        <div class="grid gap-2">
                            <Label :for="`fill-${candidate.id}`"
                                >Cómo se llena</Label
                            >
                            <input
                                type="hidden"
                                :name="`decisions[${candidate.id}][fill_mode]`"
                                :value="decisions[candidate.id].fill_mode"
                            />
                            <Select v-model="decisions[candidate.id].fill_mode">
                                <SelectTrigger
                                    :id="`fill-${candidate.id}`"
                                    class="w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="user"
                                        >Lo escribe la persona</SelectItem
                                    >
                                    <SelectItem value="gender"
                                        >Según el género</SelectItem
                                    >
                                </SelectContent>
                            </Select>
                        </div>
                        <div
                            v-if="
                                decisions[candidate.id].fill_mode === 'gender'
                            "
                            class="grid gap-2"
                        >
                            <Label :for="`male-${candidate.id}`"
                                >Palabra para hombre</Label
                            >
                            <Input
                                :id="`male-${candidate.id}`"
                                v-model="decisions[candidate.id].male_text"
                                :name="`decisions[${candidate.id}][male_text]`"
                                required
                                placeholder="el"
                            />
                        </div>
                        <div
                            v-if="
                                decisions[candidate.id].fill_mode === 'gender'
                            "
                            class="grid gap-2"
                        >
                            <Label :for="`female-${candidate.id}`"
                                >Palabra para mujer</Label
                            >
                            <Input
                                :id="`female-${candidate.id}`"
                                v-model="decisions[candidate.id].female_text"
                                :name="`decisions[${candidate.id}][female_text]`"
                                required
                                placeholder="la"
                            />
                        </div>
                    </div>
                    <input
                        v-else
                        type="hidden"
                        :name="`decisions[${candidate.id}][fill_mode]`"
                        value="user"
                    />
                </div>
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="processing">
                    Guardar plantilla
                </Button>
                <Link
                    :href="
                        editingTemplateId
                            ? showTemplate(editingTemplateId)
                            : templatesIndex()
                    "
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
                class="rounded-lg border bg-card p-4"
            >
                <p class="mb-3 text-xs text-muted-foreground">
                    {{ partLabel(part.part) }}
                </p>
                <div class="space-y-3 text-sm leading-6">
                    <p
                        v-for="(paragraph, paragraphIndex) in part.paragraphs"
                        :key="paragraphIndex"
                        class="whitespace-pre-wrap"
                    >
                        <template
                            v-for="(
                                segment, segmentIndex
                            ) in paragraph.segments"
                            :key="segmentIndex"
                        >
                            <mark
                                v-if="segment.candidate_id"
                                class="rounded-sm bg-yellow-200 px-0.5 text-black"
                                >{{ segment.text }}</mark
                            >
                            <span v-else>{{ segment.text }}</span>
                        </template>
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
