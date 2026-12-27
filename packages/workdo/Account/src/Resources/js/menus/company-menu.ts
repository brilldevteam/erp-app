import { Calculator, Building2, CreditCard, FileText, Landmark, BarChart3 } from 'lucide-react';

declare global {
    function route(name: string): string;
}

export const accountCompanyMenu = (t: (key: string) => string) => [
    {
        title: t('Account Dashboard'),
        href: route('account.index'),
        permission: 'manage-account-dashboard',
        parent: 'dashboard',
        order: 20,
    },
    {
        title: t('Customers'),
        href: route('account.customers.index'),
        permission: 'manage-customers',
        parent: 'sales',
        order: 10,
    },
    {
        title: t('Payment Received'),
        href: route('account.customer-payments.index'),
        permission: 'manage-customer-payments',
        parent: 'sales',
        order: 40,
    },
    {
        title: t('Credit Notes'),
        href: route('account.credit-notes.index'),
        permission: 'manage-credit-notes',
        parent: 'sales',
        order: 50,
    },
    {
        title: t('Vendors'),
        href: route('account.vendors.index'),
        permission: 'manage-vendors',
        parent: 'purchase',
        order: 10,
    },
    {
        title: t('Vendor Bank Accounts'),
        href: route('account.vendor-bank-accounts.index'),
        permission: 'manage-vendor-bank-accounts',
        parent: 'purchase',
        order: 11,
    },
    {
        title: t('Expenses'),
        href: route('account.expenses.index'),
        permission: 'manage-expenses',
        parent: 'purchase',
        order: 20,
    },
    {
        title: t('Payments Made'),
        href: route('account.vendor-payments.index'),
        permission: 'manage-vendor-payments',
        parent: 'purchase',
        order: 40,
    },
    {
        title: t('Debit Notes'),
        href: route('account.debit-notes.index'),
        permission: 'manage-debit-notes',
        parent: 'purchase',
        order: 50,
    },
    {
        title: t('Accounting'),
        icon: Calculator,
        permission: 'manage-account',
        name : 'account',
        order: 38,
        children: [
            {
                title: t('Banking'),
                permission: 'manage-bank-accounts',
                order: 30,
                children: [
                    {
                        title: t('Accounts'),
                        href: route('account.bank-accounts.index'),
                        permission: 'manage-bank-accounts',
                    },
                    {
                        title: t('Transactions'),
                        href: route('account.bank-transactions.index'),
                        permission: 'manage-bank-transactions',
                    },
                    {
                        title: t('Bank Reconciliation'),
                        href: route('account.bank-reconciliations.index'),
                        permission: 'manage-bank-transactions',
                    },
                    {
                        title: t('Transfers'),
                        href: route('account.bank-transfers.index'),
                        permission: 'manage-bank-transfers',
                    },
                ],
            },
            {
                title: t('Chart Of Accounts'),
                href: route('account.chart-of-accounts.index'),
                permission: 'manage-chart-of-accounts',
                order: 40,
            },
            {
                title: t('Revenue'),
                href: route('account.revenues.index'),
                permission: 'manage-revenues',
                order: 70,
            },
            {
                title: t('Journal Entries'),
                href: route('account.journal-entries.index'),
                permission: 'manage-journal-entries',
                order: 105,
            },
            {
                title: t('Period Closing'),
                href: route('account.accounting-periods.index'),
                permission: 'view-accounting-periods',
                order: 110,
            },
            {
                title: t('System Setup'),
                href: route('account.account-types.index'),
                permission: 'manage-account-types',
                order: 120,
            },
        ],
    },
    {
        // Lives in the Reports menu with the other accounting reports (Sithari's review, Dec 2026).
        title: t('Accounting Reports'),
        icon: BarChart3,
        href: route('account.reports.index'),
        permission: 'manage-account-reports',
        parent: 'reports',
        order: 45,
    },
];
