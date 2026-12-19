<script setup lang="ts">
import {unitOptions} from './inventoryUnits';
import { apiFetch } from './http';

import {saleMoney} from './salesApi';
import { useLiveFilters } from './useLiveFilters';
import { computed, ref, watch } from 'vue';
import { useMerchantContext } from './merchantContext';
import { notify, confirmDelete } from './alerts';
import FormDialog from './materialize/FormDialog.vue';
import ListPagination from './ListPagination.vue';
const pageSize = ref(10);

type Ingredient = { cost_price?:string|null; id: number; name: string; unit: string };
type Component = { input_unit?:string; input_quantity?:string; cost_price?:string|null; inventory_item_id: number | null; quantity: string; name?: string; unit?: string };
type Recipe = { id: number; name: string; components: Component[] };
const context = useMerchantContext(), merchant = computed(() => context.context?.active_merchant_id);
const rows = ref<Recipe[]>([]), page = ref(1), last = ref(1), search = ref('');
const products = ref<{ id: number; name: string }[]>([]), ingredients = ref<Ingredient[]>([]), product = ref<number | null>(null), components = ref<Component[]>([]);
const open = ref(false), busy = ref(false), loading = ref(false), editing = ref(false);
async function api(path: string, method = 'GET', body?: object) {
    const response = await apiFetch('/api/v1/operations/' + merchant.value + '/' + path, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: body ? JSON.stringify(body) : undefined });
    const data = await response.json(); if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan gagal.'); return data;
}
let listVersion = 0;
async function load(target = 1) {
    const current = ++listVersion;
    if (!merchant.value) return;
    loading.value = true;
    try {
        const data = await api('recipe-books?' + new URLSearchParams({ per_page: String(pageSize.value), search: search.value, page: String(target) }));
        if (current !== listVersion) return;
        rows.value = data.data; page.value = data.current_page; last.value = data.last_page;
    } catch (e) { if (current === listVersion) await notify('error', (e as Error).message); }
    finally { if (current === listVersion) loading.value = false; }
}
async function options(kind: 'all' | 'products' | 'inventory' = 'all', search = '') {
    try { const data = await api('recipe-options?search=' + encodeURIComponent(search));
        const chosen = ingredients.value.filter(item => components.value.some(component => component.inventory_item_id === item.id));
        if (kind !== 'products') ingredients.value = [...chosen, ...data.inventory.filter((item: Ingredient) => !chosen.some(old => old.id === item.id))];
        const current = products.value.find(item => item.id === product.value); if (kind !== 'inventory') products.value = current ? [current, ...data.products.filter((item: { id: number }) => item.id !== current.id)] : data.products;
    } catch (e) { await notify('error', (e as Error).message); }
}
const lookupTimers: Partial<Record<'products' | 'inventory', ReturnType<typeof setTimeout>>> = {};
function lookup(kind: 'products' | 'inventory', search: string | null) { clearTimeout(lookupTimers[kind]); lookupTimers[kind] = setTimeout(() => void options(kind, search ?? ''), 250); }
async function edit(row?: Recipe) { editing.value = !!row; product.value = row?.id ?? null; products.value = row ? [{ id: row.id, name: row.name }] : []; components.value = row ? row.components.map(item => ({ ...item,quantity:item.input_quantity??item.quantity,input_unit:item.input_unit??item.unit })) : [{ inventory_item_id: null, quantity: '' }]; ingredients.value = row ? row.components.map(item => ({ id: item.inventory_item_id!, name: item.name!, unit: item.unit! })) : []; open.value = true; await options(); }
async function selectProduct(id: number | null) { if (!id || editing.value) return; try { const data: Recipe = await api('recipe-books/' + id); if (data.components.length) { components.value = data.components.map(item=>({...item,quantity:item.input_quantity??item.quantity,input_unit:item.input_unit??item.unit})); ingredients.value = data.components.map(item => ({ id: item.inventory_item_id!, name: item.name!, unit: item.unit! })); editing.value = true; } } catch (e) { await notify('error', (e as Error).message); } }
async function save() { if (!product.value || busy.value) return; busy.value = true; try { await api('recipe-books/' + product.value, 'PUT', { components: components.value.map(item => ({ inventory_item_id: item.inventory_item_id, quantity: item.quantity.replace(',', '.'), ...(item.input_unit?{input_unit:item.input_unit}:{} ) })) }); open.value = false; await load(page.value); await notify('success', 'Resep per porsi berhasil disimpan.'); } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; } }
async function remove(row: Recipe) { if (!await confirmDelete('Hapus resep ' + row.name + '?')) return; busy.value = true; try { await api('recipe-books/' + row.id, 'PUT', { components: [] }); await load(page.value); await notify('success', 'Resep berhasil dihapus.'); } catch (e) { await notify('error', (e as Error).message); } finally { busy.value = false; } }
const estimate=ref<any>(),estimateError=ref('');let estimateTimer:ReturnType<typeof setTimeout>,estimateVersion=0;
watch(components,()=>{clearTimeout(estimateTimer);const v=++estimateVersion;estimate.value=undefined;estimateError.value='';if(!open.value||components.value.some(c=>!c.inventory_item_id||!Number(c.quantity)))return;estimateTimer=setTimeout(async()=>{try{const d=await api('recipe-preview','POST',{components:components.value.map(c=>({inventory_item_id:c.inventory_item_id,quantity:c.quantity,...(c.input_unit?{input_unit:c.input_unit}:{})}))});if(v===estimateVersion)estimate.value=d;}catch(e){if(v===estimateVersion)estimateError.value=(e as Error).message;}},300);},{deep:true});
watch(merchant, () => void load(), { immediate: true });

useLiveFilters([search], () => load());
</script>
<template>
    <div class="page-heading"><div><h1 class="text-h4">{{$ui("Resep per porsi")}}</h1><p class="text-body-2 text-medium-emphasis mt-1">{{$ui("Susun bahan dan takaran untuk satu porsi produk.")}}</p></div><VBtn prepend-icon="ri-add-line" :disabled="!merchant || busy" @click="edit()">{{$ui("Tambah resep")}}</VBtn></div>
    <VCard><VCardText><form class="d-flex ga-3" @submit.prevent="load()"><VTextField v-model="search" :label="$ui('Cari produk')" hide-details /></form></VCardText><VProgressLinear v-if="loading" indeterminate />
    <VTable class="d-none d-md-block recipe-table"><thead><tr><th>{{$ui("No.")}}</th><th>{{$ui("Produk")}}</th><th>{{$ui("Bahan per porsi")}}</th><th>{{$ui("Aksi")}}</th></tr></thead><tbody><tr v-for="(row, index) in rows" :key="row.id"><td>{{ (page - 1) * pageSize + index + 1 }}</td><td>{{$catalog(row.name)}}</td><td class="py-4"><ul class="recipe-components"><li v-for="item in row.components" :key="item.inventory_item_id!">{{$catalog(item.name)}} · {{ $number(Number(item.quantity)) }} {{ item.unit }}</li></ul></td><td class="text-no-wrap"><VBtn icon="ri-edit-box-line" size="small" variant="text" :aria-label="$ui('Edit')" :title="$ui('Edit resep')" :disabled="busy" @click="edit(row)" /><VBtn icon="ri-delete-bin-line" size="small" variant="text" color="error" :aria-label="$ui('Hapus')" :title="$ui('Hapus resep')" :disabled="busy" @click="remove(row)" /></td></tr></tbody></VTable>
    <VExpansionPanels class="d-md-none" variant="accordion"><VExpansionPanel v-for="(row, index) in rows" :key="row.id"><VExpansionPanelTitle>{{ (page - 1) * pageSize + index + 1 }}. {{$catalog(row.name)}} · {{ $number(row.components.length) }} {{$ui("bahan")}}</VExpansionPanelTitle><VExpansionPanelText><p v-for="item in row.components" :key="item.inventory_item_id!">{{$catalog(item.name)}} · {{ $number(Number(item.quantity)) }} {{ item.unit }} {{$ui("/ porsi")}}</p><VBtn icon="ri-edit-box-line" size="small" variant="text" :aria-label="$ui('Edit')" :title="$ui('Edit resep')" :disabled="busy" @click="edit(row)" /><VBtn icon="ri-delete-bin-line" size="small" variant="text" color="error" :aria-label="$ui('Hapus')" :title="$ui('Hapus resep')" :disabled="busy" @click="remove(row)" /></VExpansionPanelText></VExpansionPanel></VExpansionPanels><p v-if="!loading && !rows.length" class="list-empty">{{$ui("Belum ada resep.")}}</p><ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" :length="last" @update:model-value="load" /></VCard>
    <FormDialog v-model="open" :title="$ui((editing ? 'Edit resep per porsi' : 'Tambah resep per porsi'))" :busy="busy" :width="1160">
        <form class="recipe-editor" @submit.prevent="save">
            <VSheet border rounded class="pa-5 mb-6"><div class="d-flex align-center justify-space-between ga-3 mb-4"><div class="d-flex align-center ga-3"><VAvatar color="primary" variant="tonal" rounded size="40"><VIcon icon="ri-restaurant-line" /></VAvatar><div><h3 class="text-subtitle-1 font-weight-medium">{{$ui("Produk dan porsi")}}</h3><p class="text-body-2 text-medium-emphasis mb-0">{{$ui("Takaran bahan untuk satu porsi.")}}</p></div></div><VChip variant="tonal" color="secondary" size="small">{{ $number(components.length) }} {{$ui("bahan")}}</VChip></div>
                <VAutocomplete v-model="product" @update:search="lookup('products', $event)" :items="$uiOptions(products)" item-title="name" item-value="id" :label="$ui('Produk')" @update:model-value="selectProduct" :disabled="editing || busy" aria-required="true" />
            </VSheet>
            <div class="d-flex align-center justify-space-between ga-3 mb-4"><h3 class="text-subtitle-1 font-weight-medium">{{$ui("Komposisi bahan")}}</h3><VBtn type="button" variant="tonal" size="small" prepend-icon="ri-add-line" :disabled="busy || components.length >= 100" @click="components.push({ inventory_item_id: null, quantity: '' })">{{$ui("Tambah bahan")}}</VBtn></div>
            <VSheet v-for="(item, index) in components" :key="index" border rounded class="recipe-component mb-3">
                <VAvatar color="secondary" variant="tonal" size="28" class="recipe-number">{{ index + 1 }}</VAvatar>
                <VAutocomplete class="recipe-name" v-model="item.inventory_item_id" @update:search="lookup('inventory', $event)" :items="$uiOptions(ingredients)" item-title="name" item-value="id" :label="$ui(('Bahan ' + (index + 1)))" aria-required="true" :disabled="busy" />
                <NumberInput class="recipe-quantity" :precision="4" v-model="item.quantity" :label="$ui('Jumlah')" :suffix="item.input_unit||ingredients.find(row => row.id === item.inventory_item_id)?.unit" min="0.0001" max="9999999999.9999" required :disabled="busy" />
                <VCombobox class="recipe-unit" v-model="item.input_unit" :label="$ui('Satuan')" :items="unitOptions([ingredients.find(row=>row.id===item.inventory_item_id)?.unit,'kg','g','mg','l','ml','pcs'].filter(Boolean))" item-title="title" item-value="value" :return-object="false"/><VBtn class="recipe-remove" type="button" icon="ri-delete-bin-line" :aria-label="$ui('Hapus baris bahan')" color="error" variant="text" size="small" :disabled="busy" @click="components.splice(index, 1)" />
                <p v-if="estimate" class="recipe-line-cost">{{$ui('Biaya per porsi')}}: {{estimate.components[index]?.cost_minor==null?$ui('Belum lengkap'):saleMoney(estimate.components[index].cost_minor)}}</p>
            </VSheet>
            <VSheet v-if="!components.length" border rounded class="pa-6 text-center text-medium-emphasis">{{$ui("Tambahkan bahan baku untuk menyusun resep.")}}</VSheet>
            <VAlert v-if="estimate" variant="tonal" :color="estimate.complete?'primary':'warning'" class="mt-5"><strong>{{$ui('HPP bahan per porsi')}}: {{estimate.complete?saleMoney(estimate.total_minor):$ui('Biaya bahan belum lengkap')}}</strong><p class="mt-2">{{$ui('Biaya tambahan dan kemasan dihitung sesuai pilihan saat transaksi.')}}</p></VAlert><VAlert v-if="estimateError" type="warning" variant="tonal" class="mt-5">{{estimateError}}</VAlert><div class="editor-dialog-footer"><span class="text-body-2 text-medium-emphasis">{{ $number(components.length) }} {{$ui("bahan per porsi")}}</span><div class="d-flex ga-3"><VBtn variant="tonal" color="secondary" :disabled="busy" @click="open = false">{{$ui("Batal")}}</VBtn><VBtn type="submit" :loading="busy" :disabled="!product || !components.length">{{$ui("Simpan resep")}}</VBtn></div></div>
        </form>
    </FormDialog>
</template>

<style scoped>
.recipe-table :deep(table) { table-layout: fixed; width: 100%; }
.recipe-table :deep(th:first-child) { width: 64px; }
.recipe-table :deep(th:nth-child(2)) { width: 28%; }
.recipe-table :deep(th:last-child) { width: 120px; text-align: right; }
.recipe-table :deep(td) { vertical-align: middle; overflow-wrap: anywhere; }
.recipe-table :deep(td:last-child) { text-align: right; }
.recipe-components { list-style: none; padding: 0; display: flex; flex-wrap: wrap; gap: 6px 16px; }
.recipe-components li { font-size: .875rem; line-height: 1.6; }
.recipe-line-cost{grid-column:2/-1;margin:0;font-size:13px;color:rgba(var(--v-theme-on-surface),.7)}.recipe-component { display: grid; grid-template-columns: 28px minmax(0, 1fr) minmax(220px, .7fr) minmax(210px,.65fr) 36px; align-items: center; gap: 16px; padding: 20px; }
.editor-dialog-footer { position: sticky; bottom: -24px; background: rgb(var(--v-theme-surface)); z-index: 2; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; padding: 20px 0 8px; margin-top: 24px; border-top: 1px solid rgba(var(--v-theme-on-surface), .12); }
@media (min-width: 600px) and (max-width: 959px) {
.recipe-component { grid-template-columns: 28px repeat(2,minmax(0,1fr)) 36px; }
.recipe-name { grid-column: 2/4; }
.recipe-remove { grid-column: 4; grid-row: 1; }
.recipe-quantity { grid-column: 2; }
.recipe-unit { grid-column: 3; }
}
@media (max-width: 599px) { .recipe-component { grid-template-columns: 24px minmax(0, 1fr) 32px; padding: 16px 12px; gap: 16px 10px; } .recipe-name { grid-column: 2; grid-row: 1; } .recipe-quantity { grid-column: 2; grid-row: 2; } .recipe-unit{grid-column:2;grid-row:3}.recipe-remove { grid-column: 3; grid-row: 1; } .editor-dialog-footer { justify-content: flex-end; } .editor-dialog-footer > span { display: none; } }
</style>
