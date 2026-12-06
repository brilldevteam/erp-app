import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Card, CardContent, CardFooter } from '@/components/ui/card';
import { Phone, Edit, Trash2, Plus, Clock, PhoneIncoming, PhoneOutgoing } from 'lucide-react';
import NoRecordsFound from '@/components/no-records-found';
import { formatTime, getImagePath } from '@/utils/helpers';
import { Lead } from '../../types';
import { LeadCall } from './types';
import Create from './Create';
import EditCall from './Edit';

interface CallsProps {
    lead: Lead;
}

export default function Index({ lead }: CallsProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    const [createOpen, setCreateOpen] = useState(false);
    const [createKey, setCreateKey] = useState(0);
    const [editingCall, setEditingCall] = useState<LeadCall | null>(null);
    const [editKey, setEditKey] = useState(0);
    const [deleteState, setDeleteState] = useState<{ isOpen: boolean; callId: number | null; message: string }>(
        {
            isOpen: false, callId: null, message: '',
        }
    );

    const openDeleteDialog = (callId: number) => {
        setDeleteState({ isOpen: true, callId, message: t('Are you sure you want to delete this call?') });
    };

    const confirmDelete = () => {
        if (deleteState.callId) {
            router.delete(route('lead.calls.destroy', deleteState.callId));
            setDeleteState({ isOpen: false, callId: null, message: '' });
        }
    };

    const canAdd = auth?.user?.permissions?.includes('edit-leads');

    const columns = [];

    const renderCallCard = (call: LeadCall) => {
        const userLead = lead.user_leads?.find((ul: any) => ul.user?.id === call.user_id);
        const bgColor = call.call_type === 'Inbound' ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' : 'bg-blue-100 text-blue-800';
        const iconColor = call.call_type === 'Inbound' ? 'text-green-600' : 'text-blue-600 dark:text-blue-300';
        const CallIcon = call.call_type === 'Inbound' ? PhoneIncoming : PhoneOutgoing;
        
        return (
            <Card key={call.id} className="border border-gray-200 dark:border-gray-800 dark:bg-black hover:shadow-md transition-shadow flex flex-col min-h-[200px] min-w-0">
                <CardContent className="p-3 sm:p-4 flex-1 overflow-hidden dark:bg-black">
                    <div className="flex items-start justify-between mb-3 gap-2">
                        <div className="flex items-start gap-2 sm:gap-3 flex-1 min-w-0">
                            <div className={`p-2 rounded-lg flex-shrink-0 ${call.call_type === 'Inbound' ? 'bg-green-50 dark:bg-green-950' : 'bg-blue-50 dark:bg-blue-950'}`}>
                                <CallIcon className={`h-4 w-4 sm:h-5 sm:w-5 ${iconColor}`} />
                            </div>
                            <div className="flex-1 min-w-0">
                                <div className="flex items-center gap-2 mb-1 flex-wrap">
                                    <h4 className="font-semibold text-gray-900 dark:text-gray-100 text-xs sm:text-sm break-words">{call.subject}</h4>
                                    <span className={`inline-block px-2 py-0.5 rounded-full text-xs font-medium flex-shrink-0 ${bgColor} dark:${call.call_type === 'Inbound' ? 'bg-green-950 dark:text-green-300' : 'bg-blue-950 dark:text-blue-300'}`}>
                                        {t(call.call_type)}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div className="flex gap-1 flex-shrink-0">
                            <TooltipProvider>
                                {auth?.user?.permissions?.includes('edit-lead-calls') && (
                                    <Tooltip delayDuration={0}>
                                        <TooltipTrigger asChild>
                                            <Button variant="ghost" size="sm" onClick={() => { setEditingCall(call); setEditKey(k => k + 1); }} className="h-7 w-7 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                <Edit className="h-3.5 w-3.5" />
                                            </Button>
                                        </TooltipTrigger>
                                        <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                    </Tooltip>
                                )}
                                {auth?.user?.permissions?.includes('delete-lead-calls') && (
                                    <Tooltip delayDuration={0}>
                                        <TooltipTrigger asChild>
                                            <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(call.id)} className="h-7 w-7 p-0 text-destructive hover:text-destructive">
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </Button>
                                        </TooltipTrigger>
                                        <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                    </Tooltip>
                                )}
                            </TooltipProvider>
                        </div>
                    </div>
                    
                    <p className="text-xs text-gray-600 dark:text-gray-400 line-clamp-2 break-words">{call.description || '-'}</p>
                </CardContent>
                
                <CardFooter className="p-3 sm:p-4 border-t border-gray-100 dark:border-gray-800 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 bg-white dark:bg-black">
                    <div className="flex items-center gap-2 flex-1 min-w-0">
                        <div className="h-8 w-8 rounded-full border-2 border-background overflow-hidden flex-shrink-0">
                            {userLead?.user?.avatar ? (
                                <img src={getImagePath(userLead.user.avatar)} alt={userLead?.user?.name} className="h-full w-full object-cover" />
                            ) : (
                                <div className="h-full w-full bg-primary/10 flex items-center justify-center text-xs font-medium">
                                    {userLead?.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                </div>
                            )}
                        </div>
                        <div className="flex flex-col min-w-0">
                            <span className="font-medium text-gray-700 dark:text-gray-300 text-xs truncate">{userLead?.user?.name || '-'}</span>
                            <span className="text-xs text-gray-400 dark:text-gray-500 truncate">{userLead?.user?.email || '-'}</span>
                        </div>
                    </div>
                    <div className="flex-shrink-0 ms-auto sm:ms-2 bg-purple-100 dark:bg-purple-950 text-purple-700 dark:text-purple-300 px-2 sm:px-3 py-1.5 rounded-lg flex items-center gap-1">
                        <Clock className="h-3 w-3 sm:h-4 sm:w-4" />
                        <span className="text-xs font-semibold">{call.duration ? formatTime(call.duration) : '-'}</span>
                    </div>
                </CardFooter>
            </Card>
        );
    };

    return (
        <>
            <div className="flex justify-between items-center mb-6">
                <h3 className="text-lg font-medium dark:text-gray-100">{t('Calls')}</h3>
               {auth?.user?.permissions?.includes('create-lead-calls') && (
                    <TooltipProvider>
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button size="sm" onClick={() => { setCreateKey(k => k + 1); setCreateOpen(true); }}>
                                    <Plus className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent><p>{t('Create')}</p></TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                )}
            </div>

            <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900 max-h-[75vh] rounded-none w-full">
                {lead.calls && lead.calls.length > 0 ? (
                    <div className="grid grid-cols-1 xl:grid-cols-2 gap-4 sm:gap-6">
                        {/* Outbound Section - Left */}
                        <div>
                            {lead.calls.some((call: LeadCall) => call.call_type === 'Outbound') ? (
                                <>
                                    <div className="flex items-center gap-2 mb-4">
                                        <h4 className="text-base font-semibold text-gray-900 dark:text-gray-100">{t('Outbound')} ({lead.calls.filter((c: LeadCall) => c.call_type === 'Outbound').length})</h4>
                                    </div>
                                    <div className="space-y-3 sm:space-y-4">
                                        {lead.calls.filter((call: LeadCall) => call.call_type === 'Outbound').map((call: LeadCall) => renderCallCard(call))}
                                    </div>
                                </>
                            ) : null}
                        </div>

                        {/* Inbound Section - Right */}
                        <div>
                            {lead.calls.some((call: LeadCall) => call.call_type === 'Inbound') ? (
                                <>
                                    <div className="flex items-center gap-2 mb-4">
                                        <h4 className="text-base font-semibold text-gray-900 dark:text-gray-100">{t('Inbound')} ({lead.calls.filter((c: LeadCall) => c.call_type === 'Inbound').length})</h4>
                                    </div>
                                    <div className="space-y-3 sm:space-y-4">
                                        {lead.calls.filter((call: LeadCall) => call.call_type === 'Inbound').map((call: LeadCall) => renderCallCard(call))}
                                    </div>
                                </>
                            ) : null}
                        </div>
                    </div>
                ) : (
                    <NoRecordsFound
                        icon={Phone}
                        title={t('No Calls found')}
                        description={t('Get started by adding your first call.')}
                        createPermission="create-lead-calls"
                        onCreateClick={() => { setCreateKey(k => k + 1); setCreateOpen(true); }}
                        createButtonText={t('Create Call')}
                        className="h-auto"
                    />
                )}
            </div>

            <Dialog open={createOpen} onOpenChange={(open) => { if (!open) setCreateKey(k => k + 1); setCreateOpen(open); }}>
                <Create key={createKey} leadId={lead.id} userLeads={lead.user_leads || []} onSuccess={() => setCreateOpen(false)} />
            </Dialog>

            <Dialog open={!!editingCall} onOpenChange={(open) => { if (!open) setEditingCall(null); }}>
                {editingCall && (
                    <EditCall key={editKey} call={editingCall} userLeads={lead.user_leads || []} onSuccess={() => setEditingCall(null)} />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={(open) => { if (!open) setDeleteState({ isOpen: false, callId: null, message: '' }); }}
                title={t('Delete Call')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </>
    );
}
