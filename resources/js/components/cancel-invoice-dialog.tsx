import { useState } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Ban } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';

interface Props {
    routeName: string;
    invoiceId: number;
    closedThrough: string;
    document?: 'invoice' | 'bill';
}

const dayAfter = (day: string) => {
    const [year, month, date] = day.split('-').map(Number);

    return new Date(year, month - 1, date + 1);
};

/** For an invoice of a closed month, which cannot go back to draft. */
export default function CancelInvoiceDialog({ routeName, invoiceId, closedThrough, document = 'invoice' }: Props) {
    const bill = document === 'bill';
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
        router.post(route(routeName, invoiceId), { reason: reason.trim(), date: date || undefined }, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
            onError: (errors) => setError(String(Object.values(errors)[0])),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <>
            <Button type="button" variant="outline" size="sm" onClick={() => setOpen(true)}>
                <Ban className="mr-2 h-4 w-4" />
                {t(bill ? 'Cancel with Debit Note' : 'Cancel with Credit Note')}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t(bill ? 'Cancel this bill with a debit note?' : 'Cancel this invoice with a credit note?')}</DialogTitle>
                        <DialogDescription>
                            {bill
                                ? t('The month of this bill is closed, so the bill stays as it is. A debit note for the full amount is recorded in an open month, the balance becomes zero and the received stock is taken out again. This cannot be undone.')
                                : t('The month of this invoice is closed, so the invoice stays as it is. A credit note for the full amount is recorded in an open month, the balance becomes zero and the stock goes back. This cannot be undone.')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <div className="space-y-1.5">
                            <label htmlFor="cancel-date" className="text-sm font-medium">{t(bill ? 'Date of the debit note' : 'Date of the credit note')}</label>
                            <DatePicker id="cancel-date" value={date} onChange={setDate} placeholder={t('Today')} minDate={dayAfter(closedThrough)} maxDate={new Date()} />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="cancel-reason" className="text-sm font-medium">{t('Reason')} <span className="text-rose-500">*</span></label>
                            <Textarea id="cancel-reason" value={reason} onChange={(event) => setReason(event.target.value)} rows={3} maxLength={1000} placeholder={t(bill ? 'Why is this bill being cancelled?' : 'Why is this invoice being cancelled?')} />
                        </div>
                        {error && <p className="text-sm text-red-600 dark:text-red-300">{error}</p>}
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setOpen(false)} disabled={processing}>{t('Close')}</Button>
                        <Button type="button" variant="destructive" onClick={submit} disabled={processing || !reason.trim()}>
                            {processing ? t('Cancelling...') : t(bill ? 'Cancel Bill' : 'Cancel Invoice')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
