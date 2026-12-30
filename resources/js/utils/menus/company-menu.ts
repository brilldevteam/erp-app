import { LayoutGrid, Sparkles, Users, Settings, Image, CreditCard, Headphones, ShoppingCart, MessageCircle, Replace, Receipt, Bot, FileText, Import } from 'lucide-react';
import { NavItem } from '@/types';

export const getCompanyMenu = (t: (key: string) => string): NavItem[] => [
    {
        title: t('Dashboard'),
        icon: LayoutGrid,
        permission: 'manage-dashboard',
        name: 'dashboard',
        order: 1,
    },
    {
        title: t("What's new"),
        href: route('whats-new'),
        icon: Sparkles,
        order: 2,
    },
    {
        title: t('User Management'),
        icon: Users,
        permission: 'manage-users',
        order: 10,
        children: [
            {
                title: t('Roles'),
                href: route('roles.index'),
                permission: 'manage-roles',
            },
            {
                title: t('Users'),
                href: route('users.index'),
                permission: 'manage-users',
            },
        ],
    },
    {
        title: t('Proposal'),
        href: route('sales-proposals.index'),
        icon: Replace,
        permission: 'manage-sales-proposals',
        order: 20,
    },
    {
        title: t('Sales'),
        icon: Receipt,
        name: 'sales',
        permission: 'manage-sales-invoices',
        anyPermission: ['manage-customers', 'manage-customer-payments', 'manage-credit-notes', 'manage-quotations', 'manage-sales-return-invoices'],
        order: 35,
        children: [
            {
                title: t('Sales Invoices'),
                href: route('sales-invoices.index'),
                permission: 'manage-sales-invoices',
                order: 30,
            },
            {
                title: t('Invoice Returns'),
                href: route('sales-returns.index'),
                permission: 'manage-sales-return-invoices',
                order: 35,
            },
        ],
    },
    {
        title: t('Templates'),
        href: route('document-templates.index'),
        icon: FileText,
        permission: 'view-document-templates',
        order: 34,
    },
    {
        title: t('Purchases'),
        name: 'purchase',
        icon: ShoppingCart,
        permission: 'manage-purchase-invoices',
        anyPermission: ['manage-vendors', 'manage-expenses', 'manage-vendor-payments', 'manage-debit-notes', 'manage-purchase-orders', 'manage-purchase-return-invoices', 'manage-warehouses', 'manage-transfers'],
        order: 36,
        children: [
            {
                title: t('Bills'),
                href: route('purchase-invoices.index'),
                permission: 'manage-purchase-invoices',
                order: 30,
            },
            {
                title: t('Purchase Returns'),
                href: route('purchase-returns.index'),
                permission: 'manage-purchase-return-invoices',
                order: 35,
            },
            {
                title: t('Warehouses'),
                href: route('warehouses.index'),
                permission: 'manage-warehouses',
                order: 60,
            },
            {
                title: t('Transfers'),
                href: route('transfers.index'),
                permission: 'manage-transfers',
                order: 70,
            },
        ],
    },
    {
        title: t('Bulk Import'),
        href: route('zoho-migrations.index'),
        icon: Import,
        permission: 'view-zoho-migrations',
        order: 37,
    },
    {
        title: t('Media Library'),
        href: route('media-library'),
        icon: Image,
        permission: 'manage-media',
        order: 2900,
    },
    {
        title: t('Messenger'),
        href: route('messenger.index'),
        icon: MessageCircle,
        permission: 'manage-messenger',
        order: 2940,
    },
    {
        title: t('AI Agent'),
        href: route('ai-agent.chat.page'),
        icon: Bot,
        permission: 'manage-ai-agent',
        order: 2945,
    },
    {
        title: t('Helpdesk'),
        icon: Headphones,
        permission: 'manage-helpdesk-tickets',
        anyPermission: ['view-helpdesk-records'],
        order: 2950,
        children: [
            {
                title: t('Tickets'),
                href: route('helpdesk-tickets.index'),
                permission: 'manage-helpdesk-tickets',
            },
            {
                title: t('Ticket Records'),
                href: route('helpdesk-tickets.records'),
                permission: 'view-helpdesk-records',
            },
        ],
    },
    {
        title: t('Plan'),
        icon: CreditCard,
        permission: 'manage-plans',
        order: 2980,
        children: [
            {
                title: t('Setup Subscription Plan'),
                href: route('plans.index'),
                permission: 'manage-plans',
            },
            {
                title: t('Bank Transfer Requests'),
                href: route('bank-transfer.index'),
                permission: 'manage-bank-transfer-requests',
            },
            {
                title: t('Orders'),
                href: route('orders.index'),
                permission: 'manage-orders',
            }
        ]
    },
    {
        title: t('Settings'),
        href: route('settings.index'),
        icon: Settings,
        permission: 'manage-settings',
        order: 3000,
    },
];
