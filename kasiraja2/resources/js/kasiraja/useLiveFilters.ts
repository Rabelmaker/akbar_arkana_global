import { onScopeDispose, watch, type WatchSource } from 'vue';

/** Wait for a short typing pause; selects and clear actions use the same path. */
export function useLiveFilters(sources: WatchSource[], refresh: () => unknown, delay = 300) {
    let timer: ReturnType<typeof setTimeout> | undefined;
    watch(sources, () => {
        clearTimeout(timer);
        timer = setTimeout(() => { void refresh(); }, delay);
    });
    onScopeDispose(() => clearTimeout(timer));
}
