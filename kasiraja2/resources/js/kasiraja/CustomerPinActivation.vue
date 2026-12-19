<script setup lang="ts">
import { ref } from 'vue';
import { useRoute } from 'vue-router';
import { customerApi } from './customerApi';
import { notify } from './alerts';
const route = useRoute(), pin = ref(''), confirmation = ref(''), busy = ref(false), done = ref(false);
async function save() { busy.value = true; try { await customerApi('/api/v1/customer-access/' + route.params.token, { pin: pin.value, pin_confirmation: confirmation.value }, 'POST'); done.value = true; pin.value = confirmation.value = ''; } catch(e) { await notify('error', (e as Error).message); } finally { busy.value = false; } }
</script>
<template><main class="public-menu" style="max-width:560px"><VCard class="mt-10"><VCardTitle>{{$ui("Aktivasi PIN pelanggan")}}</VCardTitle><VCardText><VAlert v-if="done" type="success" variant="tonal">{{$ui("PIN tersimpan. Buka menu toko untuk melanjutkan pesanan.")}}</VAlert><form v-else @submit.prevent="save"><p class="text-body-2 mb-6">{{$ui("Buat PIN enam digit. Tautan hanya dapat digunakan sekali.")}}</p><VTextField v-model="pin" type="password" inputmode="numeric" :label="$ui('PIN 6 digit')" pattern="[0-9]{6}" minlength="6" maxlength="6" required class="mb-6" /><VTextField v-model="confirmation" type="password" inputmode="numeric" :label="$ui('Ulangi PIN')" pattern="[0-9]{6}" maxlength="6" required class="mb-6" /><VBtn type="submit" :loading="busy">{{$ui("Simpan PIN")}}</VBtn></form></VCardText></VCard></main></template>
