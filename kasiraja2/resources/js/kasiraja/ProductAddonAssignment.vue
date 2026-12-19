<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { catalogRequest, type AddonGroup } from './catalogApi';
import { usePreferences } from './preferences';

const props = defineProps<{ merchant: number; product: number }>();
const { t } = usePreferences();
const groups = ref<AddonGroup[]>([]);
const selected = ref<number[]>([]);
const assigned = ref<number[]>([]);
const busy = ref(false);
const loaded = ref(false);
const error = ref('');
const notice = ref('');
const endpoint = 'products/' + props.product + '/addon-groups';

onMounted(async () => {
    busy.value = true;
    try {
        const [list, current] = await Promise.all([
            catalogRequest(props.merchant, 'addon-groups'),
            catalogRequest(props.merchant, endpoint),
        ]);
        if (!list.ok || !current.ok) throw new Error();
        groups.value = (await list.json()).groups;
        assigned.value = (await current.json()).group_ids;
        selected.value = [...assigned.value];
        loaded.value = true;
    } catch {
        error.value = t('Grup produk gagal dimuat.', 'Could not load product groups.');
    } finally {
        busy.value = false;
    }
});

async function save() {
    if (busy.value) return;
    busy.value = true;
    notice.value = '';
    error.value = '';
    try {
        const response = await catalogRequest(props.merchant, endpoint, 'PUT', { group_ids: selected.value });
        if (!response.ok) {
            const detail = await response.json().catch(() => ({}));
            error.value = detail.code === 'product_catalog_inactive'
                ? t('Langganan tenant belum aktif.', 'The tenant subscription is inactive.')
                : detail.message ?? t('Grup produk gagal disimpan.', 'Could not save the product groups.');
            return;
        }
        assigned.value = (await response.json()).group_ids;
        selected.value = [...assigned.value];
        notice.value = t('Add-on produk tersimpan.', 'Product add-ons saved.');
    } catch {
        error.value = t('Koneksi gagal. Coba lagi.', 'Connection failed. Please try again.');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <VCard class="mt-6">
        <VCardTitle>{{ t('Add-on produk', 'Product add-ons') }}</VCardTitle>
        <VCardText>
            <VAlert v-if="error" type="error" variant="tonal" class="mb-4" role="alert">{{ error }}</VAlert>
            <VAlert v-if="notice" type="success" variant="tonal" class="mb-4" role="status">{{ notice }}</VAlert>
            <form v-if="loaded" @submit.prevent="save">
                <VCheckbox v-for="group in groups" :key="group.id" v-model="selected" :value="group.id"
                    :label="group.name + (group.is_active ? '' : ' · ' + t('Nonaktif', 'Inactive'))"
                    :disabled="busy || (!group.is_active && !assigned.includes(group.id))" />
                <p v-if="!groups.length" class="text-body-2 text-medium-emphasis">{{$ui("Belum ada grup add-on.")}} <RouterLink to="/add-ons">{{$ui("Kelola add-on")}}</RouterLink></p>
                <VBtn type="submit" class="mt-4" :loading="busy">{{ t('Simpan add-on produk', 'Save product add-ons') }}</VBtn>
            </form>
            <VProgressLinear v-else-if="!error" indeterminate />
        </VCardText>
    </VCard>
</template>


