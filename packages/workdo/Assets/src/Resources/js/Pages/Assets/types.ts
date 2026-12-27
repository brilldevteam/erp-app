import { PaginatedData, ModalState, AuthContext } from '@/types/common';

export interface Category {
    id: number;
    name: string;
}

export interface Asset {
    id: number;
    name: string;
    purchase_date: string;
    supported_date?: string;
    serial_code: string;
    quantity: number;
    unit_price: number;
    purchase_cost: number;
    warranty_period?: string;
    location?: string;
    location_id?: number;
    description?: string;
    image?: string;
    category_id?: number;
    category?: Category;
    vendor_id?: number | null;
    cost_centre_id?: number | null;
    purchase_voucher_no?: string | null;
    vendor?: { id: number; company_name: string } | null;
    assetLocation?: {
        id: number;
        name: string;
        code: string;
    };
    created_at: string;
    /** Set while the asset is sold or scrapped. */
    active_disposal?: AssetDisposal | null;
}

export interface AssetDisposal {
    id: number;
    disposal_date: string;
    disposal_type: 'sold' | 'scrapped';
    proceeds: number;
    reason: string;
}

export interface CreateAssetFormData {
    name: string;
    purchase_date: string;
    supported_date: string;
    serial_code: string;
    quantity: string;
    unit_price: string;
    purchase_cost: string;
    warranty_period: string;
    location: string;
    location_id: string;
    description: string;
    image: string;
    category_id: string;
    vendor_id: string;
    purchase_voucher_no: string;
    cost_centre_id: string;
}

export interface EditAssetFormData {
    name: string;
    purchase_date: string;
    supported_date: string;
    serial_code: string;
    quantity: string;
    unit_price: string;
    purchase_cost: string;
    warranty_period: string;
    location: string;
    location_id: string;
    description: string;
    image: string;
    category_id: string;
    vendor_id: string;
    purchase_voucher_no: string;
    cost_centre_id: string;
}

export interface AssetFilters {
    name: string;
    serial_code: string;
    location: string;
    category_id: string;
}

export type PaginatedAssets = PaginatedData<Asset>;
export type AssetModalState = Omit<ModalState<Asset>, 'mode'> & { mode: ModalState<Asset>['mode'] | 'view' | 'dispose' };

export interface AssetsIndexProps {
    assets: PaginatedAssets;
    auth: AuthContext;
    categories: any[];
    locations: any[];
    summary: {
        totalAssets: number;
        availableAssets: number;
        underMaintenance: number;
        totalPurchaseCost: number;
    };
    [key: string]: unknown;
}

export interface CreateAssetProps {
    onSuccess: () => void;
}

export interface EditAssetProps {
    asset: Asset;
    onSuccess: () => void;
}

export interface AssetShowProps {
    asset: Asset;
    [key: string]: unknown;
}