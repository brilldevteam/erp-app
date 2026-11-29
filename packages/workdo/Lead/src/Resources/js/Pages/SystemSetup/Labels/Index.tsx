import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit, Trash2, Tag } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Badge } from "@/components/ui/badge";

import Create from './Create';
import EditLabel from './Edit';
import NoRecordsFound from '@/components/no-records-found';
import { Label, LabelsIndexProps, LabelModalState } from './types';
import SystemSetupSidebar from "../SystemSetupSidebar";
import { formatDate, formatTime, formatDateTime, formatCurrency, getImagePath } from '@/utils/helpers';

export default function Index() {
    const { t } = useTranslation();
    const { labels, auth, pipelines } = usePage<LabelsIndexProps>().props;

    const [activePipeline, setActivePipeline] = useState<number>(pipelines[0]?.id || 0);
    const [modalState, setModalState] = useState<LabelModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'lead.labels.destroy',
        defaultMessage: t('Are you sure you want to delete this Label?')
    });

    const openModal = (mode: 'add' | 'edit', data: Label | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    // Filter labels by active pipeline
    const filteredLabels = labels.filter((label: Label) => label.pipeline_id === activePipeline);

    const tableColumns = [
        {
            key: 'name',
            header: t('Name'),
            sortable: true,
            render: (value: string, label: Label) => (
                <div className="inline-flex items-center">
                    <div 
                        className="px-3 py-1 rounded text-white text-sm font-medium" 
                        style={{ backgroundColor: label.color || '#FF6B6B' }}
                    >
                        {label.name}
                    </div>
                </div>
            )
        },
        ...(auth.user?.permissions?.some((p: string) => ['edit-labels', 'delete-labels'].includes(p)) ? [{
            key: 'actions',
            header: t('Action'),
            render: (_: any, label: Label) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('edit-labels') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', label)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                        <Edit className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Edit')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('delete-labels') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(label.id)}
                                        className="h-8 w-8 p-0 text-red-600 dark:text-red-300 hover:text-red-700 dark:hover:text-red-300"
                                    >
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Delete')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                    </TooltipProvider>
                </div>
            )
        }] : [])
    ];

    return (
        <TooltipProvider>
            <AuthenticatedLayout
                breadcrumbs={[
                    {label: t('CRM'), url: route('lead.index')},
                    {label: t('System Setup')},
                    {label: t('Labels')}
                ]}
                pageTitle={t('System Setup')}
            >
                <Head title={t('Labels')} />

                <div className="flex flex-col md:flex-row gap-8">
                    <div className="md:w-64 flex-shrink-0">
                        <SystemSetupSidebar activeItem="labels" />
                    </div>

                    <div className="flex-1">
                        <Card className="shadow-sm">
                            <CardContent className="p-6">
                                <div className="flex justify-between items-center mb-6">
                                    <h3 className="text-lg font-medium">{t('Labels')}</h3>
                                    {auth.user?.permissions?.includes('create-labels') && (
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button size="sm" onClick={() => openModal('add')}>
                                                    <Plus className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>{t('Create')}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    )}
                                </div>

                                {/* Pipeline Tabs */}
                                {pipelines.length > 0 && (
                                    <div className="flex flex-wrap gap-1 border-b border-gray-200 dark:border-white/10 mb-6">
                                        {pipelines.map((pipeline: any) => {
                                            const count = labels.filter((l: Label) => l.pipeline_id === pipeline.id).length;
                                            return (
                                                <button
                                                    key={pipeline.id}
                                                    onClick={() => setActivePipeline(pipeline.id)}
                                                    className={`px-4 py-2 font-medium text-sm border-b-2 transition-colors flex items-center gap-2 ${
                                                        activePipeline === pipeline.id
                                                            ? 'border-primary text-primary'
                                                            : 'border-transparent text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-300 hover:bg-gray-50 dark:hover:bg-white/5'
                                                    }`}
                                                >
                                                    {pipeline.name}
                                                    <span className={`text-xs px-1.5 py-0.5 rounded-full ${
                                                        activePipeline === pipeline.id ? 'bg-primary text-white' : 'bg-gray-100 dark:bg-white/5 text-gray-600 dark:text-slate-300'
                                                    }`}>{count}</span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}
                                <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[75vh] rounded-none w-full">
                                    {filteredLabels.length > 0 ? (
                                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                                            {filteredLabels.map((label: Label) => (
                                                <div
                                                    key={label.id}
                                                    className="flex items-center justify-between p-3 border rounded-lg bg-white dark:bg-card hover:shadow-md transition-all"
                                                    style={{ borderLeftColor: label.color || '#FF6B6B', borderLeftWidth: 4 }}
                                                >
                                                    <div className="flex items-center gap-3">
                                                        <div
                                                            className="w-6 h-6 rounded-full flex-shrink-0"
                                                            style={{ backgroundColor: label.color || '#FF6B6B' }}
                                                        />
                                                        <span className="text-sm font-medium text-gray-800 dark:text-slate-100">{label.name}</span>
                                                    </div>
                                                    <div className="flex gap-1">
                                                        {auth.user?.permissions?.includes('edit-labels') && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', label)} className="h-7 w-7 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                        <Edit className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('delete-labels') && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(label.id)} className="h-7 w-7 p-0 text-red-600 dark:text-red-300 hover:text-red-700 dark:hover:text-red-300">
                                                                        <Trash2 className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    ) : (
                                        <NoRecordsFound
                                            icon={Tag}
                                            title={t('No Labels found')}
                                            description={t('Get started by creating your first Label.')}
                                            createPermission="create-labels"
                                            onCreateClick={() => openModal('add')}
                                            createButtonText={t('Create Label')}
                                            className="h-auto"
                                        />
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>

                <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                    {modalState.mode === 'add' && (
                        <Create onSuccess={closeModal} pipelines={pipelines} defaultPipelineId={activePipeline} />
                    )}
                    {modalState.mode === 'edit' && modalState.data && (
                        <EditLabel
                            label={modalState.data}
                            onSuccess={closeModal} pipelines={pipelines}
                        />
                    )}
                </Dialog>

                <ConfirmationDialog
                    open={deleteState.isOpen}
                    onOpenChange={closeDeleteDialog}
                    title={t('Delete Label')}
                    message={deleteState.message}
                    confirmText={t('Delete')}
                    onConfirm={confirmDelete}
                    variant="destructive"
                />
            </AuthenticatedLayout>
        </TooltipProvider>
    );
}