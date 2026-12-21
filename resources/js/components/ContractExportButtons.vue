<script setup lang="ts">
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { downloadFromUrl } from '@/lib/downloadFile';
import { download } from '@/routes/contracts';

const props = withDefaults(
    defineProps<{
        contractId: number;
        size?: 'default' | 'sm';
    }>(),
    {
        size: 'default',
    },
);

const downloading = ref<'docx' | 'pdf' | null>(null);

async function downloadContract(format: 'docx' | 'pdf'): Promise<void> {
    if (downloading.value) {
        return;
    }

    downloading.value = format;

    const url =
        format === 'pdf'
            ? download.url(props.contractId, { query: { format: 'pdf' } })
            : download.url(props.contractId);

    try {
        await downloadFromUrl(
            url,
            format === 'pdf' ? 'contrato.pdf' : 'contrato.docx',
        );
    } catch {
        toast.error(
            format === 'pdf'
                ? 'No se pudo generar el PDF.'
                : 'No se pudo descargar el Word.',
        );
    } finally {
        downloading.value = null;
    }
}
</script>

<template>
    <div class="flex flex-wrap gap-2">
        <Button
            type="button"
            :size="size"
            :disabled="downloading !== null"
            @click="downloadContract('docx')"
        >
            <Spinner v-if="downloading === 'docx'" />
            {{
                downloading === 'docx' ? 'Generando Word...' : 'Descargar Word'
            }}
        </Button>
        <Button
            type="button"
            variant="outline"
            :size="size"
            :disabled="downloading !== null"
            @click="downloadContract('pdf')"
        >
            <Spinner v-if="downloading === 'pdf'" />
            {{ downloading === 'pdf' ? 'Generando PDF...' : 'Descargar PDF' }}
        </Button>
    </div>
</template>
