import { apiFetch } from './http';
import { defineStore } from 'pinia';
import { ref } from 'vue';
export const useAccount = defineStore('account', () => {
    const user = ref<{ id: number; name: string; email: string; is_platform_admin?: boolean }>();
    let pending: Promise<void> | undefined;
    function load() {
        if (user.value) return Promise.resolve();
        return pending ??= apiFetch('/api/v1/session', { headers: { Accept: 'application/json' } }).then(async response => {
            if (!response.ok) throw new Error('Profil akun tidak dapat dimuat.');
            user.value = await response.json();
        }).finally(() => { pending = undefined; });
    }
    return { user, load };
});
