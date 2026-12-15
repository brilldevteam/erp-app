import { Store } from 'lucide-react';

declare global {
    function route(name: string): string;
}

export const posCompanyMenu = (t: (key: string) => string) => [
    {
        title: t('POS Dashboard'),
        href: route('pos.index'),
        permission: 'manage-pos-dashboard',
        parent: 'dashboard',
        order: 40,
    },
    {
        title: t('POS'),
        icon: Store,
        permission: 'manage-pos',
        order: 66,
        children: [
            {
                title: t('Add POS'),
                href: route('pos.create'),
                permission: 'create-pos',
            },
            {
                title: t('Floor'),
                href: route('pos.floor'),
                permission: 'manage-pos-kitchen',
            },
            {
                title: t('Kitchen'),
                href: route('pos.kitchen'),
                permission: 'view-pos-kitchen-screen',
            },
            {
                title: t('Tables'),
                href: route('pos.tables'),
                permission: 'manage-pos-tables',
            },
            {
                title: t('POS Orders'),
                href: route('pos.orders'),
                permission: 'manage-pos-orders',
            },
            {
                title: t('POS Returns'),
                href: route('pos.returns.index'),
                permission: 'manage-pos-returns',
            },
            {
                title: t('Print Barcode'),
                href: route('pos.barcode'),
                permission: 'manage-pos-barcodes',
            },
            {
                title: t('Billing Counters'),
                href: route('pos.billing-counters'),
                permission: 'manage-pos-billing-counters',
            },
            {
                title: t('Discounts'),
                href: route('pos.discounts.index'),
                permission: 'manage-pos-discounts',
            },
            {
                title: t('Reports'),
                permission: 'manage-pos-reports',
                children: [
                    {
                        title: t('Sales Report'),
                        href: route('pos.reports.sales'),
                        permission: 'view-pos-reports',
                    },
                    {
                        title: t('Product Report'),
                        href: route('pos.reports.products'),
                        permission: 'view-pos-reports',
                    },
                    {
                        title: t('COGS Report'),
                        href: route('pos.reports.cogs'),
                        permission: 'view-pos-reports',
                    },
                    {
                        title: t('Raw Material Report'),
                        href: route('pos.reports.raw-materials'),
                        permission: 'view-pos-reports',
                    },
                    {
                        title: t('Customer Report'),
                        href: route('pos.reports.customers'),
                        permission: 'view-pos-reports',
                    }
                ],
            },
        ],
    },
];