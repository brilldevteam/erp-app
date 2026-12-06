import { FolderKanban } from 'lucide-react';

declare global {
    function route(name: string): string;
}

export const projectCompanyMenu = (t: (key: string) => string) => [
    {
        title: t('Project Dashboard'),
        href: route('project.dashboard.index'),
        permission: 'manage-project-dashboard',
        anyPermission: ['view-video-production'],
        excludeRoles: ['production-client'],
        parent: 'dashboard',
        order: 20,
    },
    {
        title: t('Project'),
        icon: FolderKanban,
        permission: 'manage-project',
        anyPermission: ['view-video-production'],
        excludeRoles: ['production-client'],
        order: 60,
        name : 'project',
        children: [
            {
                title: t('Projects'),
                href: route('project.index'),
                permission: 'manage-project',
                anyPermission: ['view-video-production'],
                order: 5,
            },
            {
                title: t('Project Payments'),
                href: route('project-payments.index'),
                permission: 'manage-project-payments',
                order: 10,
            },
            {
                title: t('Projects Report'),
                href: route('project.report.index'),
                permission: 'manage-project-report',
                order: 20,
            },
            {
                title: t('Contractors'),
                href: route('project.contractors.index'),
                permission: 'manage-project-contractors',
                order: 10,
            },
            {
                title: t('System Setup'),
                href: route('project.task-stages.index'),
                permission: 'manage-task-stages',
                order: 30,
            },
        ],
    },
];
