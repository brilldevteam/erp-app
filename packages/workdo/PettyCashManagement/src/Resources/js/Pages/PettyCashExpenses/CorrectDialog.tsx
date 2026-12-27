import { useState } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Undo2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

const dayAfter = (day: string) => {
    const [year, month, date] = day.split('-').map(Number);

    return new Date(year, month - 1, date + 1);
};

/** For approved spending of a closed month, which cannot be deleted with its request. */
export default function CorrectDialog({ expenseId, closedThrough }: { expenseId: number; closedThrough: string }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState('');
    const [date, setDate] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    const submit = () => {
        if (reason.trim().length < 5) {
            setError(t('Enter a reason of at least 5 characters.'));
            return;
        }
        setProcessing(true);
        setError('');
        router.post(route('petty-cash-management.petty-cash-expenses.correct', expenseId), { reason: reason.trim(), date: date || undefined }, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
            onError: (errors) => setError(String(Object.values(errors)[0])),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <>
            <TooltipProvider>
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => setOpen(true)} className="h-8 w-8 p-0 text-amber-600 dark:text-amber-300 hover:text-amber-700 dark:hover:text-amber-300">
                            <Undo2 className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent>
                        <p>{t('Correct')}</p>
                    </TooltipContent>
                </Tooltip>
            </TooltipProvider>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Correct this spending?')}</DialogTitle>
                        <DialogDescription>
                            {t('The month of this spending is closed, so it stays as it is. The money goes back to the fund with an opposite entry in an open month. This cannot be undone.')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <div className="space-y-1.5">
                            <label htmlFor="correct-date" className="text-sm font-medium">{t('Date of the correction')}</label>
                            <DatePicker id="correct-date" value={date} onChange={setDate} placeholder={t('Today')} minDate={dayAfter(closedThrough)} maxDate={new Date()} />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="correct-reason" className="text-sm font-medium">{t('Reason')} <span className="text-rose-500">*</span></label>
                            <Textarea id="correct-reason" value={reason} onChange={(event) => setReason(event.target.value)} rows={3} maxLength={1000} placeholder={t('Why is this spending being corrected?')} />
                        </div>
                        {error && <p className="text-sm text-red-600 dark:text-red-300">{error}</p>}
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setOpen(false)} disabled={processing}>{t('Close')}</Button>
                        <Button type="button" variant="destructive" onClick={submit} disabled={processing || !reason.trim()}>
                            {processing ? t('Correcting...') : t('Correct Spending')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
