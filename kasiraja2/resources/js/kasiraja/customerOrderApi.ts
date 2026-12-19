export type CustomerRequest = {
    tax_minor: number; tax_rate_bps: number; bill_url?: string | null; qris?: { id: number; status: string; reason: string | null } | null;
    id: number; customer_name: string; table_name: string | null; notes: string | null; status: 'pending' | 'accepted' | 'rejected';
    order_id: number | null; order_status: string | null; payment_status: string; rejection_reason: string | null;
    total_minor: number; original_total_minor: number; created_at: string; tracking_url?: string;
    lines: { is_gift?:boolean; product_name: string; packaging_name?: string | null; packaging_is_asset?: boolean; packaging_options?: { id: number; name: string; is_asset: boolean; price_minor?: number | null; extra_price_minor?: number; use_master_price?: boolean; price_included?: boolean }[]; variant_name: string | null; quantity: number; total_minor: number; addons: { name: string }[] }[];
};
export const requestStatus = (status: string) => ({ pending: 'Menunggu konfirmasi', accepted: 'Diterima kasir', rejected: 'Ditolak' }[status] ?? status);
