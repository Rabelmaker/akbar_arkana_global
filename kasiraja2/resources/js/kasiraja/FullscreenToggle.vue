<script setup lang="ts">
import { ref,onMounted,onBeforeUnmount } from 'vue';
import { notify } from './alerts';
const active=ref(false);function sync(){active.value=!!document.fullscreenElement;}
onMounted(()=>{document.addEventListener('fullscreenchange',sync);sync();});onBeforeUnmount(()=>document.removeEventListener('fullscreenchange',sync));
async function toggle(){try{if(document.fullscreenElement)await document.exitFullscreen();else await document.documentElement.requestFullscreen();}catch{await notify('error','Mode layar penuh belum tersedia pada browser ini.');}}
</script><template><VBtn class="fullscreen-toggle" :icon="active?'ri-fullscreen-exit-line':'ri-fullscreen-line'" variant="text" color="secondary" :aria-label="$ui((active?'Keluar layar penuh':'Layar penuh'))" @click="toggle" /></template>
