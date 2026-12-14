import { FileBarChart } from 'lucide-react';

declare global {
    function route(name: string): string;
}

export const smartreportsCompanyMenu = (t: (key: string) => string) => [
    {
        title: t('Smart Reports'),
        icon: FileBarChart,
        href: route('smart-reports.index'),
        permission: 'manage-smart-reports',
        parent: '',
        order: 462,
    },
    {
        // HRM reports shown in the Reports menu (Sithari's review, Dec 2026). Needs the HRM module.
        title: t('HRM Reports'),
        icon: FileBarChart,
        anyPermission: ['manage-attendance-reports', 'manage-payroll-reports', 'manage-leave-reports'],
        module: 'Hrm',
        parent: 'reports',
        order: 60,
        children: [
            {
                title: t('Attendance Report'),
                href: route('smart-reports.attendance.report'),
                permission: 'manage-attendance-reports',
                order: 10,
            },
            {
                title: t('Payroll Report'),
                href: route('smart-reports.payroll.report'),
                permission: 'manage-payroll-reports',
                order: 20,
            },
            {
                title: t('Leave Report'),
                href: route('smart-reports.leave.report'),
                permission: 'manage-leave-reports',
                order: 30,
            },
        ],
    },
];
