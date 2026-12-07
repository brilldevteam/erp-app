import { DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { Label } from '@/components/ui/label';
import { Button } from '@/components/ui/button';
import { Check, X } from 'lucide-react';
import { formatDate, formatTime } from '@/utils/helpers';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ViewProps } from './types';
import { SCHEDULE_STATUS_CONFIG } from '../../components/scheduleStatus';

export default function View({ callback, users, onClose, auth }: ViewProps) {
    const { t } = useTranslation();
    const [isProcessing, setIsProcessing] = useState(false);
    const [selectedUserId, setSelectedUserId] = useState<string>(callback.schedule?.user_id?.toString() || '');
    const [userSelectionError, setUserSelectionError] = useState<string>('');

    const cfg = SCHEDULE_STATUS_CONFIG[callback.status] ?? { label: callback.status, cls: 'bg-muted text-muted-foreground' };

    return (
        <DialogContent className="w-full max-w-lg sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{t('Callback Details')}</DialogTitle>
            </DialogHeader>

            {/* Info grid */}
            <div className="px-4 sm:px-5 py-4 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 sm:gap-y-4 border-b">
                {[
                    { label: t('Unique Code'), value: callback.unique_code },
                    { label: t('Name'), value: callback.schedule?.name },
                    { label: t('Email'), value: callback.schedule?.email },
                    { label: t('Phone'), value: callback.schedule?.phone || '-' },
                    { label: t('Date'), value: formatDate(callback.date) },
                    { label: t('Time'), value: `${formatTime(callback.start_time)} - ${formatTime(callback.end_time)}` },
                    { label: t('Appointment'), value: callback.appointment?.appointment_name || '-' },
                    { label: t('Assigned User'), value: callback.user?.name || '-' },
                ].map(({ label, value }) => (
                    <div key={label}>
                        <p className="text-[10px] text-muted-foreground uppercase tracking-wide">{label}</p>
                        <p className="text-sm font-medium mt-0.5">{value}</p>
                    </div>
                ))}

                <div>
                    <p className="text-[10px] text-muted-foreground uppercase tracking-wide">{t('Status')}</p>
                    <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${cfg.cls}`}>
                        {t(cfg.label)}
                    </span>
                </div>
                <div>
                    <p className="text-[10px] text-muted-foreground uppercase tracking-wide">{t('Type')}</p>
                    <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${callback.appointment?.appointment_type === '0' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'}`}>
                        {callback.appointment?.appointment_type === '0' ? t('Paid') : t('Free')}
                    </span>
                </div>
            </div>

            {/* Reason */}
            {callback.reason && (
                <div className="px-4 sm:px-5 py-4 border-b">
                    <p className="text-xs font-medium text-muted-foreground uppercase tracking-wide mb-2">{t('Reason')}</p>
                    <p className="text-sm text-foreground whitespace-pre-wrap">{callback.reason}</p>
                </div>
            )}

            {/* Cancel Description */}
            {callback.status === 'cancel' && callback.cancel_description && (
                <div className="px-4 sm:px-5 py-4 border-b">
                    <div className="px-3 py-2.5 rounded-md bg-red-50 dark:bg-red-900/20 border border-red-100 dark:border-red-900/40">
                        <p className="text-xs font-medium text-red-700 dark:text-red-400 mb-0.5">{t('Cancel Reason')}</p>
                        <p className="text-xs text-red-600 dark:text-red-300">{callback.cancel_description}</p>
                    </div>
                </div>
            )}

            {callback.status === 'pending' && auth?.user?.permissions?.includes('appointment-callbacks-actions') && (
                <>
                    <div className="px-4 sm:px-5 py-4">
                        <Label htmlFor="assign-user-select" className="text-xs font-medium text-muted-foreground mb-1">{t('Assign User')}</Label>
                        <Select
                            value={selectedUserId}
                            onValueChange={(value) => {
                                setSelectedUserId(value);
                                setUserSelectionError('');
                            }}
                        >
                            <SelectTrigger id="assign-user-select" required>
                                <SelectValue placeholder={t('Select User')} />
                            </SelectTrigger>
                            <SelectContent>
                                {users?.map((user) => (
                                    <SelectItem key={user.id} value={user.id.toString()}>
                                        {user.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {userSelectionError && (
                            <p className="text-red-500 text-sm mt-1">{userSelectionError}</p>
                        )}
                    </div>

                    <DialogFooter className="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-4">
                        <Button
                            onClick={() => {
                                if (!selectedUserId) {
                                    setUserSelectionError(t('Please select a user before approving'));
                                    return;
                                }
                                setIsProcessing(true);
                                router.post(route('appointment.callbacks.approve', callback.id), {
                                    user_id: selectedUserId
                                }, {
                                    onFinish: () => {
                                        setIsProcessing(false);
                                        onClose();
                                    }
                                });
                            }}
                            disabled={isProcessing}
                            className="bg-green-600 hover:bg-green-700"
                        >
                            <Check className="w-4 h-4" />
                            {t('Approve')}
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                setIsProcessing(true);
                                router.post(route('appointment.callbacks.reject', callback.id), {}, {
                                    onFinish: () => {
                                        setIsProcessing(false);
                                        onClose();
                                    }
                                });
                            }}
                            disabled={isProcessing}
                        >
                            <X className="w-4 h-4" />
                            {t('Reject')}
                        </Button>
                    </DialogFooter>
                </>
            )}

            {callback.status === 'approved' && auth?.user?.permissions?.includes('appointment-callbacks-actions') && (
                <DialogFooter className="flex justify-end gap-2 pt-4">
                    <Button
                        onClick={() => {
                            setIsProcessing(true);
                            router.post(route('appointment.callbacks.complete', callback.id), {}, {
                                onFinish: () => {
                                    setIsProcessing(false);
                                    onClose();
                                }
                            });
                        }}
                        disabled={isProcessing}
                        className="bg-blue-600 hover:bg-blue-700"
                    >
                        <Check className="w-4 h-4" />
                        {t('Complete')}
                    </Button>
                </DialogFooter>
            )}
        </DialogContent >
    );
}
