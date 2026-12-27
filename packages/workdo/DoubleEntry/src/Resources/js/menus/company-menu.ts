import { BookOpen } from 'lucide-react';

declare global {
    function route(name: string): string;
}

export const doubleentryCompanyMenu = (t: (key: string) => string) => [
    {
        title: t('Reports'),
        icon: BookOpen,
        permission: 'manage-double-entry',
        anyPermission: ['view-audit-trail'],
        // Other modules add their reports here with parent: 'reports' (Accounting, HRM).
        name: 'reports',
        order: 39,
        children: [
            {
                title: t('Ledger Summary'),
                href: route('double-entry.ledger-summary.index'),
                permission: 'manage-ledger-summary',
                order: 10
            },
            {
                title: t('Trial Balance'),
                href: route('double-entry.trial-balance.index'),
                permission: 'manage-trial-balance',
                order: 20
            },
            {
                title: t('Balance Sheets'),
                href: route('double-entry.balance-sheets.index'),
                permission: 'manage-balance-sheets',
                order: 30
            },
            {
                title: t('Profit & Loss'),
                href: route('double-entry.profit-loss.index'),
                permission: 'manage-profit-loss',
                order: 40
            },
            {
                title: t('Reports'),
                href: route('double-entry.reports.index'),
                permission: 'manage-double-entry-reports',
                order: 50
            },
            {
                title: t('IFRS Mapping'),
                href: route('double-entry.ifrs-mapping.index'),
                permission: 'manage-ifrs-mapping',
                order: 55
            },
            {
                title: t('Accrual and Deferral Schedules'),
                href: route('double-entry.period-schedules.index'),
                permission: 'manage-period-schedules',
                order: 56
            },
            {
                title: t('FX Revaluation'),
                href: route('double-entry.fx-revaluation.index'),
                permission: 'manage-fx-revaluation',
                order: 57
            },
            {
                title: t('Expected Credit Loss'),
                href: route('double-entry.ecl.index'),
                permission: 'manage-ecl-preview',
                order: 58
            },
            {
                title: t('Gratuity'),
                href: route('double-entry.gratuity.index'),
                permission: 'manage-gratuity-preview',
                order: 59
            },
            {
                title: t('Pension'),
                href: route('double-entry.pension.index'),
                permission: 'manage-pension-preview',
                order: 60
            },
            {
                title: t('WPS'),
                href: route('double-entry.wps.index'),
                permission: 'manage-wps-preview',
                order: 61
            },
            {
                title: t('Payroll Posting'),
                href: route('double-entry.payroll-posting.index'),
                permission: 'manage-payroll-posting',
                order: 61
            },
            {
                title: t('Credit Limits'),
                href: route('double-entry.credit-limits.index'),
                permission: 'manage-credit-limit-preview',
                order: 62
            },
            {
                title: t('Collectors and Targets'),
                href: route('double-entry.collection-targets.index'),
                permission: 'manage-collection-targets',
                order: 62
            },
            {
                title: t('Budgets'),
                href: route('double-entry.budgets.index'),
                permission: 'manage-gl-budgets',
                order: 62
            },
            {
                title: t('Loans'),
                href: route('double-entry.loans.index'),
                permission: 'manage-loan-register',
                order: 63
            },
            {
                title: t('Capital Work in Progress'),
                href: route('double-entry.cwip.index'),
                permission: 'manage-cwip',
                order: 64
            },
            {
                title: t('Group Reporting'),
                href: route('double-entry.group-reporting.index'),
                permission: 'manage-group-reporting',
                order: 65
            },
            {
                title: t('Close Checklist'),
                href: route('double-entry.close-checklist.index'),
                permission: 'view-close-checklist',
                order: 66
            },
            {
                title: t('Cash Forecast and Report Emails'),
                href: route('double-entry.report-schedules.index'),
                permission: 'manage-report-schedules',
                order: 67
            },
            {
                title: t('Audit Trail'),
                href: route('double-entry.audit-trail.index'),
                permission: 'view-audit-trail',
                order: 60
            }
        ],
    },
];
