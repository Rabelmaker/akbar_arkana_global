export type InventoryChoice = { id: number; name: string; unit: string; kind: string; size?: string | null; is_asset?: boolean; archived_at?: string | null; selling_price?: string; cost_price?: string | null };
export type PackagingPrice = { inventory_item_id: number | null; quantity: string; selling_price?: string | null; cost_price?: string | null; price_included?: boolean; use_master_price?: boolean };
export type VariantDraft = { photo_url?:string|null; photo_file?:File[]; remove_photo?:boolean; opening_stock?: string; minimum_stock?: string; id?: number; name: string; sku: string; barcode: string | null; selling_price: string | null; cost_price: string | null; is_active: boolean; custom_configuration: boolean; packaging: PackagingPrice[] };
export type ProductConfiguration = { packaging: PackagingPrice[]; variants: VariantDraft[]; group_ids: number[] };
export const emptyConfiguration = (): ProductConfiguration => ({ packaging: [], variants: [], group_ids: [] });
