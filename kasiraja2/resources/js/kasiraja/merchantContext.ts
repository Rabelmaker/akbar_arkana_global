import { apiFetch } from './http';
import { defineStore } from 'pinia';
import { ref } from 'vue';

interface Merchant {
    id: number;
    name: string;
    tenant_id: number;
    timezone: string;
}

interface Context {
    account_type?:string;
    merchants: Merchant[];
    active_merchant_id: number | null;
    permissions: string[];
    owns_active_tenant: boolean;
    is_platform_admin: boolean;
    sandbox?:boolean;
    sandbox_maintenance?:boolean;
    entitlements?:any;
}

export const useMerchantContext = defineStore('merchant-context', () => {
    const context = ref<Context | null>(null);
    const pending = ref(false);
    const error = ref(false);

    async function request(merchantId?: number) {
        error.value = false;
        pending.value = true;
        try {
            const response = await apiFetch('/api/v1/merchant-context', {
                method: merchantId === undefined ? 'GET' : 'PUT',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
                },
                body: merchantId === undefined ? undefined : JSON.stringify({ merchant_id: merchantId }),
            });
            if (response.status === 401 && merchantId === undefined) return;
            if (!response.ok) throw new Error('Merchant context request failed');
            context.value = await response.json();
        } catch {
            error.value = true;
        } finally {
            pending.value = false;
        }
    }

    return { context, pending, error, request };
});

