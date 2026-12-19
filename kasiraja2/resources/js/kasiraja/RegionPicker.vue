<script setup lang="ts">
import { apiFetch } from './http';

import { onMounted, ref, watch } from 'vue';
import { notify } from './alerts';
type Region = { code: string; name: string };
type Address = { province: string | null; city: string | null; district: string | null; province_code: string | null; city_code: string | null; district_code: string | null };
const props = defineProps<{ profile: Address; errors: Record<string, string[]> }>();
const emit = defineEmits<{ change: [value: Partial<Address>] }>();
const provinces = ref<Region[]>([]), cities = ref<Region[]>([]), districts = ref<Region[]>([]);
const loading = ref(false), citiesLoading = ref(false), districtsLoading = ref(false), failed = ref(false);
let cityVersion = 0, districtVersion = 0;
async function regions(parent?: string) {
    const response = await apiFetch('/api/v1/regions' + (parent ? '?parent_code=' + encodeURIComponent(parent) : ''), { headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Daftar wilayah gagal dimuat. Coba lagi.');
    return await response.json() as Region[];
}
async function loadProvinces() { loading.value = true; failed.value = false; try { provinces.value = await regions(); } catch (e) { failed.value = true; await notify('error', (e as Error).message); } finally { loading.value = false; } }
async function loadCities(code: string | null) {
    const version = ++cityVersion; cities.value = []; citiesLoading.value = !!code;
    if (!code) return;
    try { const data = await regions(code); if (version === cityVersion) cities.value = data; }
    catch (e) { if (version === cityVersion) { failed.value = true; await notify('error', (e as Error).message); } }
    finally { if (version === cityVersion) citiesLoading.value = false; }
}
watch(() => props.profile.province_code, loadCities, { immediate: true });
async function loadDistricts(code: string | null) {
    const version = ++districtVersion; districts.value = []; districtsLoading.value = !!code;
    if (!code) return;
    try { const data = await regions(code); if (version === districtVersion) districts.value = data; }
    catch (e) { if (version === districtVersion) { failed.value = true; await notify('error', (e as Error).message); } }
    finally { if (version === districtVersion) districtsLoading.value = false; }
}
watch(() => props.profile.city_code, loadDistricts, { immediate: true });
function province(code: string | null) { emit('change', { province_code: code, province: provinces.value.find(row => row.code === code)?.name ?? null, city_code: null, city: null, district_code: null, district: null }); }
function city(code: string | null) { emit('change', { city_code: code, city: cities.value.find(row => row.code === code)?.name ?? null, district_code: null, district: null }); }
async function retry() { await loadProvinces(); if (failed.value) return; await loadCities(props.profile.province_code); if (failed.value) return; await loadDistricts(props.profile.city_code); }
onMounted(loadProvinces);
</script>
<template>
    <VCol cols="12" sm="6"><VAutocomplete :model-value="profile.province_code" :items="$uiOptions(provinces)" item-title="name" item-value="code" :label="$ui('Provinsi')" :placeholder="profile.province ?? 'Pilih provinsi'" :loading="loading" :error-messages="errors.province_code ?? errors.province" clearable @update:model-value="province" /></VCol>
    <VCol cols="12" sm="6"><VAutocomplete :model-value="profile.city_code" :items="$uiOptions(cities)" item-title="name" item-value="code" :label="$ui('Kota atau kabupaten')" :placeholder="profile.city ?? 'Pilih kota/kabupaten'" :disabled="!profile.province_code || citiesLoading" :loading="citiesLoading" :error-messages="errors.city_code ?? errors.city" clearable @update:model-value="city" /></VCol>
    <VCol cols="12" sm="6"><VAutocomplete :model-value="profile.district_code" :items="$uiOptions(districts)" item-title="name" item-value="code" :label="$ui('Kecamatan')" :placeholder="profile.district ?? 'Pilih kecamatan'" :disabled="!profile.city_code || districtsLoading" :loading="districtsLoading" :error-messages="errors.district_code ?? errors.district" clearable @update:model-value="emit('change', { district_code: $event, district: districts.find(row => row.code === $event)?.name ?? null })" /></VCol>
    <VCol v-if="failed" cols="12"><VBtn variant="tonal" @click="retry">{{$ui("Muat ulang daftar wilayah")}}</VBtn></VCol>
</template>
