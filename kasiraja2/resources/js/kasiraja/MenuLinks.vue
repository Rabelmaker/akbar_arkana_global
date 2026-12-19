<script setup lang="ts">
import { apiFetch } from './http';

import { useLiveFilters } from './useLiveFilters';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { useMerchantContext } from './merchantContext';
import { notify, confirmDelete } from './alerts';
import FormDialog from './materialize/FormDialog.vue';
const pageSize = ref(10);

type Link = { is_default?: boolean; id: number; label: string; table_name: string | null; revoked: boolean; table_archived: boolean; url: string | null; qr_url: string | null };
const context = useMerchantContext();
const merchant = computed(() => context.context?.active_merchant_id);
const links = ref<Link[]>([]);
const universal = ref<Link>();
const tables = ref<{ id: number; name: string }[]>([]);
const page = ref(1); const last = ref(1); const loading = ref(false); const saving = ref(false);
const error = ref(''); const dialogError = ref(''); const notice = ref('');
const open = ref(false); const mode = ref<'create' | 'detail' | 'revoke'>('create'); const selected = ref<Link>();
const label = ref(''); const table = ref<number | null>(null); const tableSearch = ref('');
let version = 0;
async function api(path = '', method = 'GET', body?: object) {
    const response = await apiFetch('/api/v1/menu-links/' + merchant.value + path, { method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: body ? JSON.stringify(body) : undefined });
    const data = response.status === 204 ? {} : await response.json();
    if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan gagal.');
    return data;
}
async function load(target = 1) {
    const current = ++version; if (!merchant.value) return;
    loading.value = true; error.value = '';
    try { const data = await api('?' + new URLSearchParams({ per_page: String(pageSize.value), page: String(target), table_search: tableSearch.value }));
        if (current !== version) return; links.value = data.links.data; universal.value = data.default_link; page.value = data.links.current_page; last.value = data.links.last_page; tables.value = data.tables;
    } catch (failure) { if (current === version) error.value = (failure as Error).message; }
    finally { if (current === version) loading.value = false; }
}
watch(merchant, async () => { open.value = false; links.value = []; if (!merchant.value) return; try { await api('/universal', 'POST', {}); await load(); } catch(e) { error.value=(e as Error).message; } }, { immediate: true });
function show(next: 'create' | 'detail' | 'revoke', row?: Link) {
    selected.value = row; mode.value = next; label.value = ''; table.value = null; dialogError.value = ''; notice.value = ''; open.value = true;
}
async function save() {
    if (saving.value) return; saving.value = true; dialogError.value = '';
    try {
        if (mode.value === 'create') { selected.value = await api('', 'POST', { label: label.value, table_id: table.value }); mode.value = 'detail'; await load(); }
        else { await api('/' + selected.value!.id + '/revoke', 'POST', {}); open.value = false; await load(page.value); }
    } catch (failure) { dialogError.value = (failure as Error).message; }
    finally { saving.value = false; }
}
async function remove(row: Link) {
    if (saving.value || !await confirmDelete('Hapus tautan ' + row.label + '? QR dan tautan ini tidak akan dapat dibuka lagi.')) return;
    saving.value = true;
    try { await api('/' + row.id, 'DELETE'); await load(page.value); await notify('success', 'Tautan menu dihapus.'); }
    catch (failure) { await notify('error', (failure as Error).message); }
    finally { saving.value = false; }
}
async function copy() {
    try { await navigator.clipboard.writeText(selected.value?.url ?? ''); notice.value = 'Tautan disalin.'; }
    catch { notice.value = 'Pilih dan salin tautan pada kolom di bawah.'; }
}
const status = (row: Link) => row.revoked ? 'Dicabut' : row.table_archived ? 'Meja diarsipkan' : 'Dipublikasikan';

useLiveFilters([tableSearch], () => load(page.value));
</script>
<template>
    <div class="page-heading"><h1 class="text-h5 font-weight-medium">{{$ui("Menu pelanggan")}}</h1><VBtn prepend-icon="ri-qr-code-line" :disabled="loading || !merchant" @click="show('create')">{{$ui("Publikasikan menu")}}</VBtn></div>
    <VAlert v-if="error" type="error" variant="tonal" class="mb-6" role="alert">{{ error }}</VAlert>

    <VCard v-if="universal" class="mb-8"><VCardText class="d-flex flex-wrap ga-6 align-center"><VImg :src="universal.qr_url ?? undefined" width="160" max-width="160" height="160" alt="QR menu universal" /><div><h2 class="text-h6 mb-3">{{$ui("QR universal")}}</h2><p class="text-body-2 mb-5">{{$ui("Satu QR untuk seluruh pelanggan. Meja dipilih saat checkout.")}}</p><div class="d-flex ga-3 flex-wrap"><VBtn variant="tonal" @click="show('detail', universal)">{{$ui("Lihat & bagikan")}}</VBtn><VBtn :href="universal.url ?? undefined" target="_blank" rel="noopener" variant="tonal">{{$ui("Buka menu")}}</VBtn></div></div></VCardText></VCard><VCard><VProgressLinear v-if="loading" indeterminate :aria-label="$ui('Memuat tautan menu')" />
        <VTable v-if="links.length" class="d-none d-md-block"><thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th><th>{{$ui("Nama tautan")}}</th><th>{{$ui("Meja")}}</th><th>{{$ui("Status")}}</th><th class="text-end">{{$ui("Aksi")}}</th></tr></thead><tbody><tr v-for="(link, rowIndex) in links" :key="link.id"><td class="row-number">{{ $number((page - 1) * pageSize + rowIndex + 1) }}</td><td>{{ link.label }}</td><td>{{ link.table_name ?? $ui('Semua pelanggan') }}</td><td><VChip :color="!link.revoked && !link.table_archived ? 'success' : 'secondary'" label size="small">{{ status(link) }}</VChip></td><td class="text-end"><VBtn v-if="!link.revoked" icon="ri-qr-code-line" variant="text" color="secondary" :aria-label="$ui('Lihat QR dan tautan')" @click="show('detail', link)" /><VBtn v-if="!link.revoked" icon="ri-link-unlink" variant="text" color="error" :aria-label="$ui('Cabut tautan')" @click="show('revoke', link)" /><VBtn icon="ri-delete-bin-line" :aria-label="$ui('Hapus menu pelanggan')" color="error" variant="text" :disabled="saving" @click="remove(link)" /></td></tr></tbody></VTable>
        <VExpansionPanels v-if="links.length" variant="accordion" class="d-md-none"><VExpansionPanel v-for="(link, rowIndex) in links" :key="link.id" :value="link.id" elevation="0"><VExpansionPanelTitle><span class="row-number mr-3">{{ $number((page - 1) * pageSize + rowIndex + 1) }}.</span><span class="mr-3">{{ link.label }}</span><VChip size="small" label :color="link.revoked ? 'secondary' : 'success'">{{ status(link) }}</VChip></VExpansionPanelTitle><VExpansionPanelText><p>{{$ui("Meja:")}} {{ link.table_name ?? $ui('Semua pelanggan') }}</p><div v-if="!link.revoked" class="dialog-actions"><VBtn variant="tonal" @click="show('detail', link)">{{$ui("Lihat QR dan tautan")}}</VBtn><VBtn variant="text" color="error" @click="show('revoke', link)">{{$ui("Cabut tautan")}}</VBtn></div><VBtn icon="ri-delete-bin-line" :aria-label="$ui('Hapus menu pelanggan')" color="error" variant="text" :disabled="saving" @click="remove(link)" /></VExpansionPanelText></VExpansionPanel></VExpansionPanels>
        <p v-if="!loading && !links.length" class="list-empty">{{$ui("Belum ada tautan menu. Publikasikan ketika katalog siap dibagikan.")}}</p>
        <ListPagination :page-size="pageSize" @update:page-size="pageSize = $event; load()" :model-value="page" @update:model-value="load" :length="last" :disabled="loading" />
    </VCard>
    <FormDialog v-model="open" :title="$ui((mode === 'create' ? 'Publikasikan menu' : mode === 'revoke' ? 'Cabut tautan menu' : 'QR dan tautan menu'))" :busy="saving" :width="640">
        <VAlert v-if="dialogError" type="error" variant="tonal" class="mb-6" role="alert">{{ dialogError }}</VAlert>
        <form v-if="mode === 'create'" @submit.prevent="save"><VTextField v-model="label" :label="$ui('Nama tautan')" maxlength="100" required :disabled="saving" class="mb-6" autofocus /><div class="d-flex ga-3 mb-6"><VTextField v-model="tableSearch" :label="$ui('Cari meja')" maxlength="100" @keydown.enter.prevent="load(page)" /></div><VSelect v-model="table" :label="$ui('Meja (opsional)')" :items="$uiOptions(tables)" item-title="name" item-value="id" clearable :disabled="saving" class="mb-6" /><p class="text-body-2 mb-6">{{$ui("Publikasi membagikan seluruh produk aktif dan tersedia pada toko ini. Tautan dapat dicabut kapan saja.")}}</p><div class="dialog-actions"><VBtn type="submit" :loading="saving">{{$ui("Publikasikan")}}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="open = false">{{$ui("Batal")}}</VBtn></div></form>
        <form v-else-if="mode === 'revoke'" @submit.prevent="save"><p class="mb-6">{{$ui("Cabut")}} {{ selected?.label }}{{$ui("? QR dan tautan lama akan berhenti membuka menu. Buat tautan baru jika diperlukan.")}}</p><div class="dialog-actions"><VBtn type="submit" color="error" :loading="saving">{{$ui("Cabut tautan")}}</VBtn><VBtn variant="tonal" color="secondary" :disabled="saving" @click="open = false">{{$ui("Batal")}}</VBtn></div></form>
        <template v-else-if="selected"><h3 class="text-subtitle-1 text-center mb-4">{{ selected.label }}</h3><div class="public-qr"><VImg v-if="selected.qr_url" :src="selected.qr_url" width="240" height="240" alt="QR menu pelanggan" /></div><VAlert v-if="notice" type="info" variant="tonal" class="my-4" role="status">{{ notice }}</VAlert><VTextField :model-value="selected.url" readonly :label="$ui('Tautan pelanggan')" class="my-6" @focus="($event.target as HTMLInputElement).select()" /><div class="dialog-actions"><VBtn variant="tonal" @click="copy">{{$ui("Salin tautan")}}</VBtn><VBtn :href="selected.url ?? undefined" target="_blank" rel="noopener noreferrer" variant="tonal" color="secondary">{{$ui("Buka menu")}}</VBtn><VBtn :href="selected.qr_url ?? undefined" :download="'menu-' + selected.id + '.svg'" variant="text" color="secondary">{{$ui("Unduh QR")}}</VBtn></div></template>
    </FormDialog>
</template>
