import { useState, useEffect } from 'react';
import { usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Users, Trash2 } from 'lucide-react';
import NoRecordsFound from '@/components/no-records-found';
import { getImagePath } from '@/utils/helpers';
import { Deal } from '../../types';
import ClientForm from './ClientForm';

interface ClientsProps {
    deal: Deal;
}

export default function Index({ deal }: ClientsProps) {
    const { t } = useTranslation();
    const { auth, clientItems } = usePage<any>().props;
    const [availableClients, setAvailableClients] = useState<{ value: string; label: string }[]>([]);
    const [deleteState, setDeleteState] = useState<{ isOpen: boolean; clientId: number | null; message: string }>(
        { isOpen: false, clientId: null, message: '' }
    );
    const [refreshKey, setRefreshKey] = useState(0);

    const clientItemsList: { id: number; name: string; email?: string; avatar?: string }[] = clientItems || [];

    useEffect(() => {
        loadAvailableClients();
    }, [refreshKey]);

    const loadAvailableClients = async () => {
        try {
            const res = await fetch(route('lead.deals.available-clients', deal.id));
            const clients = await res.json();
            setAvailableClients(clients.map((c: any) => ({ value: c.id.toString(), label: c.name })));
        } catch (error) {
            console.error('Error loading clients:', error);
        }
    };

    const openDeleteDialog = (clientId: number) => {
        setDeleteState({ isOpen: true, clientId, message: t('Are you sure you want to remove this client?') });
    };

    const closeDeleteDialog = () => {
        setDeleteState({ isOpen: false, clientId: null, message: '' });
    };

    const confirmDelete = () => {
        if (deleteState.clientId) {
            router.delete(route('lead.deals.remove-client', { deal: deal.id, client: deleteState.clientId }), {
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
                {/* Clients List */}
                <div className="flex-1 flex flex-col min-w-0">
                    <div className="mb-6">
                        <h3 className="text-lg font-medium text-gray-900 dark:text-gray-100">{t('Clients')}</h3>
                    </div>
                    <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                        <CardContent className="p-4 sm:p-6 flex-1 flex flex-col dark:bg-black">
                            <div className={`overflow-x-auto ${
                                clientItemsList.length > 10 ? 'max-h-[500px] overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900' : ''
                            }`}>
                                <table className="w-full">
                                    <thead className="sticky top-0 bg-gray-50 dark:bg-gray-900 z-10">
                                        <tr className="border-b border-gray-200 dark:border-gray-800">
                                            <th className="px-3 sm:px-4 py-3 text-start font-semibold text-gray-900 dark:text-gray-100 text-sm">{t('Avatar')}</th>
                                            <th className="px-3 sm:px-4 py-3 text-start font-semibold text-gray-900 dark:text-gray-100 text-sm">{t('Client Name')}</th>
                                            {auth?.user?.permissions?.includes('delete-deal-clients') && (
                                                <th className="px-3 sm:px-4 py-3 text-center font-semibold text-gray-900 dark:text-gray-100 text-sm">{t('Action')}</th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {clientItemsList.length > 0 ? (
                                            clientItemsList.map((client: any) => (
                                                <tr key={client.id}>
                                                    <td className="px-3 sm:px-4 py-3">
                                                        <div className="h-10 w-10 sm:h-12 sm:w-12 rounded-md border-2 border-background overflow-hidden flex-shrink-0">
                                                            {client.avatar ? (
                                                                <img src={getImagePath(client.avatar)} alt={client.name} className="h-full w-full object-cover" />
                                                            ) : (
                                                                <div className="h-full w-full bg-primary/10 flex items-center justify-center text-xs font-medium">
                                                                    {client.name?.charAt(0)?.toUpperCase() || 'C'}
                                                                </div>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="px-3 sm:px-4 py-3 text-gray-900 dark:text-gray-200 text-sm">
                                                        <div className="flex flex-col min-w-0">
                                                            <span className="font-medium truncate">{client.name || '-'}</span>
                                                            <span className="text-xs text-gray-500 dark:text-gray-400 truncate">{client.email || '-'}</span>
                                                        </div>
                                                    </td>
                                                    {auth?.user?.permissions?.includes('delete-deal-clients') && (
                                                        <td className="px-3 sm:px-4 py-3 text-center">
                                                            <TooltipProvider>
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(client.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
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
                                                <td colSpan={auth?.user?.permissions?.includes('delete-deal-clients') ? 3 : 2} className="px-4 py-12">
                                                    <NoRecordsFound
                                                        icon={Users}
                                                        title={t('No Clients found')}
                                                        description={t('Get started by adding clients to this deal.')}
                                                        createPermission="create-deal-clients"
                                                        onCreateClick={() => {}}
                                                        createButtonText={t('Add Clients')}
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
                {auth?.user?.permissions?.includes('create-deal-clients') && (
                    <div className="w-full 2xl:w-96 flex flex-col 2xl:pt-12">
                        <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                            <CardContent className="p-4 sm:p-6 overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900 flex flex-col dark:bg-black">
                                <h3 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6">
                                    {t('Add Clients')}
                                </h3>
                                <ClientForm
                                    key={refreshKey}
                                    dealId={deal.id}
                                    availableClients={availableClients}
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
                title={t('Remove Client')}
                message={deleteState.message}
                confirmText={t('Remove')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </>
    );
}
