import { useState, useEffect } from 'react';
import { usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Database, Trash2 } from 'lucide-react';
import NoRecordsFound from '@/components/no-records-found';
import { Lead } from '../../types';
import SourceForm from './SourceForm';

interface SourcesProps {
    lead: Lead;
}

export default function Index({ lead }: SourcesProps) {
    const { t } = useTranslation();
    const { auth, sourceItems } = usePage<any>().props;
    const [availableSources, setAvailableSources] = useState<{ value: string; label: string }[]>([]);
    const [deleteState, setDeleteState] = useState<{ isOpen: boolean; sourceId: string | null; message: string }>({
        isOpen: false, sourceId: null, message: '',
    });
    const [refreshKey, setRefreshKey] = useState(0);

    const sourceItemsList: { id: number; name: string }[] = sourceItems || [];

    useEffect(() => {
        loadAvailableSources();
    }, [refreshKey]);

    const loadAvailableSources = async () => {
        try {
            const res = await fetch(route('lead.leads.available-sources', lead.id));
            const sources = await res.json();
            setAvailableSources(sources.map((s: any) => ({ value: s.id.toString(), label: s.name })));
        } catch (error) {
            console.error('Error loading sources:', error);
        }
    };

    const openDeleteDialog = (sourceId: string) => {
        setDeleteState({ isOpen: true, sourceId, message: t('Are you sure you want to delete this source?') });
    };

    const closeDeleteDialog = () => {
        setDeleteState({ isOpen: false, sourceId: null, message: '' });
    };

    const confirmDelete = () => {
        if (deleteState.sourceId) {
            router.delete(route('lead.leads.remove-source', { lead: lead.id, source: deleteState.sourceId }), {
                onSuccess: () => {
                    closeDeleteDialog();
                    setRefreshKey(prev => prev + 1);
                }
            });
        }
    };

    const handleFormSuccess = () => {
        setRefreshKey(prev => prev + 1);
    };

    return (
        <>
            <div className="flex flex-col 2xl:flex-row gap-4 2xl:gap-6 h-full">
                {/* Sources List */}
                <div className="flex-1 flex flex-col min-w-0">
                    <div className="mb-6">
                        <h3 className="text-lg font-medium text-gray-900">{t('Sources')}</h3>
                    </div>
                    <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                        <CardContent className="p-4 sm:p-6 flex-1 flex flex-col dark:bg-black">
                            <div className={`overflow-x-auto w-full ${
                                sourceItemsList.length > 10 ? 'max-h-[500px] overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900' : ''
                            }`}>
                                <table className="w-full">
                                    <thead className="sticky top-0 bg-gray-50 dark:bg-gray-900 z-10">
                                        <tr className="border-b border-gray-200 dark:border-gray-800">
                                            <th className="px-3 sm:px-4 py-3 text-start font-semibold text-gray-900 dark:text-gray-100 text-sm">{t('Source Name')}</th>
                                            {auth?.user?.permissions?.includes('delete-lead-sources') && (
                                                <th className="px-3 sm:px-4 py-3 text-center font-semibold text-gray-900 dark:text-gray-100 text-sm">{t('Action')}</th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {sourceItemsList.length > 0 ? (
                                            sourceItemsList.map((source: any) => (
                                                <tr key={source.id}>
                                                    <td className="px-3 sm:px-4 py-3 text-gray-900 dark:text-gray-200 text-sm font-medium">{source.name || '-'}</td>
                                                    {auth?.user?.permissions?.includes('delete-lead-sources') && (
                                                        <td className="px-3 sm:px-4 py-3 text-center">
                                                            <TooltipProvider>
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(source.id.toString())} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                                                            <Trash2 className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                                </Tooltip>
                                                            </TooltipProvider>
                                                        </td>
                                                    )}
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td colSpan={auth?.user?.permissions?.includes('delete-lead-sources') ? 2 : 1} className="px-4 py-12">
                                                    <NoRecordsFound
                                                        icon={Database}
                                                        title={t('No Sources added')}
                                                        description={t('Get started by adding sources to this lead.')}
                                                        createPermission="create-lead-sources"
                                                        onCreateClick={() => {}}
                                                        createButtonText={t('Add Sources')}
                                                        className="h-auto"
                                                    />
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Side Form - Always Visible */}
                {auth?.user?.permissions?.includes('create-lead-sources') && (
                    <div className="w-full 2xl:w-96 flex flex-col 2xl:pt-12">
                        <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                            <CardContent className="p-4 sm:p-6 overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900 flex flex-col dark:bg-black">
                                <h3 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6">
                                    {t('Add Sources')}
                                </h3>
                                <SourceForm
                                    key={refreshKey}
                                    leadId={lead.id}
                                    availableSources={availableSources}
                                    onSuccess={handleFormSuccess}
                                />
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Source')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </>
    );
}
