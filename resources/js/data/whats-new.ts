// Release notes shown on the What's new page (newest first).
// Only list features users can open today. Work that is built but still switched off
// waits for its approval before it appears here.

export type WhatsNewArea = 'workspace' | 'finance' | 'hr' | 'reports';

export interface WhatsNewFeature {
    title: string;
    body: string;
    area: WhatsNewArea;
    icon: string; // lucide icon name, mapped on the page
}

export interface WhatsNewRelease {
    id: string;
    date: string; // ISO date
    version?: string; // ERP version this release shipped in, e.g. 8.7.2
    headline: string;
    summary: string;
    features: WhatsNewFeature[];
}

export const WHATS_NEW: WhatsNewRelease[] = [
    {
        id: '2026-12-28-workspace',
        date: '2026-12-28',
        version: '8.7.2',
        headline: 'Make the workspace yours: themes, styles, your status and a faster language switch.',
        summary:
            'Open the sun icon in the top bar to pick light or dark, an accent colour and a style for the menu. Your choices follow you to every page. Set your status so your team knows when you are free.',
        features: [
            {
                title: 'Appearance panel',
                body: 'Choose Light, Dark or System, one of eight accent colours, and where notifications appear. Reset to defaults puts everything back in one click.',
                area: 'workspace',
                icon: 'palette',
            },
            {
                title: 'Four workspace styles',
                body: 'Floating, Glass, Wazely and Minimal. Floating and Glass turn the menu and the top bar into matching cards, and Wazely sets them on the Wazely colour gradient.',
                area: 'workspace',
                icon: 'layers',
            },
            {
                title: 'Active status',
                body: 'Show yourself as Available, Away or Busy from the top bar. Your team sees the same colour next to your name in Messenger.',
                area: 'workspace',
                icon: 'status',
            },
            {
                title: 'Language in the top bar',
                body: 'Switch the language from the top bar in two clicks instead of opening your profile menu.',
                area: 'workspace',
                icon: 'languages',
            },
            {
                title: 'What\'s new',
                body: 'This page. New features land here first, newest at the top.',
                area: 'workspace',
                icon: 'sparkles',
            },
        ],
    },
    {
        id: '2026-12-28-hr',
        date: '2026-12-28',
        version: '8.7.2',
        headline: 'HR Advanced: employee files, leave, requests, loans and exits in one place.',
        summary:
            'HR Advanced brings the full employee record together with leave balances, request forms with approvals, staff loans and end of service. Documents and passports come with expiry alerts.',
        features: [
            {
                title: 'Complete employee files',
                body: 'Personal, job, contact and bank details on one profile, plus documents with expiry dates and alerts before they run out.',
                area: 'hr',
                icon: 'users',
            },
            {
                title: 'Leave with balances',
                body: 'Request and approve leave against each employee\'s balance. Approval stops when a set yearly allowance would go below zero.',
                area: 'hr',
                icon: 'calendar',
            },
            {
                title: 'Request forms and approvals',
                body: 'Leave, loan and clearance forms move through your approval steps, and each form keeps its own history.',
                area: 'hr',
                icon: 'approvals',
            },
            {
                title: 'Staff loans',
                body: 'Record a loan, follow what is still owed and see the repayment schedule.',
                area: 'hr',
                icon: 'wallet',
            },
            {
                title: 'Passport custody and exits',
                body: 'Track where each passport is held, and handle resignations and final settlements step by step.',
                area: 'hr',
                icon: 'passport',
            },
            {
                title: 'Import your staff',
                body: 'Bring employees in from a spreadsheet instead of typing each one.',
                area: 'hr',
                icon: 'import',
            },
        ],
    },
    {
        id: '2026-12-23-finance',
        date: '2026-12-23',
        version: '8.7.2',
        headline: 'Cost centres across your documents, and finance reports you can export.',
        summary:
            'Tag sales invoices, bills, expenses, revenue and journals with a cost centre and see profit by centre. New check reports point out stock count differences and bills that do not match their purchase order.',
        features: [
            {
                title: 'Cost centres on every document',
                body: 'Pick a cost centre on sales invoices, bills, expenses, revenue and manual journals. It carries through to the journal lines.',
                area: 'finance',
                icon: 'landmark',
            },
            {
                title: 'Profit & Loss by Cost Centre',
                body: 'Income and expenses side by side for each centre, with drill-down to the journals behind every amount. Export to PDF or Excel.',
                area: 'reports',
                icon: 'pie',
            },
            {
                title: 'Cost Centre Movements',
                body: 'Every posted movement for a centre over a period, with the same drill-down and exports.',
                area: 'reports',
                icon: 'chart',
            },
            {
                title: 'Stock count variance',
                body: 'See the difference between counted and recorded stock. Items without a reliable cost show as Unknown instead of zero.',
                area: 'reports',
                icon: 'boxes',
            },
            {
                title: 'PO vs Bill differences',
                body: 'Compare bills with their purchase orders line by line and spot quantity or price differences before you pay.',
                area: 'reports',
                icon: 'receipt',
            },
            {
                title: 'Employee data gaps',
                body: 'A list of employees missing details such as QID, bank details or nationality, so HR can fill them in.',
                area: 'hr',
                icon: 'clipboard',
            },
            {
                title: 'Safer bank details in reports',
                body: 'Users who only have report access see bank account numbers masked to the last four digits, on screen, in print and in Excel.',
                area: 'finance',
                icon: 'shield',
            },
        ],
    },
];
