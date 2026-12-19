<script setup lang="ts">
defineProps<{lines:any[]}>();
</script><template><VSheet v-if="lines.some(l=>l.is_gift)" border rounded class="pa-4 mb-5"><h3 class="text-subtitle-1 mb-3">{{$ui('Produk gratis')}}</h3><div v-for="(line,index) in lines.filter(l=>l.is_gift)" :key="index" class="d-flex align-start ga-3 mb-2"><VIcon icon="ri-gift-line" color="success"/><div class="flex-grow-1 gift-name"><strong>{{$catalog(line.product_name)}} × {{line.quantity}}</strong><p v-if="line.variant_name" class="text-caption">{{$catalog(line.variant_name)}}</p><p v-if="line.packaging_name" class="text-caption">{{$catalog(line.packaging_name)}}</p></div><VChip color="success" size="small">{{$ui('Gratis')}}</VChip></div></VSheet></template>

<style scoped>.gift-name{min-width:0;overflow-wrap:anywhere}</style>
