import { apiFetch } from './http';
export async function customerApi(url: string, body?: object | FormData, method = 'GET') {
 const multipart = body instanceof FormData;
 const response = await apiFetch(url, { method, headers: { Accept: 'application/json', ...(multipart ? {} : { 'Content-Type': 'application/json' }), 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '' }, body: body ? (multipart ? body : JSON.stringify(body)) : undefined, referrerPolicy: 'same-origin' });
 const data = response.status === 204 ? {} : await response.json();
 if (data.csrf_token) { const meta = document.querySelector<HTMLMetaElement>('meta[name=csrf-token]'); if(meta) meta.content = data.csrf_token; }
 if(!response.ok) throw Object.assign(new Error(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Permintaan gagal.'), { detail: data });
 return data;
}
export type PublicCustomer = { id: number; name: string; phone: string };
export type PaymentPart = { id: number; position: number; label: string; amount_minor: number; status: string; token: string; payment_url: string; has_qr: boolean; has_proof: boolean; reason: string | null; method: string | null; received_minor: number | null };
export type SelfOrder = { preparation?:{ready_quantity:number;quantity:number;all_ready:boolean}; sandbox?:boolean;gateway_enabled?:boolean;gateway_refund_status?:string|null;gateway_paid?:boolean; merchant_id: number; customer_authenticated?: boolean; id: number; origin: string; customer_name: string | null; table_name: string | null; fulfillment: string; status: string; payment_status: string; total_minor: number; subtotal_minor: number; discount_minor: number; tax_minor: number; tax_rate_bps: number; split_mode: string; reservation_deadline: string | null; hold_locked: boolean; notes: string | null; menu_url?: string | null; bill_url: string | null; tracking_url: string | null; lines: { ready_quantity?:number; is_gift?:boolean; gallery_url?:string;variant_id?:number|null; id: number; product_name: string; variant_name: string | null; packaging_name: string | null; quantity: number; unit_minor: number; total_minor: number; addons: { name: string }[] }[]; parts: PaymentPart[]; events: { status: string; note: string | null; created_at: string }[] };
export const paymentLabel = (value: string) => ({ pending: 'Belum dibayar', review: 'Menunggu verifikasi', rejected: 'Bukti ditolak', paid: 'Lunas', refunded: 'Dikembalikan', void: 'Dibatalkan' }[value] ?? value);
