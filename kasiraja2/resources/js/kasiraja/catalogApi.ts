import { apiFetch } from './http';
export interface Classification {
    id: number;
    parent_id: number | null;
    name: string;
    name_en: string | null;
}

export interface Product {
    custom_tags?:string[]; is_featured: boolean; is_specialty: boolean;
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    description: string | null;
    selling_price: string;
    cost_price: string | null;
    type: string;
    stock_units?: number | null;
    low_stock?: boolean;
    is_active: boolean;
    has_variants?: boolean;
    category_id: number;
    category_name: string;
    subcategory_id: number | null;
    subcategory_name: string | null;
    classification_archived: boolean;
    branch_selling_price: string | null;
    branch_is_available: boolean;
    effective_selling_price: string;
    effective_available: boolean;
    photo_url: string | null;
    thumbnail_url: string | null;
}

export function catalogRequest(merchant: number, path: string, method = 'GET', body?: object) {
    return apiFetch('/api/v1/catalog/' + merchant + '/' + path, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content ?? '',
        },
        body: body ? JSON.stringify(body) : undefined,
    });
}

export interface AddonOption {
    id?: number;
    name: string;
    price_delta: string;
    unit?: string;
    components?: { input_unit?:string; input_quantity?:string; inventory_item_id: number | null; quantity: string; name?: string; unit?: string; kind?: string }[];
    is_active: boolean;
}

export interface AddonGroup {
    id: number;
    name: string;
    min_selections: number;
    max_selections: number;
    is_active: boolean;
    options: AddonOption[];
}


