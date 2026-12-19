<script setup lang="ts">
import { nextTick, useId, watch } from 'vue';
import DialogCloseBtn from './DialogCloseBtn.vue';
import {practiceActive} from '../guidedTour';
import { alertOpen } from '../alerts';
const props = withDefaults(defineProps<{
    modelValue: boolean;
    title: string;
    busy?: boolean;
    width?: number;
    modern?: boolean;
    bodyMinHeight?: number;
}>(), { busy: false, width: 600, modern:true });
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();
const titleId = useId();
let activator: HTMLElement | null = null;
watch(() => props.modelValue, async (open) => {
    if (open) {
        activator = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    } else {
        await nextTick();
        if (activator?.isConnected) activator.focus();
    }
});
function keepFocus(event: KeyboardEvent) {
    const card = event.currentTarget as HTMLElement;
    const focusable = Array.from(card.querySelectorAll<HTMLElement>('button, input, select, textarea, a[href], [tabindex]'))
        .filter(element => element.tabIndex >= 0 && !element.matches(':disabled') && element.getClientRects().length > 0);
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (!first || !last) return;
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}
</script>

<template>
    <VDialog :model-value="modelValue" :max-width="width" persistent :retain-focus="!alertOpen && !practiceActive" :aria-labelledby="titleId" scrollable
        @update:model-value="emit('update:modelValue', $event)">
        <VCard :style="bodyMinHeight?{minHeight:`min(${bodyMinHeight}px, calc(100dvh - 48px))`}:undefined" class="materialize-dialog" :class="{'modern-dialog':modern}" @keydown.tab="keepFocus" @keydown.esc.stop="!busy && emit('update:modelValue', false)">
            <VCardTitle class="d-flex align-center justify-space-between ga-4">
                <h2 :id="titleId" class="text-h5 font-weight-medium">{{$ui(title)}}</h2>
                <DialogCloseBtn variant="text" color="secondary" :aria-label="$ui('Tutup dialog')"
                    :disabled="busy" @click="emit('update:modelValue', false)" />
            </VCardTitle>
            <VCardText><slot /></VCardText>
        </VCard>
    </VDialog>
</template>

<style scoped>
.materialize-dialog{max-height:calc(100dvh - 48px);overflow:hidden}.materialize-dialog>:deep(.v-card-title){flex-shrink:0;padding:20px 24px}.materialize-dialog>:deep(.v-card-text){min-height:0;padding:20px 24px 28px;overflow-y:auto}.materialize-dialog :deep(.dialog-actions){display:flex;flex-wrap:wrap;align-items:center;gap:12px}.materialize-dialog :deep(.v-sheet){flex-shrink:0}.materialize-dialog :deep(form){min-width:0}.materialize-dialog :deep(.v-field){min-width:0}@media(max-width:599px){.materialize-dialog>:deep(.v-card-title),.materialize-dialog>:deep(.v-card-text){padding-inline:16px}}
.modern-dialog{border-radius:20px!important;border:1px solid rgba(var(--v-theme-on-surface),.10);box-shadow:0 24px 80px rgba(0,0,0,.22)!important}.modern-dialog>.v-card-title{background:linear-gradient(110deg,rgba(var(--v-theme-primary),.08),transparent);border-bottom:1px solid rgba(var(--v-theme-on-surface),.08);padding:24px!important;gap:16px}.modern-dialog>.v-card-title h2{white-space:normal;overflow-wrap:anywhere;line-height:1.4;min-width:0;margin-inline-end:36px}.modern-dialog>.v-card-title button{flex-shrink:0}.modern-dialog>.v-card-text{padding-top:24px!important}.modern-dialog :deep(.v-field){border-radius:10px}.modern-dialog :deep(.v-alert),.modern-dialog :deep(.v-sheet[rounded]){border-radius:12px}.modern-dialog :deep(.v-table){border-radius:12px}.modern-dialog :deep(form>.dialog-actions){padding-top:16px;border-top:1px solid rgba(var(--v-theme-on-surface),.08)}
</style>
