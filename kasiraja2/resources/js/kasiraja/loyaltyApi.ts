import { apiFetch } from './http';
export type LoyaltyVoucher = { id: number; name: string; code: string; type: string; status: string; point_cost: number; expires_at: string | null; order_id: number | null };
export type LoyaltyWallet = { customer: { id: number; name: string; phone: string; phone_normalized: string | null }; balance: number; registered: boolean; vouchers: LoyaltyVoucher[]; rule: { enabled: boolean }; voucher_page?: number; voucher_last?: number };
export type LoyaltyReward = { id: number; name: string; type: string; point_cost: number; valid_days: number | null };
export async function loyaltyRequest(merchant: number, path: string, method = 'GET', body?: object) {
 const response = await apiFetch('/api/v1/loyalty/' + merchant + '/' + path, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: body ? JSON.stringify(body) : undefined });
 const data = await response.json(); if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan poin gagal.'); return data;
}
export const voucherStatus = (status: string) => ({ available: 'Tersedia', reserved: 'Dicadangkan', used: 'Terpakai', expired: 'Kedaluwarsa', revoked: 'Dibatalkan' }[status] ?? status);
