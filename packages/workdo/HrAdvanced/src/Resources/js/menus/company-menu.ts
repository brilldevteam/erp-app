import { Bell, Inbox, FilePen, PenLine, LayoutTemplate, GitBranch, Settings2, UserRoundCheck, ClipboardList, BookUser, CalendarDays, CalendarRange, PlaneTakeoff, ScrollText, Scale, FileText, FileType2, History, KeyRound, LayoutDashboard, ListChecks, Building2, Upload, UserSquare, Users, Banknote, DoorOpen, SlidersHorizontal, BarChart3, Mail, ShieldCheck } from 'lucide-react';

declare global {
    function route(name: string): string;
}

export const hradvancedCompanyMenu = (t: (key: string) => string) => [
    {
        title: t('HR Advanced'),
        icon: UserSquare,
        permission: 'manage-hr-advanced',
        order: 1360,
        children: [
            { title: t('Dashboard'), icon: LayoutDashboard, href: route('hra.dashboard'), permission: 'manage-hr-advanced' },
            { title: t('Reports'), icon: BarChart3, href: route('hra.reports.index'), permission: 'view-hra-reports' },
            { title: t('Alerts'), icon: Bell, href: route('hra.alerts.index'), permission: 'manage-hr-advanced' },
            { title: t('Profiles'), icon: Users, href: route('hra.employees.index'), permission: 'view-hra-profiles' },
            { title: t('Documents'), icon: FileText, href: route('hra.documents.index'), permission: 'view-hra-documents' },
            { title: t('Passports'), icon: BookUser, href: route('hra.passport.index'), permission: 'manage-hra-passport-custody' },
            { title: t('Masters'), icon: ListChecks, href: route('hra.masters.index'), permission: 'view-hra-masters' },
            { title: t('Establishments'), icon: Building2, href: route('hra.establishments.index'), permission: 'view-hra-establishments' },
            { title: t('Document Types'), icon: FileType2, href: route('hra.document-types.index'), permission: 'manage-hra-document-types' },
            { title: t('Access'), icon: KeyRound, href: route('hra.user-establishments.index'), permission: 'edit-hra-establishments' },
            { title: t('Import'), icon: Upload, href: route('hra.import.index'), permission: 'import-hra-data' },
            { title: t('Audit Log'), icon: History, href: route('hra.audit.index'), permission: 'view-hra-audit-log' },
        ],
    },
    {
        title: t('Leave'),
        icon: CalendarDays,
        permission: 'view-hra-leave',
        order: 1361,
        children: [
            { title: t('Leave requests'), icon: CalendarDays, href: route('hra.leave.index'), permission: 'view-hra-leave' },
            { title: t('On leave'), icon: PlaneTakeoff, href: route('hra.leave.on-leave'), permission: 'view-hra-leave' },
            { title: t('Leave calendar'), icon: CalendarRange, href: route('hra.leave.calendar'), permission: 'view-hra-leave-calendar' },
            { title: t('Leave balances'), icon: Scale, href: route('hra.leave.balances.index'), permission: 'view-hra-leave-ledger' },
            { title: t('Leave policies'), icon: ScrollText, href: route('hra.leave.policies.index'), permission: 'manage-hra-leave-policies' },
        ],
    },
    {
        // No group permission: every signed-in user sees their own approval inbox and delegations.
        title: t('Approvals'),
        icon: Inbox,
        order: 1362,
        children: [
            { title: t('Approval inbox'), icon: Inbox, href: route('hra.approvals.inbox') },
            { title: t('All requests'), icon: ClipboardList, href: route('hra.approvals.requests'), permission: 'view-hra-approvals-all' },
            { title: t('Delegations'), icon: UserRoundCheck, href: route('hra.approvals.delegations') },
            { title: t('Approval chains'), icon: GitBranch, href: route('hra.approvals.chains.index'), permission: 'manage-hra-approval-chains' },
            { title: t('Approval settings'), icon: Settings2, href: route('hra.approvals.settings'), permission: 'manage-hra-approval-chains' },
        ],
    },
    {
        // No group permission: the list shows each user only the forms they may see (own requests, forms they approve).
        title: t('HR forms'),
        icon: FilePen,
        order: 1363,
        children: [
            { title: t('Forms'), icon: FilePen, href: route('hra.forms.index') },
            { title: t('My signature'), icon: PenLine, href: route('hra.forms.signature') },
            { title: t('Form templates'), icon: LayoutTemplate, href: route('hra.forms.templates.index'), permission: 'manage-hra-form-templates' },
        ],
    },
    {
        title: t('Money and exit'),
        icon: Banknote,
        anyPermission: ['view-hra-loans', 'view-hra-exit', 'manage-hra-money-settings', 'view-hra-reports'],
        order: 1364,
        children: [
            { title: t('Loans'), icon: Banknote, href: route('hra.loans.index'), permission: 'view-hra-loans' },
            { title: t('Exits'), icon: DoorOpen, href: route('hra.exits.index'), permission: 'view-hra-exit' },
            { title: t('Loan and settlement settings'), icon: SlidersHorizontal, href: route('hra.money-settings.index'), permission: 'manage-hra-money-settings' },
            { title: t('Alert settings'), icon: Mail, href: route('hra.notification-settings.index'), permission: 'manage-hra-money-settings' },
            { title: t('Two-step sign-in'), icon: ShieldCheck, href: route('hra.two-factor.admin'), permission: 'manage-hra-money-settings' },
        ],
    },
];
