<script setup lang="ts">
import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import { useLiveFilters } from './useLiveFilters';
import { useArrayPagination } from './useArrayPagination';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { catalogRequest, type AddonGroup, type AddonOption } from './catalogApi';
import { useMerchantContext } from './merchantContext';
import { usePreferences } from './preferences';
import { notify, confirmDelete } from './alerts';
import type { InventoryChoice } from './productConfiguration';
import FormDialog from './materialize/FormDialog.vue';

const context = useMerchantContext();
const { t } = usePreferences();
const active = computed(() => context.context?.active_merchant_id);
const groups = ref<AddonGroup[]>([]);
const dialogOpen = ref(false);
const editing = ref<number>();
const expandedOptions = ref<number[]>([0]);
function addOption() { draft.value.options.push(newOption()); expandedOptions.value = [draft.value.options.length - 1]; }
const busy = ref(false);
const loaded = ref(false);
const error = ref('');
const dialogError = ref('');
const draft = ref<Omit<AddonGroup, 'id'>>({ name: '', min_selections: 0, max_selections: 1, is_active: true, options: [] });
const inventory = ref<InventoryChoice[]>([]), units = ref<{ code: string; name: string }[]>([]), stockSearch = ref('');
const newOption = (): AddonOption => ({ name: '', price_delta: '0', unit: 'pcs', components: [], is_active: true });
async function findInventory() {
    if (!active.value) return;
    try { const params = new URLSearchParams({ q: stockSearch.value }); for (const item of draft.value.options.flatMap(option => option.components ?? [])) if (item.inventory_item_id) params.append('ids[]', String(item.inventory_item_id));
        const response = await catalogRequest(active.value, 'inventory-options?' + params); if (!response.ok) throw new Error('Pilihan persediaan gagal dimuat.'); const data = await response.json(); inventory.value = data.inventory; units.value = data.units;
    } catch (e) { await notify('error', (e as Error).message); }
}

async function load() {
    if (!active.value) return;
    busy.value = true;
    try {
        const response = await catalogRequest(active.value, 'addon-groups');
        if (!response.ok) throw new Error();
        groups.value = (await response.json()).groups;
        loaded.value = true;
        error.value = '';
    } catch {
        error.value = t('Grup add-on gagal dimuat.', 'Could not load add-on groups.');
    } finally {
        busy.value = false;
    }
}

function open(group?: AddonGroup) {
    editing.value = group?.id;
    draft.value = group ? {
        name: group.name, min_selections: group.min_selections, max_selections: group.max_selections,
        is_active: group.is_active, options: group.options.map((option) => ({ ...option, components: (option.components ?? []).map(item => ({ ...item })) })),
    } : { name: '', min_selections: 0, max_selections: 1, is_active: true, options: [newOption()] };
    dialogError.value = '';
    expandedOptions.value = [0];
    dialogOpen.value = true; stockSearch.value = ''; void findInventory();
}

async function removeGroup(group: AddonGroup) {
    if (!active.value || busy.value || !await confirmDelete('Hapus grup ' + group.name + ' dari katalog? Riwayat transaksi tetap disimpan.')) return;
    busy.value = true;
    try { const response = await catalogRequest(active.value, 'addon-groups/' + group.id, 'DELETE'); if (!response.ok) { const data = await response.json(); throw new Error(data.message || 'Grup gagal dihapus.'); } await load(); await notify('success', 'Grup add-on dihapus.'); } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; }
}
async function removeOption(index: number) {
    const option = draft.value.options[index];
    if (!option.id) { draft.value.options.splice(index, 1); return; }
    if (!active.value || !editing.value || busy.value || !await confirmDelete('Hapus opsi ' + option.name + '?')) return;
    busy.value = true;
    try { const response = await catalogRequest(active.value, 'addon-groups/' + editing.value + '/options/' + option.id, 'DELETE'); if (!response.ok) { const data = await response.json(); throw new Error(data.message || 'Opsi gagal dihapus.'); }
        draft.value.options.splice(index, 1); draft.value.max_selections = Math.min(draft.value.max_selections, draft.value.options.filter(item => item.is_active).length); await load(); await notify('success', 'Opsi add-on dihapus.');
    } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; }
}
async function save() {
    if (!active.value || busy.value) return;
    dialogError.value = '';
    busy.value = true;
    try {
        const response = await catalogRequest(active.value, 'addon-groups' + (editing.value ? '/' + editing.value : ''), editing.value ? 'PUT' : 'POST', { ...draft.value, options: draft.value.options.map(option => ({ ...option, components: (option.components ?? []).map(item => ({ inventory_item_id: item.inventory_item_id, quantity: String(item.quantity).replace(',', '.'),...(item.input_unit?{input_unit:item.input_unit}:{}) })) })) });
        if (!response.ok) {
            const detail = await response.json().catch(() => ({}));
            dialogError.value = detail.code === 'product_catalog_inactive'
                ? t('Langganan tenant belum aktif.', 'The tenant subscription is inactive.')
                : Object.values(detail.errors ?? {}).flat().join(' ') || detail.message || t('Grup add-on gagal disimpan.', 'Could not save the add-on group.');
            await notify('error', dialogError.value);
            return;
        }
        dialogOpen.value = false;
        await load(); await notify('success', t('Grup add-on berhasil disimpan.', 'Add-on group saved.'));
    } catch {
        dialogError.value = t('Koneksi gagal. Coba lagi.', 'Connection failed. Please try again.');
    } finally {
        busy.value = false;
    }
}

watch(active, () => void load(), { immediate: true });
const { listRows, listPage, listLast, listSize } = useArrayPagination(groups);

useLiveFilters([stockSearch], () => findInventory());
</script>

<template>
    <h1 class="text-h5 font-weight-medium mb-6">{{ t('Grup add-on', 'Add-on groups') }}</h1>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>
    <VCard :aria-busy="busy">
        <VCardText class="list-toolbar">
            <span class="text-body-1 text-medium-emphasis">{{ $number(groups.length) }} {{ t('grup add-on', 'add-on groups') }}</span>
            <VBtn v-if="loaded" prepend-icon="ri-add-line" :disabled="(busy) || !can('addons.create')" @click="open()">{{ t('Tambah grup', 'Add group') }}</VBtn>
        </VCardText>
        <VDivider />
        <VProgressLinear v-if="busy" indeterminate />
        <VTable class="d-none d-md-block">
            <thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th scope="col">{{ t('Nama', 'Name') }}</th><th scope="col">{{ t('Jumlah pilihan', 'Selection range') }}</th><th scope="col">{{ t('Opsi aktif', 'Active options') }}</th><th scope="col">{{$ui("Status")}}</th><th scope="col" class="text-end">{{ t('Tindakan', 'Actions') }}</th></tr></thead>
            <tbody><tr v-for="(group, rowIndex) in listRows" :key="group.id"><td class="row-number">{{ $number((listPage - 1) * listSize + rowIndex + 1) }}</td>
                <td class="font-weight-medium">{{$catalog(group.name)}}</td><td>{{ $number(group.min_selections) }}–{{ $number(group.max_selections) }}</td><td>{{ group.options.filter(option => option.is_active).length }}</td>
                <td><VChip :color="group.is_active ? 'success' : 'secondary'" size="small" label>{{ group.is_active ? t('Aktif', 'Active') : t('Nonaktif', 'Inactive') }}</VChip></td>
                <td class="text-end"><VBtn icon="ri-edit-box-line" variant="text" color="secondary" size="small" :aria-label="t('Ubah', 'Edit')" :disabled="(busy) || !can('addons.update')" @click="open(group)" /><VBtn icon="ri-delete-bin-line" color="error" variant="text" size="small" :aria-label="t('Hapus grup', 'Delete group')" :disabled="(busy) || !can('addons.delete')" @click="removeGroup(group)" /></td>
            </tr></tbody>
        </VTable>
        <VExpansionPanels variant="accordion" class="d-md-none">
            <VExpansionPanel v-for="(group, rowIndex) in listRows" :key="group.id" elevation="0">
                <VExpansionPanelTitle><span class="row-number mr-3">{{ $number((listPage - 1) * listSize + rowIndex + 1) }}.</span><span class="font-weight-medium mr-3">{{$catalog(group.name)}}</span><VChip :color="group.is_active ? 'success' : 'secondary'" size="small" label>{{ group.is_active ? $ui('Aktif') : $ui('Nonaktif') }}</VChip></VExpansionPanelTitle>
                <VExpansionPanelText>
                    <dl class="record-details"><dt>{{$ui("Jumlah pilihan")}}</dt><dd>{{ $number(group.min_selections) }}–{{ $number(group.max_selections) }}</dd><dt>{{$ui("Opsi aktif")}}</dt><dd>{{ group.options.filter(option => option.is_active).length }}</dd></dl>
                    <VBtn class="mt-4" variant="tonal" size="small" :disabled="(busy) || !can('addons.update')" @click="open(group)">{{ t('Ubah', 'Edit') }}</VBtn><VBtn variant="text" color="error" size="small" :disabled="(busy) || !can('addons.delete')" @click="removeGroup(group)">{{ t('Hapus grup', 'Delete group') }}</VBtn>
                </VExpansionPanelText>
            </VExpansionPanel>
        </VExpansionPanels>
        <ListPagination v-model:page-size="listSize" v-model="listPage" :length="listLast" :disabled="busy" />
        <p v-if="loaded && !groups.length" class="list-empty text-medium-emphasis" role="status">{{ t('Belum ada grup add-on.', 'No add-on groups yet.') }}</p>
    </VCard>
    <FormDialog v-model="dialogOpen" :title="editing ? t('Ubah grup', 'Edit group') : t('Tambah grup', 'Add group')" :busy="busy" :width="1120">
        <form @submit.prevent="save">
            <VAlert v-if="dialogError" type="error" variant="tonal" class="mb-6" role="alert">{{ dialogError }}</VAlert>
            <VSheet border rounded class="pa-5 mb-6">
                <TitleSwitch v-model="draft.is_active" :title="t('Pengaturan grup', 'Group settings')" :aria-label="t('Grup aktif', 'Active group')" heading class="mb-5" />
                <VRow><VCol cols="12" md="6"><VTextField v-model="draft.name" :label="t('Nama grup', 'Group name')" required maxlength="120" /></VCol>
                    <VCol cols="6" md="3"><NumberInput :precision="0" v-model.number="draft.min_selections" :label="$ui('Minimum')" required min="0" max="50" /></VCol>
                    <VCol cols="6" md="3"><NumberInput :precision="0" v-model.number="draft.max_selections" :label="$ui('Maksimum')" required min="0" max="50" /></VCol></VRow>
            </VSheet>
            <div class="d-flex align-center justify-space-between ga-3 mb-4"><div><h3 class="text-subtitle-1 font-weight-medium">{{ t('Opsi add-on', 'Add-on options') }}</h3><span class="text-body-2 text-medium-emphasis">{{ $number(draft.options.length) }} {{$ui("opsi")}}</span></div><VBtn type="button" variant="tonal" size="small" prepend-icon="ri-add-line" :disabled="busy || draft.options.length >= 50" @click="addOption">{{ t('Tambah opsi', 'Add option') }}</VBtn></div>
            <VExpansionPanels v-model="expandedOptions" multiple class="addon-options">
                <VExpansionPanel v-for="(option, index) in draft.options" :key="option.id ?? 'new-' + index" :value="index" elevation="0" class="mb-3 border rounded">
                    <VExpansionPanelTitle><div class="option-summary"><VAvatar size="32" color="primary" variant="tonal">{{ index + 1 }}</VAvatar><div><strong class="text-body-1 font-weight-medium">{{ option.name || t('Opsi baru', 'New option') }}</strong><p class="text-body-2 text-medium-emphasis mb-0">{{$ui("Rp")}} {{ $number(Number(option.price_delta) || 0) }} / {{ option.unit }} · {{ $number(option.components?.length ?? 0) }} {{$ui("komponen")}}</p></div></div></VExpansionPanelTitle>
                    <VExpansionPanelText>
                        <div class="d-flex align-center ga-3 mb-5"><TitleSwitch v-model="option.is_active" :title="$ui('Status opsi')" :aria-label="t('Opsi aktif', 'Active option')" /><VBtn type="button" icon="ri-delete-bin-line" variant="text" color="error" size="small" :aria-label="t('Hapus opsi', 'Delete option')" :disabled="busy" @click="removeOption(index)" /></div>
                        <VRow><VCol cols="12" md="6"><VTextField v-model="option.name" :label="t('Nama opsi', 'Option name')" required maxlength="120" /></VCol><VCol cols="12" sm="6" md="3"><NumberInput :precision="2" v-model="option.price_delta" :label="t('Harga tambahan', 'Additional price')" min="0" max="9999999999.99" required /></VCol><VCol cols="12" sm="6" md="3"><VAutocomplete v-model="option.unit" :items="$uiOptions(units)" :item-title="(item: { code: string; name: string }) => item.name + ' (' + item.code + ')'" item-value="code" :label="t('Satuan add-on', 'Add-on unit')" aria-required="true" :disabled="busy" /></VCol></VRow>
                        <VDivider class="my-5" />
                        <div class="stock-usage-heading mb-4"><div><h4 class="text-subtitle-2">{{ t('Pemakaian stok', 'Stock usage') }}</h4><span class="text-body-2 text-medium-emphasis">{{ $number(option.components?.length ?? 0) }} {{$ui("komponen per pilihan")}}</span></div><VBtn type="button" variant="tonal" size="small" prepend-icon="ri-add-line" :disabled="busy || (option.components?.length ?? 0) >= 100" @click="(option.components ??= []).push({ inventory_item_id: null, quantity: '1', kind: 'ingredients' })">{{ t('Tambah pemakaian stok', 'Add stock usage') }}</VBtn></div>
                        <VSheet v-for="(component, componentIndex) in option.components" :key="componentIndex" border rounded class="pa-4 mb-3">
                            <VRow align="center"><VCol cols="12" md="3"><VSelect :model-value="component.kind ?? inventory.find(item => item.id === component.inventory_item_id)?.kind ?? 'ingredients'" :items="$uiOptions([{ title: 'Bahan baku', value: 'ingredients' }, { title: 'Alat / kemasan tambahan', value: 'packaging' }])" :label="$ui('Jenis pemakaian')" :disabled="busy" @update:model-value="component.kind = $event; component.inventory_item_id = null" /></VCol><VCol cols="12" md="5"><VAutocomplete v-model="component.inventory_item_id" :items="$uiOptions(inventory.filter(item => item.kind === (component.kind ?? inventory.find(old => old.id === component.inventory_item_id)?.kind ?? 'ingredients')))" :item-title="(item: InventoryChoice) => item.name + ' · ' + item.unit + (item.is_asset ? ' · Aset' : '')" item-value="id" :label="t('Bahan / alat dan kemasan', 'Ingredient / supply')" :disabled="busy" @update:search="stockSearch = $event ?? ''" /></VCol><VCol cols="9" md="3"><NumberInput :precision="4" v-model="component.quantity" :label="t('Pemakaian', 'Usage')" :suffix="component.input_unit||inventory.find(item => item.id === component.inventory_item_id)?.unit" min="0.0001" max="9999999999.9999" required :disabled="busy" /></VCol><VCol cols="12" md="3"><VCombobox v-model="component.input_unit" :label="$ui('Satuan pemakaian')" :items="$uiOptions([inventory.find(item=>item.id===component.inventory_item_id)?.unit,'kg','g','mg','l','ml','pcs'].filter(Boolean))"/></VCol><VCol cols="3" md="1" class="text-end"><VBtn type="button" icon="ri-delete-bin-line" variant="text" color="error" size="small" :aria-label="t('Hapus pemakaian', 'Remove usage')" :disabled="busy" @click="option.components?.splice(componentIndex, 1)" /></VCol></VRow>
                        </VSheet>
                        <p v-if="!option.components?.length" class="text-body-2 text-medium-emphasis mb-0">{{$ui("Belum ada pemakaian bahan atau alat dan kemasan.")}}</p>
                    </VExpansionPanelText>
                </VExpansionPanel>
            </VExpansionPanels>
            <div class="editor-dialog-footer"><span class="text-body-2 text-medium-emphasis">{{ $number(draft.options.filter(option => option.is_active).length) }} {{$ui("opsi aktif")}}</span><div class="d-flex ga-3"><VBtn variant="tonal" color="secondary" :disabled="busy" @click="dialogOpen = false">{{ t('Batal', 'Cancel') }}</VBtn><VBtn type="submit" :loading="busy">{{ t('Simpan grup', 'Save group') }}</VBtn></div></div>
        </form>
    </FormDialog>
</template>



<style scoped>
.option-summary { display: flex; align-items: center; gap: 14px; min-width: 0; }
.option-summary > div { min-width: 0; overflow-wrap: anywhere; }
.stock-usage-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
.addon-options :deep(.v-expansion-panel-text__wrapper) { padding: 8px 24px 24px; }
.editor-dialog-footer { position: sticky; bottom: -24px; background: rgb(var(--v-theme-surface)); z-index: 2; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; padding: 20px 0 8px; margin-top: 24px; border-top: 1px solid rgba(var(--v-theme-on-surface), .12); }
@media (max-width: 599px) { .addon-options :deep(.v-expansion-panel-text__wrapper) { padding-inline: 12px; } .editor-dialog-footer { justify-content: flex-end; } .editor-dialog-footer > span { display: none; } }
</style>
