import { BriefcaseBusiness, Layers, Package, ChefHat, Boxes, History, ClipboardCheck } from 'lucide-react';

declare global {
    function route(name: string): string;
}

export const productserviceCompanyMenu = (t: (key: string) => string) => [
    {
        title: t('Product & Service'),
        icon: Layers,
        anyPermission: ['manage-products', 'manage-services', 'manage-product-service-item'],
        parent: 'settings',
        order: 37,
        children: [
            {
                title: t('Products'),
                icon: Package,
                href: route('product-service.products.index'),
                permission: 'manage-products',
            },
            {
                title: t('Services'),
                icon: BriefcaseBusiness,
                href: route('product-service.services.index'),
                permission: 'manage-services',
            },
            {
                title: t('Stock'),
                icon: Boxes,
                href: route('product-service.stock.index'),
                permission: 'manage-stock',
            },
            {
                title: t('Stock Movements'),
                icon: History,
                href: route('product-service.stock.movements'),
                permission: 'manage-stock',
            },
            {
                title: t('Stock Counts'),
                icon: ClipboardCheck,
                href: route('product-service.stock-counts.index'),
                permission: 'manage-stock-counts',
            },
            {
                title: t('Recipes (BoM)'),
                icon: ChefHat,
                href: route('product-service.recipes.index'),
                permission: 'manage-products',
            },
            {
                title: t('System Setup'),
                href: route('product-service.item-categories.index'),
                permission: 'manage-product-service-item',
            },
        ],
    },
];
