import { useState, useEffect } from 'react';
import { usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { DataTable } from '@/components/ui/data-table';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Users as UsersIcon, Trash2 } from 'lucide-react';
import NoRecordsFound from '@/components/no-records-found';
import { getImagePath } from '@/utils/helpers';
import { Deal } from '../../types';
import UserForm from './UserForm';

interface UsersProps {
    deal: Deal;
    onRegisterAddHandler?: (handler: () => void) => void;
}

export default function Index({ deal }: UsersProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    const [availableUsers, setAvailableUsers] = useState<{ value: string; label: string }[]>([]);
    const [deleteState, setDeleteState] = useState<{ isOpen: boolean; userId: number | null; message: string }>(
        { isOpen: false, userId: null, message: '' }
    );
    const [refreshKey, setRefreshKey] = useState(0);

    useEffect(() => {
        loadAvailableUsers();
    }, [refreshKey]);

    const loadAvailableUsers = async () => {
        try {
            const res = await fetch(route('lead.deals.available-users', deal.id));
            const users = await res.json();
            setAvailableUsers(users.map((u: any) => ({ value: u.id.toString(), label: u.name })));
        } catch (error) {
            console.error('Error loading users:', error);
        }
    };

    const openDeleteDialog = (userId: number) => {
        setDeleteState({ isOpen: true, userId, message: t('Are you sure you want to delete this user?') });
    };

    const closeDeleteDialog = () => {
        setDeleteState({ isOpen: false, userId: null, message: '' });
    };

    const confirmDelete = () => {
        if (deleteState.userId) {
            router.delete(route('lead.deals.remove-user', { deal: deal.id, user: deleteState.userId }), {
                onSuccess: () => {
                    closeDeleteDialog();
                    setRefreshKey(prev => prev + 1);
                }
            });
        }
    };

    const columns = [
        {
            key: 'user.avatar',
            header: t('Avatar'),
            render: (_: any, userDeal: any) => (
                <div className="h-10 w-10 sm:h-12 sm:w-12 rounded-md border-2 border-background overflow-hidden flex-shrink-0">
                    {userDeal.user?.avatar ? (
                        <img src={getImagePath(userDeal.user.avatar)} alt={userDeal.user.name} className="h-full w-full object-cover" />
                    ) : (
                        <div className="h-full w-full bg-primary/10 flex items-center justify-center text-xs sm:text-sm font-medium">
                            {userDeal.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'user.name',
            header: t('User Name'),
            render: (_: any, userDeal: any) => (
                <div className="flex flex-col min-w-0">
                    <span className="font-medium text-gray-900 text-sm truncate">{userDeal.user?.name || '-'}</span>
                    <span className="text-xs text-gray-500 truncate">{userDeal.user?.email || '-'}</span>
                </div>
            ),
        },
        ...(auth?.user?.permissions?.some((p: string) => ['delete-deal-users'].includes(p)) ? [{
            key: 'actions',
            header: t('Action'),
            render: (_: any, userDeal: any) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        {auth?.user?.permissions?.includes('delete-deal-users') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(userDeal.user?.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                            </Tooltip>
                        )}
                    </TooltipProvider>
                </div>
            ),
        }] : []),
    ];

    const handleFormSuccess = () => {
        setRefreshKey(prev => prev + 1);
    };

    const userDealsData = deal.user_deals || [];

    return (
        <>
            <div className="flex flex-col 2xl:flex-row gap-4 2xl:gap-6 h-full">
                {/* Users List */}
                <div className="flex-1 flex flex-col min-w-0">
                    <div className="mb-6">
                        <h3 className="text-lg font-medium text-gray-900">{t('Users')}</h3>
                    </div>
                    <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                        <CardContent className="p-4 sm:p-6 flex-1 flex flex-col dark:bg-black">
                            <div className={`overflow-x-auto ${
                                userDealsData.length > 10 ? 'max-h-[500px] overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900' : ''
                            }`}>
                                <table className="w-full">
                                    <thead className="sticky top-0 bg-gray-50 dark:bg-gray-900 z-10">
                                        <tr className="border-b border-gray-200 dark:border-gray-800">
                                            <th className="px-3 sm:px-4 py-3 text-start font-semibold text-gray-900 dark:text-gray-100 text-sm">{t('Avatar')}</th>
                                            <th className="px-3 sm:px-4 py-3 text-start font-semibold text-gray-900 dark:text-gray-100 text-sm">{t('User Name')}</th>
                                            {auth?.user?.permissions?.includes('delete-deal-users') && (
                                                <th className="px-3 sm:px-4 py-3 text-center font-semibold text-gray-900 dark:text-gray-100 text-sm">{t('Action')}</th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {userDealsData.length > 0 ? (
                                            userDealsData.map((userDeal: any) => (
                                                <tr key={userDeal.id}>
                                                    <td className="px-3 sm:px-4 py-3">
                                                        <div className="h-10 w-10 sm:h-12 sm:w-12 rounded-md border-2 border-background overflow-hidden flex-shrink-0">
                                                            {userDeal.user?.avatar ? (
                                                                <img src={getImagePath(userDeal.user.avatar)} alt={userDeal.user.name} className="h-full w-full object-cover" />
                                                            ) : (
                                                                <div className="h-full w-full bg-primary/10 flex items-center justify-center text-xs sm:text-sm font-medium">
                                                                    {userDeal.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                                                </div>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="px-3 sm:px-4 py-3 text-gray-900 dark:text-gray-200 text-sm">
                                                        <div className="flex flex-col min-w-0">
                                                            <span className="font-medium truncate">{userDeal.user?.name || '-'}</span>
                                                            <span className="text-xs text-gray-500 truncate">{userDeal.user?.email || '-'}</span>
                                                        </div>
                                                    </td>
                                                    {auth?.user?.permissions?.includes('delete-deal-users') && (
                                                        <td className="px-3 sm:px-4 py-3 text-center">
                                                            <TooltipProvider>
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(userDeal.user?.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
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
                                                <td colSpan={auth?.user?.permissions?.includes('delete-deal-users') ? 3 : 2} className="px-4 py-12">
                                                    <NoRecordsFound
                                                        icon={UsersIcon}
                                                        title={t('No Users added')}
                                                        description={t('Get started by adding users to this deal.')}
                                                        createPermission="create-deal-users"
                                                        onCreateClick={() => {}}
                                                        createButtonText={t('Add Users')}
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
                {auth?.user?.permissions?.includes('create-deal-users') && (
                    <div className="w-full 2xl:w-96 flex flex-col 2xl:pt-12">
                        <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                            <CardContent className="p-4 sm:p-6 overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900 flex flex-col dark:bg-black">
                                <h3 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6">
                                    {t('Add Users')}
                                </h3>
                                <UserForm
                                    key={refreshKey}
                                    dealId={deal.id}
                                    availableUsers={availableUsers}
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
                title={t('Delete User')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </>
    );
}
