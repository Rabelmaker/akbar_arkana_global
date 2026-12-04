import { computed, ref, watch, type Ref } from 'vue';

export function useArrayPagination<T>(source: Readonly<Ref<T[]>>) {
    const listSize = ref(10);
    const listPage = ref(1);
    const listLast = computed(() => Math.max(1, Math.ceil(source.value.length / listSize.value)));
    const listRows = computed(() => source.value.slice((listPage.value - 1) * listSize.value, listPage.value * listSize.value));
    watch(listSize, () => { listPage.value = 1; });
    watch(source, () => { listPage.value = 1; });
    return { listPage, listLast, listRows, listSize };
}
