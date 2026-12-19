<script setup lang="ts">
defineProps<{ready?:number;quantity:number}>();
</script><template><VChip size="small" :color="(ready??0)>=quantity?'success':(ready??0)>0?'primary':'secondary'" variant="tonal">{{(ready??0)>=quantity?$ui('Siap'):(ready??0)>0?$number(ready)+' '+$ui('dari')+' '+$number(quantity)+' '+$ui('siap'):$ui('Belum siap')}}</VChip></template>
