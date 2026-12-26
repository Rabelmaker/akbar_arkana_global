import { apiFetch } from './http';
import type { PaymentPart } from './customerApi';
import { usePreferences } from './preferences';
export type SalePackaging = { id: number; name: string; is_asset: boolean; stock_units: number; price_minor?: number | null; extra_price_minor?: number; use_master_price?: boolean; price_included?: boolean };
export type SaleOption = { id: number; name: string; price_minor: number; photo_url?: string|null; sale_price_minor?: number; saving_minor?:number; unit?: string; packaging?: SalePackaging[] };
export type SaleGroup = {
    id: number; name: string; min_selections: number; max_selections: number; options: SaleOption[];
};
export type SaleProduct = { packaging_ready?:boolean;unavailable_reason?:string|null;
    id: number; name: string; sku: string; description: string | null;
    gallery_url?: string; display_original_minor?:number; display_sale_minor?:number; original_price_minor?:number; sale_price_minor?:number; saving_minor?:number; automatic_promotion?:{name:string;ends_at?:string|null}|null; promotion_conditions?:any[]; promotion_available?: boolean; tags: string[]; subcategory_id?: number | null; category_name: string; category_id: number; subcategory_name: string | null; thumbnail_url: string | null;
    stock_units?: number | null; has_variants?: boolean; price_minor: number; variants: SaleOption[]; groups: SaleGroup[]; packaging?: SalePackaging[];
};
export type SaleOrder = { gateway_refund_status?:string|null;gateway_paid?:boolean;gateway_enabled?:boolean;
    parts?: PaymentPart[]; origin?: string; split_mode?: string; tax_minor: number; tax_rate_bps: number; bill_url?: string | null; qris?: { id: number; status: string; reason: string | null } | null;
    customer_id?: number | null; customer_phone?: string | null; points_earned?: number; points_balance?: number | null; reward_voucher_id?: number | null;
    id: number; cashier_name: string; customer_name: string | null; table_name: string | null;
    method: string; status: string; payment_status: string; total_minor: number;
    subtotal_minor: number; discount_minor: number; promotion: { name: string; code: string | null } | null;
    received_minor: number | null; change_minor: number; created_at: string; paid_at: string | null;
    notes: string | null; reversal_reason: string | null;
    lines?: { ready_quantity?:number; is_gift?:boolean;discount_minor?:number; id?: number; gallery_url?:string; thumbnail_url?:string|null; product_name: string; sku: string; variant_name: string | null; quantity: number;
        unit_minor: number; total_minor: number; packaging_name?: string | null; packaging_is_asset?: boolean; addons: { name: string; group_name: string; price_minor: number }[] }[];
};
export const saleMoney = (minor: number) => new Intl.NumberFormat(usePreferences().locale === 'en' ? 'en-ID' : 'id-ID', {
    style: 'currency', currency: 'IDR', minimumFractionDigits: minor % 100 === 0 ? 0 : 2,
}).format(minor / 100);
export const saleRequestKey = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
export const saleMethods = [{ title: 'Tunai', value: 'cash' }, { title: 'Transfer', value: 'transfer' }, { title: 'QRIS', value: 'qris_static' }];
export const saleStatus = (status: string) => ({
    awaiting_payment: 'Menunggu pembayaran', awaiting_verification: 'Verifikasi pembayaran', queued: 'Antrean', preparing: 'Disiapkan', ready: 'Siap', completed: 'Selesai',
    cancelled: 'Dibatalkan', pending: 'Belum dibayar', paid: 'Lunas', refunded: 'Dikembalikan',
}[status] ?? status);
export class SaleError extends Error {
    constructor(message: string, public detail: { code?: string; tax_minor?: number; tax_rate_bps?: number; discount_minor?: number; lines?: { unit_minor: number }[] }) {
        super(message);
    }
}
export async function saleRequest(merchant: number, path: string, method = 'GET', body?: object) {
    const response = await apiFetch('/api/v1/pos/' + merchant + '/' + path, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json();
    if (!response.ok) throw new SaleError(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan gagal. Coba lagi.', data);
    return data;
}

export const saleStatusColor = (status: string) => ({ awaiting_payment: "warning", awaiting_verification: "purple", queued: "info", preparing: "orange", ready: "teal", completed: "success", cancelled: "error", pending: "warning", paid: "success", refunded: "error", review: "purple", rejected: "error", void: "secondary" }[status] ?? "secondary");

export const orderPaymentLabel = (order: { status: string; payment_status: string }) =>
    order.status === 'awaiting_verification' && order.payment_status === 'pending'
        ? 'Menunggu konfirmasi'
        : saleStatus(order.payment_status);
