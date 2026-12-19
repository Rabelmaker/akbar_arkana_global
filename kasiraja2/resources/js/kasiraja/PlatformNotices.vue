<script setup lang="ts">
import { apiFetch } from './http';

import {ref,onMounted,onBeforeUnmount} from 'vue';const props=defineProps<{customer?:boolean}>();const data=ref<any>({});let timer:ReturnType<typeof setInterval>;
async function load(){try{const r=await apiFetch('/api/v1/public/notices?audience='+(props.customer?'customer':'merchant'),{headers:{Accept:'application/json'}});if(r.ok)data.value=await r.json();}catch{}}
onMounted(()=>{void load();timer=setInterval(load,60000);});onBeforeUnmount(()=>clearInterval(timer));
</script><template><aside v-if="data.maintenance||data.announcements?.length" class="platform-notices" :aria-label="$ui('Informasi layanan')"><VAlert v-if="data.maintenance" type="warning" variant="tonal" class="mb-4"><strong>{{data.maintenance.title}}</strong><p class="mt-1">{{data.maintenance.message}}</p><small v-if="data.maintenance.ends_at">{{$ui("Estimasi selesai:")}} {{new Date(data.maintenance.ends_at).toLocaleString('id-ID')}}</small></VAlert><VAlert v-for="row in data.announcements" :key="row.id" :type="row.level" variant="tonal" class="mb-4"><strong>{{row.title}}</strong><p class="mt-1">{{row.body}}</p></VAlert></aside></template>
