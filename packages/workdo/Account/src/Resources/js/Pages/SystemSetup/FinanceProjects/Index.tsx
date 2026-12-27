import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Dialog } from "@/components/ui/dialog";
import { Input } from '@/components/ui/input';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit, Trash2, FolderKanban, Search } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import NoRecordsFound from '@/components/no-records-found';

import SystemSetupSidebar from '../SystemSetupSidebar';
import FinanceProjectForm from './FinanceProjectForm';
import { FinanceProject, TasklyOption } from './types';

interface Props {
    projects: FinanceProject[];
    tasklyProjects: TasklyOption[];
    filters: { search: string };
    auth: { user: { permissions: string[] } };
}

export default function Index() {
    const { t } = useTranslation();
    const { projects, tasklyProjects, filters, auth } = usePage<Props>().props;
    const permissions = auth.user?.permissions ?? [];
    const [search, setSearch] = useState(filters?.search ?? '');
    const [modal, setModal] = useState<{ open: boolean; project: FinanceProject | null }>({ open: false, project: null });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'account.finance-projects.destroy',
        defaultMessage: t('Are you sure you want to delete this project?')
    });

    const openModal = (project: FinanceProject | null = null) => setModal({ open: true, project });
    const closeModal = () => setModal({ open: false, project: null });

    const runSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('account.finance-projects.index'), search ? { search } : {}, { preserveState: true, replace: true });
    };

    const canEdit = permissions.includes('edit-finance-projects');
    const canDelete = permissions.includes('delete-finance-projects');

    const tableColumns = [
        { key: 'code', header: t('Code') },
        { key: 'name', header: t('Name') },
        {
            key: 'description',
            header: t('Description'),
            render: (value: string | null) => value || '-'
        },
        ...(tasklyProjects.length > 0 ? [{
            key: 'taskly_name',
            header: t('Taskly Project'),
            render: (value: string | null) => value || '-'
        }] : []),
        {
            key: 'status',
            header: t('Status'),
            render: (status: string) => (
                <span className={`px-2 py-1 rounded-full text-sm ${
                    status === 'active' ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' : 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300'
                }`}>
                    {status === 'active' ? t('Active') : t('Closed')}
                </span>
            )
        },
        ...(canEdit || canDelete ? [{
            key: 'actions',
            header: t('Action'),
            render: (_: unknown, project: FinanceProject) => (
                <div className="flex gap-1">
                    {canEdit && (
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" onClick={() => openModal(project)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                    <Edit className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                        </Tooltip>
                    )}
                    {canDelete && (
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(project.id)} className="h-8 w-8 p-0 text-red-600 dark:text-red-300 hover:text-red-700 dark:hover:text-red-300">
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                        </Tooltip>
                    )}
                </div>
            )
        }] : [])
    ];

    return (
        <TooltipProvider>
            <AuthenticatedLayout
                breadcrumbs={[
                    { label: t('Accounting'), url: route('account.index') },
                    { label: t('System Setup') },
                    { label: t('Projects') }
                ]}
                pageTitle={t('System Setup')}
            >
                <Head title={t('Projects')} />

                <div className="flex flex-col md:flex-row gap-8">
                    <div className="md:w-64 flex-shrink-0">
                        <SystemSetupSidebar activeItem="finance-projects" />
                    </div>

                    <div className="flex-1 min-w-0">
                        <Card className="shadow-sm">
                            <CardContent className="p-6">
                                <div className="flex justify-between items-center mb-2 gap-4">
                                    <h3 className="text-lg font-medium">{t('Projects')}</h3>
                                    <div className="flex items-center gap-2">
                                        <form onSubmit={runSearch} className="flex items-center gap-2">
                                            <Input
                                                value={search}
                                                onChange={(e) => setSearch(e.target.value)}
                                                placeholder={t('Search by code or name')}
                                                className="h-9 w-56"
                                            />
                                            <Button type="submit" size="sm" variant="outline">
                                                <Search className="h-4 w-4" />
                                            </Button>
                                        </form>
                                        {permissions.includes('create-finance-projects') && tasklyProjects.length > 0 && (
                                            <Button size="sm" variant="outline" onClick={() => router.post(route('account.finance-projects.import-taskly'), {}, { preserveScroll: true })}>
                                                {t('Import from Taskly')}
                                            </Button>
                                        )}
                                        {permissions.includes('create-finance-projects') && (
                                            <Tooltip delayDuration={0}>
                                                <TooltipTrigger asChild>
                                                    <Button size="sm" onClick={() => openModal()}>
                                                        <Plus className="h-4 w-4" />
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent><p>{t('Create')}</p></TooltipContent>
                                            </Tooltip>
                                        )}
                                    </div>
                                </div>
                                <p className="text-sm text-muted-foreground mb-6">
                                    {t('Income and expense lines can be tagged with a project, so profit can be shown for each project. A project can be linked to a Taskly project, but finance does not need Taskly.')}
                                </p>
                                <div className="overflow-auto max-h-[75vh] w-full">
                                    <div className="min-w-[600px]">
                                        <DataTable
                                            data={projects}
                                            columns={tableColumns}
                                            className="rounded-none"
                                            emptyState={
                                                <NoRecordsFound
                                                    icon={FolderKanban}
                                                    title={t('No projects found')}
                                                    description={t('Get started by creating your first project.')}
                                                    createPermission="create-finance-projects"
                                                    onCreateClick={() => openModal()}
                                                    createButtonText={t('Create Project')}
                                                    className="h-auto"
                                                />
                                            }
                                        />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>

                <Dialog open={modal.open} onOpenChange={closeModal}>
                    {modal.open && (
                        <FinanceProjectForm key={modal.project?.id ?? 'new'} project={modal.project} tasklyProjects={tasklyProjects} onSuccess={closeModal} />
                    )}
                </Dialog>

                <ConfirmationDialog
                    open={deleteState.isOpen}
                    onOpenChange={closeDeleteDialog}
                    title={t('Delete Project')}
                    message={deleteState.message}
                    confirmText={t('Delete')}
                    onConfirm={confirmDelete}
                    variant="destructive"
                />
            </AuthenticatedLayout>
        </TooltipProvider>
    );
}
