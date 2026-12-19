<script setup lang="ts">
import { apiFetch } from './http';

import {useStoreAccess} from './useStoreAccess';
const {can}=useStoreAccess();
import { useArrayPagination } from './useArrayPagination';
import ListPagination from './ListPagination.vue';
import { computed, ref, watch } from 'vue';
import { useMerchantContext } from './merchantContext';
import { usePreferences } from './preferences';
import { notify, confirmDelete } from './alerts';
import FormDialog from './materialize/FormDialog.vue';

interface Category {
    id: number; menu_kind?:string;
    parent_id: number | null;
    name: string;
    name_en: string | null;
    archived_at: string | null;
}

const props = defineProps<{ children?: boolean }>();
const context = useMerchantContext();
const preferences = usePreferences();
const { t } = preferences;
const categories = ref<Category[]>([]);
const canManage = ref(false);
const busy = ref(false);
const dialogOpen = ref(false);
const editing = ref<number>();
const name = ref('');
const menuKind=ref('other');
const parent = ref<number | null>(null);

const visible = computed(() => categories.value.filter((category) => (category.parent_id !== null) === Boolean(props.children)));
const roots = computed(() => categories.value.filter((category) => category.parent_id === null));
const activeMerchant = computed(() => context.context?.active_merchant_id);
const displayName = (category: Category) => preferences.locale === 'en' ? category.name_en || preferences.catalogText(category.name) : category.name;
function isArchived(category: Category) {
    return category.archived_at !== null || roots.value.some((root) => root.id === category.parent_id && root.archived_at !== null);
}

async function load() {
    const merchant = activeMerchant.value;
    if (!merchant) return;
    busy.value = true;
    try {
        const response = await apiFetch('/api/v1/catalog/' + merchant + '/categories', { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error();
        const data = await response.json();
        categories.value = data.categories;
        canManage.value = data.can_manage;
    } catch {
        await notify('error', t('Kategori tidak dapat dimuat. Coba lagi.', 'Could not load categories. Try again.'));
    } finally {
        busy.value = false;
    }
}

function open(category?: Category) {
    menuKind.value=category?.menu_kind??'other';
    editing.value = category?.id;
    name.value = category?.name ?? '';
    parent.value = category?.parent_id ?? (props.children ? roots.value.find(root => !root.archived_at)?.id ?? null : null);
    dialogOpen.value = true;
}

async function save() {
    const merchant = activeMerchant.value;
    if (!merchant || busy.value) return;
    busy.value = true;
    try {
        const response = await apiFetch('/api/v1/catalog/' + merchant + '/categories' + (editing.value ? '/' + editing.value : ''), {
            method: editing.value ? 'PUT' : 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
            },
            body: JSON.stringify({
                parent_id: props.children ? parent.value : null,
                name: name.value, menu_kind:menuKind.value,
            }),
        });
        if (!response.ok) {
            const body = await response.json().catch(() => ({}));
            const message = Object.values(body.errors ?? {}).flat().join(' ') || body.message || t('Perubahan gagal disimpan.', 'Could not save changes.');
            await notify('error', message);
            return;
        }
        dialogOpen.value = false;
        await load();
        await notify('success', t('Perubahan berhasil disimpan.', 'Changes saved.'));
    } catch {
        await notify('error', t('Koneksi gagal.', 'Connection failed.'));
    } finally {
        busy.value = false;
    }
}

async function remove(category: Category) {
    const merchant = activeMerchant.value;
    if (!merchant || busy.value || !await confirmDelete(`Hapus ${props.children ? 'subkategori' : 'kategori'} “${category.name}”?`)) return;
    busy.value = true;
    try {
        const response = await apiFetch('/api/v1/catalog/' + merchant + '/categories/' + category.id, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' } });
        if (!response.ok) { const body = await response.json().catch(() => ({})); throw new Error(body.message || 'Data gagal dihapus.'); }
        await load(); await notify('success', props.children ? 'Subkategori berhasil dihapus.' : 'Kategori berhasil dihapus.');
    } catch (e) { await notify('error', (e as Error).message); }
    finally { busy.value = false; }
}
watch(() => props.children, () => { listPage.value = 1; dialogOpen.value = false; });
watch(activeMerchant, () => void load(), { immediate: true });
const { listRows, listPage, listLast, listSize } = useArrayPagination(visible);
</script>

<template>
    <h1 class="text-h5 font-weight-medium mb-6">{{ children ? t('Subkategori produk', 'Product subcategories') : t('Kategori produk', 'Product categories') }}</h1>
    
    <VAlert v-if="children && canManage && !roots.some(root => !root.archived_at)" type="info" variant="tonal" class="mb-6">{{ t('Buat kategori utama terlebih dahulu.', 'Create a top-level category first.') }}</VAlert>
    <VCard :aria-busy="busy">
        <VCardText class="list-toolbar">
            <span class="text-body-1 text-medium-emphasis">{{ $number(visible.length) }} {{ t('klasifikasi', 'classifications') }}</span>
            <VBtn v-if="canManage" prepend-icon="ri-add-line" :disabled="(busy || (children && !roots.some(root => !root.archived_at))) || !can('categories.create')" @click="open()">
                {{ children ? t('Tambah subkategori', 'Add subcategory') : t('Tambah kategori', 'Add category') }}
            </VBtn>
        </VCardText>
        <VDivider />
        <VProgressLinear v-if="busy" indeterminate />
        <VTable class="d-none d-md-block">
            <thead><tr><th scope="col" class="row-number">{{$ui("No.")}}</th>
                <th scope="col">{{ t('Nama', 'Name') }}</th><th v-if="children" scope="col">{{ t('Kategori utama', 'Parent category') }}</th>
                <th scope="col">{{$ui('Status')}}</th><th v-if="canManage" scope="col" class="text-end">{{ t('Tindakan', 'Actions') }}</th>
            </tr></thead>
            <tbody><tr v-for="(category, rowIndex) in listRows" :key="category.id"><td class="row-number">{{ $number((listPage - 1) * listSize + rowIndex + 1) }}</td>
                <td class="font-weight-medium">{{ displayName(category) }}</td>
                <td v-if="children">{{ roots.find((root) => root.id === category.parent_id)?.name }}</td>
                
                <td><VChip :color="isArchived(category) ? 'secondary' : 'success'" size="small" label>{{ isArchived(category) ? t('Tidak aktif', 'Inactive') : t('Aktif', 'Active') }}</VChip></td>
                <td v-if="canManage" class="text-end"><VBtn icon="ri-edit-box-line" variant="text" color="secondary" size="small" :aria-label="t('Edit', 'Edit')" @click="open(category)" :disabled="!can('categories.update')" /><VBtn icon="ri-delete-bin-line" variant="text" color="error" size="small" :aria-label="t('Hapus', 'Delete')" :disabled="(busy) || !can('categories.delete')" @click="remove(category)" /></td>
            </tr></tbody>
        </VTable>
        <VExpansionPanels :key="children ? 'subcategories' : 'categories'" variant="accordion" class="d-md-none">
            <VExpansionPanel v-for="(category, rowIndex) in listRows" :key="category.id" :value="category.id" elevation="0">
                <VExpansionPanelTitle><span class="row-number mr-3">{{ $number((listPage - 1) * listSize + rowIndex + 1) }}.</span><span class="font-weight-medium mr-3">{{ displayName(category) }}</span><VChip :color="isArchived(category) ? 'secondary' : 'success'" size="small" label>{{ isArchived(category) ? $ui('Tidak aktif') : $ui('Aktif') }}</VChip></VExpansionPanelTitle>
                <VExpansionPanelText>
                    <dl class="record-details"><template v-if="children"><dt>{{$ui("Kategori utama")}}</dt><dd>{{ roots.find(root => root.id === category.parent_id)?.name }}</dd></template></dl>
                    <VBtn v-if="canManage" class="mt-4" variant="tonal" size="small" @click="open(category)" :disabled="!can('categories.update')">{{ t('Edit', 'Edit') }}</VBtn><VBtn v-if="canManage" class="mt-4 ml-2" variant="text" color="error" size="small" :disabled="(busy) || !can('categories.delete')" @click="remove(category)">{{ t('Hapus', 'Delete') }}</VBtn>
                </VExpansionPanelText>
            </VExpansionPanel>
        </VExpansionPanels>
        <ListPagination v-model:page-size="listSize" v-model="listPage" :length="listLast" :disabled="busy" />
        <p v-if="!visible.length && !busy" class="list-empty text-medium-emphasis" role="status">{{ t('Belum ada data.', 'No records yet.') }}</p>
    </VCard>
    <FormDialog v-model="dialogOpen" :title="children ? (editing ? t('Edit subkategori', 'Edit subcategory') : t('Tambah subkategori', 'Add subcategory')) : (editing ? t('Edit kategori', 'Edit category') : t('Tambah kategori', 'Add category'))" :busy="busy">
        <form @submit.prevent="save">
            
            <VRow>
                <VCol v-if="children" cols="12"><VSelect v-model="parent" :items="$uiOptions(roots.filter(root => !root.archived_at || root.id === parent).map(root => ({ title: displayName(root), value: root.id })))" :label="t('Kategori utama', 'Parent category')" required /></VCol>
                <VCol cols="12"><VSelect v-if="!children" v-model="menuKind" :label="$ui('Kelompok menu')" :items="$uiOptions([{title:$ui('Makanan'),value:'food'},{title:$ui('Minuman'),value:'beverage'},{title:$ui('Lainnya'),value:'other'}])" class="mb-6"/><VTextField v-model="name" :label="t('Nama', 'Name')" maxlength="120" required /></VCol>
                <VCol cols="12" class="d-flex justify-end flex-wrap ga-3"><VBtn type="submit" :loading="busy">{{ t('Simpan', 'Save') }}</VBtn><VBtn variant="tonal" color="secondary" :disabled="busy" @click="dialogOpen = false">{{ t('Batal', 'Cancel') }}</VBtn></VCol>
            </VRow>
        </form>
    </FormDialog>
</template>


