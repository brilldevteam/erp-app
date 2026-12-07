import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Textarea } from "@/components/ui/textarea";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { CurrencyInput } from '@/components/ui/currency-input';
import InputError from '@/components/ui/input-error';
import { Plus, RefreshCw, Eye, Edit, Trash2 } from 'lucide-react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { SearchInput } from '@/components/ui/search-input';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { formatCurrency, formatDate, formatDateTime, getImagePath } from '@/utils/helpers';

const getProgressPercent = (start: string, end: string) => {
    if (!start || !end) return 0;
    const s = new Date(start).getTime();
    const e = new Date(end).getTime();
    const now = Date.now();
    if (now <= s) return 0;
    if (now >= e) return 100;
    return Math.round(((now - s) / (e - s)) * 100);
};

const getProgressColor = (status: any) => {
    const s = status?.toString().toLowerCase();
    if (s === 'active') return 'bg-green-500';
    if (s === 'approved') return 'bg-blue-500';
    if (s === 'pending') return 'bg-yellow-400';
    if (s === 'expired' || s === 'cancelled') return 'bg-red-500';
    return 'bg-gray-400';
};

const getRenewalStatusColor = (status: any) => {
    const statusValue = status?.toString().toLowerCase();
    switch (statusValue) {
        case 'draft':
            return 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200';
        case 'pending':
            return 'bg-yellow-100 dark:bg-yellow-900/40 text-yellow-800 dark:text-yellow-300';
        case 'approved':
            return 'bg-blue-100 dark:bg-blue-900/40 text-blue-800 dark:text-blue-300';
        case 'active':
            return 'bg-green-100 dark:bg-green-900/40 text-green-800 dark:text-green-300';
        case 'expired':
            return 'bg-orange-100 dark:bg-orange-900/40 text-orange-800 dark:text-orange-300';
        case 'cancelled':
            return 'bg-red-100 dark:bg-red-900/40 text-red-800 dark:text-red-300';
        default:
            return 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200';
    }
};

const getRenewalStatusText = (status: any, t: (key: string) => string) => {
    const statusValue = status?.toString().toLowerCase();
    switch (statusValue) {
        case 'draft':
            return t('Draft');
        case 'pending':
            return t('Pending');
        case 'approved':
            return t('Approved');
        case 'active':
            return t('Active');
        case 'expired':
            return t('Expired');
        case 'cancelled':
            return t('Cancelled');
        default:
            return t('Draft');
    }
};

interface RenewalsTabProps {
    contract: any;
    setDeleteConfig?: (config: any) => void;
}

export default function RenewalsTab({ contract, setDeleteConfig }: RenewalsTabProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;

    const [renewalDialogOpen, setRenewalDialogOpen] = useState(false);
    const [renewalData, setRenewalData] = useState({
        start_date: '',
        end_date: '',
        value: '',
        status: 'pending',
        notes: ''
    });
    const [renewalErrors, setRenewalErrors] = useState<any>({});
    const [renewalSearch, setRenewalSearch] = useState('');
    const [renewalSearchInput, setRenewalSearchInput] = useState('');
    const [editRenewalId, setEditRenewalId] = useState<number | null>(null);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [showRenewalId, setShowRenewalId] = useState<number | null>(null);
    const [showRenewalDialogOpen, setShowRenewalDialogOpen] = useState(false);

    const getBaselineDate = (): string => {
        const otherRenewals = contract.renewals
            ? contract.renewals.filter((r: any) => !editRenewalId || r.id < editRenewalId)
            : [];
        if (otherRenewals.length > 0) {
            const latest = otherRenewals.reduce((prev: any, curr: any) =>
                new Date(curr.end_date) > new Date(prev.end_date) ? curr : prev
            );
            return latest.end_date;
        }
        return contract.end_date;
    };

    const handleRenewalSubmit = () => {
        setRenewalErrors({});

        const baseline = getBaselineDate();
        if (baseline && renewalData.start_date && new Date(renewalData.start_date) < new Date(baseline)) {
            setRenewalErrors({
                start_date: `${t('Start date must be on or after')} ${formatDate(baseline)}`
            });
            return;
        }

        setIsSubmitting(true);
        const url = editRenewalId
            ? route('contract-renewals.update', editRenewalId)
            : route('contract-renewals.store', contract.id);
        const method = editRenewalId ? 'put' : 'post';

        router[method](url, renewalData, {
            onSuccess: () => {
                setIsSubmitting(false);
                setRenewalDialogOpen(false);
                setRenewalData({ start_date: '', end_date: '', value: '', status: 'pending', notes: '' });
                setEditRenewalId(null);
                setRenewalErrors({});
                router.reload();
            },
            onError: (errors) => {
                setRenewalErrors(errors);
                setIsSubmitting(false);
            }
        });
    };

    const getSelectedRenewal = () => {
        return contract.renewals?.find((renewal: any) => renewal.id === showRenewalId);
    };

    return (
        <>
            <Card>
                <CardHeader className="flex flex-row items-center justify-between">
                    <CardTitle className="text-base">{t('Contract Renewals')}</CardTitle>
                    <div className="flex items-center gap-3">
                        {(auth.user?.permissions?.includes('create-contract-renewals')) && (
                            <TooltipProvider>
                                <Tooltip >
                                    <TooltipTrigger asChild>
                                        <Button size="sm" onClick={() => {
                                            setEditRenewalId(null);
                                            setRenewalData({ start_date: '', end_date: '', value: '', status: 'pending', notes: '' });
                                            setRenewalErrors({});
                                            setRenewalDialogOpen(true);
                                        }} className="h-9 w-9 p-0">
                                            <Plus className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Add Renewal')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        )}
                    </div>
                </CardHeader>
                <CardContent className="p-0">
                    {(() => {
                        const filteredRenewals = contract.renewals ? contract.renewals : [];

                        return filteredRenewals.length > 0 ? (
                            <Table>
                                <TableHeader className="bg-gray-100 dark:bg-gray-800">
                                    <TableRow className="hover:bg-gray-100 dark:hover:bg-gray-800">
                                        <TableHead>{t('Start Date')}</TableHead>
                                        <TableHead>{t('End Date')}</TableHead>
                                        <TableHead>{t('Progress')}</TableHead>
                                        <TableHead>{t('Value')}</TableHead>
                                        <TableHead>{t('Status')}</TableHead>
                                        <TableHead>{t('Created By')}</TableHead>
                                        <TableHead className="w-24">{t('Actions')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {filteredRenewals.map((renewal: any) => (
                                        <TableRow key={renewal.id}>
                                            <TableCell>{formatDate(renewal.start_date)}</TableCell>
                                            <TableCell>{formatDate(renewal.end_date)}</TableCell>
                                            <TableCell>
                                                {(() => {
                                                    const progress = getProgressPercent(renewal.start_date, renewal.end_date);
                                                    const progressColor = getProgressColor(renewal.status);
                                                    return (
                                                        <div className="min-w-[120px]">
                                                            <div className="flex items-center gap-2">
                                                                <div className="flex-1 h-1.5 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden">
                                                                    <div className={`h-full rounded-full ${progressColor}`} style={{ width: `${progress}%` }} />
                                                                </div>
                                                                <span className="text-xs text-gray-500 dark:text-gray-400 flex-shrink-0">{progress}%</span>
                                                            </div>
                                                        </div>
                                                    );
                                                })()}
                                            </TableCell>
                                            <TableCell>{renewal.value ? formatCurrency(renewal.value) : '-'}</TableCell>
                                            <TableCell>
                                                <span className={`px-2 py-1 rounded-full text-sm ${getRenewalStatusColor(renewal.status)}`}>
                                                    {getRenewalStatusText(renewal.status, t)}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    <Avatar className="h-7 w-7">
                                                        <AvatarImage src={getImagePath(renewal.creator?.avatar)} alt={renewal.creator?.name} />
                                                        <AvatarFallback className="text-xs bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-300">
                                                            {renewal.creator?.name?.charAt(0)?.toUpperCase() || '?'}
                                                        </AvatarFallback>
                                                    </Avatar>
                                                    <span className="capitalize text-sm">{renewal.creator?.name || '-'}</span>
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex gap-1">
                                                    <TooltipProvider>
                                                        <Tooltip>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" onClick={() => {
                                                                    setShowRenewalId(renewal.id);
                                                                    setShowRenewalDialogOpen(true);
                                                                }} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                                                    <Eye className="h-4 w-4" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('View Details')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    </TooltipProvider>
                                                    {auth.user?.permissions?.includes('edit-contract-renewals') && (renewal.creator_id === auth.user?.id || renewal.created_by === auth.user?.id) && (
                                                        <TooltipProvider>
                                                            <Tooltip>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" onClick={() => {
                                                                        setEditRenewalId(renewal.id);
                                                                        setRenewalData({
                                                                            start_date: renewal.start_date,
                                                                            end_date: renewal.end_date,
                                                                            value: renewal.value,
                                                                            status: renewal.status,
                                                                            notes: renewal.notes || ''
                                                                        });
                                                                        setRenewalErrors({});
                                                                        setRenewalDialogOpen(true);
                                                                    }} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                        <Edit className="h-4 w-4" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent>
                                                                    <p>{t('Edit')}</p>
                                                                </TooltipContent>
                                                            </Tooltip>
                                                        </TooltipProvider>
                                                    )}
                                                    {auth.user?.permissions?.includes('delete-contract-renewals') && (renewal.creator_id === auth.user?.id || renewal.created_by === auth.user?.id) && (
                                                        <TooltipProvider>
                                                            <Tooltip>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" onClick={() => {
                                                                        if (setDeleteConfig) {
                                                                            setDeleteConfig({
                                                                                type: 'renewal',
                                                                                id: renewal.id,
                                                                                route: 'contract-renewals.destroy',
                                                                                message: t('Are you sure you want to delete this renewal?')
                                                                            });
                                                                        } else {
                                                                            if (confirm(t('Are you sure you want to delete this renewal?'))) {
                                                                                router.delete(route('contract-renewals.destroy', renewal.id));
                                                                            }
                                                                        }
                                                                    }} className="h-8 w-8 p-0 text-red-600 dark:text-red-300 hover:text-red-700 dark:hover:text-red-300">
                                                                        <Trash2 className="h-4 w-4" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent>
                                                                    <p>{t('Delete')}</p>
                                                                </TooltipContent>
                                                            </Tooltip>
                                                        </TooltipProvider>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        ) : (
                            <div className="text-center py-12">
                                <p className="text-gray-500 dark:text-gray-400 text-sm">{t('No renewals yet')}</p>
                                <p className="text-gray-400 dark:text-gray-500 text-xs mt-1">{t('Create your first renewal')}</p>
                            </div>
                        );
                    })()}
                </CardContent>
            </Card>

            <Dialog open={renewalDialogOpen} onOpenChange={setRenewalDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editRenewalId ? t('Edit Contract Renewal') : t('Add Contract Renewal')}</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <Label required>{t('Start Date')}</Label>
                                <DatePicker
                                    value={renewalData.start_date}
                                    onChange={(value) => setRenewalData({ ...renewalData, start_date: value })}
                                    placeholder={t('Select Start Date')}
                                    minDate={getBaselineDate() ? new Date(getBaselineDate()) : undefined}
                                    required
                                />
                                <InputError message={renewalErrors.start_date} />
                            </div>
                            <div>
                                <Label required>{t('End Date')}</Label>
                                <DatePicker
                                    value={renewalData.end_date}
                                    onChange={(value) => setRenewalData({ ...renewalData, end_date: value })}
                                    placeholder={t('Select End Date')}
                                    minDate={renewalData.start_date ? new Date(renewalData.start_date) : undefined}
                                    required
                                />
                                <InputError message={renewalErrors.end_date} />
                            </div>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <CurrencyInput
                                    label={t('Value')}
                                    value={renewalData.value}
                                    onChange={(value) => setRenewalData({ ...renewalData, value: value })}
                                    error={renewalErrors.value}
                                    required
                                />
                            </div>
                            <div>
                                <Label htmlFor="status" required>{t('Status')}</Label>
                                <Select value={renewalData.status} onValueChange={(value) => setRenewalData({ ...renewalData, status: value })}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="draft">
                                            <div className="flex items-center gap-2">
                                                <div className="w-2 h-2 rounded-full bg-gray-600" />
                                                {t('Draft')}
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="pending">
                                            <div className="flex items-center gap-2">
                                                <div className="w-2 h-2 rounded-full bg-yellow-600" />
                                                {t('Pending')}
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="approved">
                                            <div className="flex items-center gap-2">
                                                <div className="w-2 h-2 rounded-full bg-blue-600" />
                                                {t('Approved')}
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="active">
                                            <div className="flex items-center gap-2">
                                                <div className="w-2 h-2 rounded-full bg-green-600" />
                                                {t('Active')}
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="expired">
                                            <div className="flex items-center gap-2">
                                                <div className="w-2 h-2 rounded-full bg-orange-600" />
                                                {t('Expired')}
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="cancelled">
                                            <div className="flex items-center gap-2">
                                                <div className="w-2 h-2 rounded-full bg-red-600" />
                                                {t('Cancelled')}
                                            </div>
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={renewalErrors.status} />
                            </div>
                        </div>
                        <div>
                            <Label htmlFor="notes">{t('Notes')}</Label>
                            <Textarea
                                id="notes"
                                value={renewalData.notes}
                                onChange={(e) => setRenewalData({ ...renewalData, notes: e.target.value })}
                                placeholder={t('Enter Notes')}
                                rows={3}
                            />
                            <InputError message={renewalErrors.notes} />
                        </div>
                    </div>
                    <DialogFooter className="flex justify-end gap-2 pt-4">
                        <Button variant="outline" onClick={() => {
                            setRenewalDialogOpen(false);
                            setEditRenewalId(null);
                            setRenewalData({ start_date: '', end_date: '', value: '', status: 'draft', notes: '' });
                            setRenewalErrors({});
                            setIsSubmitting(false);
                        }} disabled={isSubmitting}>
                            {t('Cancel')}
                        </Button>
                        <Button onClick={handleRenewalSubmit} disabled={isSubmitting}>
                            {isSubmitting ? (editRenewalId ? t('Updating...') : t('Creating...')) : (editRenewalId ? t('Update') : t('Create'))}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={showRenewalDialogOpen} onOpenChange={setShowRenewalDialogOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            {t('Renewal Details')}
                        </DialogTitle>
                    </DialogHeader>
                    {getSelectedRenewal() && (() => {
                        const renewal = getSelectedRenewal();
                        const progress = getProgressPercent(renewal.start_date, renewal.end_date);
                        const progressColor = getProgressColor(renewal.status);
                        return (
                            <div className="space-y-4 mt-2">
                                {/* Progress */}
                                <div className="bg-gray-50 dark:bg-gray-800 rounded-lg p-4 space-y-2">
                                    <div className="flex items-center justify-between text-xs font-medium text-gray-500 dark:text-gray-400">
                                        <span>{formatDate(renewal.start_date)}</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-200">{progress}%</span>
                                        <span>{formatDate(renewal.end_date)}</span>
                                    </div>
                                    <div className="h-2.5 bg-gray-200 dark:bg-gray-700 rounded-full overflow-hidden">
                                        <div className={`h-full rounded-full transition-all ${progressColor}`} style={{ width: `${progress}%` }} />
                                    </div>
                                </div>

                                {/* Key info grid */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div className="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-lg p-3">
                                        <p className="text-xs font-medium text-muted-foreground">{t('Value')}</p>
                                        <p className="mt-1 text-sm text-foreground">{renewal.value ? formatCurrency(renewal.value) : '—'}</p>
                                    </div>
                                    <div className="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-lg p-3">
                                        <p className="text-xs font-medium text-muted-foreground">{t('Status')}</p>
                                        <span className={`inline-flex items-center px-2 py-0.5 rounded-full mt-1 text-sm text-foreground ${getRenewalStatusColor(renewal.status)}`}>
                                            {getRenewalStatusText(renewal.status, t)}
                                        </span>
                                    </div>
                                    <div className="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-lg p-3">
                                        <p className="text-xs font-medium text-muted-foreground">{t('Created By')}</p>
                                        <div className="flex items-center gap-2 mt-1">
                                            <Avatar className="h-6 w-6">
                                                <AvatarImage src={getImagePath(renewal.creator?.avatar)} alt={renewal.creator?.name} />
                                                <AvatarFallback className="text-xs bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-300">
                                                    {renewal.creator?.name?.charAt(0)?.toUpperCase() || '?'}
                                                </AvatarFallback>
                                            </Avatar>
                                            <span className="text-sm text-foreground capitalize">{renewal.creator?.name || '—'}</span>
                                        </div>
                                    </div>
                                    <div className="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-lg p-3">
                                        <p className="text-xs font-medium text-muted-foreground">{t('Created At')}</p>
                                        <p className="mt-1 text-sm text-foreground">{formatDateTime(renewal.created_at)}</p>
                                    </div>
                                </div>

                                {/* Notes */}
                                {renewal.notes && (
                                    <div>
                                        <p className="text-xs font-medium text-gray-500 dark:text-gray-400 mb-1.5">{t('Notes')}</p>
                                        <div className="bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-3">
                                            <p className="text-sm text-gray-700 dark:text-gray-300 whitespace-pre-wrap">{renewal.notes}</p>
                                        </div>
                                    </div>
                                )}
                            </div>
                        );
                    })()}
                </DialogContent>
            </Dialog>
        </>
    );
}