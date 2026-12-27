import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Field, selectClass, useHolderLabels } from './hra-kit';

export interface PassportDocOpt { id: number; number: string | null; expiry_date: string | null; is_current: boolean; version: number }

const nowLocal = () => {
    const d = new Date();
    d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
    return d.toISOString().slice(0, 16);
};

/** Dialog body to record a passport going out of, or back into, the HR safe. */
export default function PassportMovementForm({ employee, holders, currentHolder, documents = [], onDone }: {
    employee: { id: number; name: string | null; employee_no: string | null };
    holders: string[];
    currentHolder: string | null;
    documents?: PassportDocOpt[];
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const labels = useHolderLabels();
    const outHolders = holders.filter(h => h !== 'hr_safe');
    const { data, setData, post, processing, errors, transform } = useForm({
        employee_id: employee.id,
        action: currentHolder === 'hr_safe' ? 'out' : 'in',
        holder: currentHolder === 'hr_safe' ? (outHolders[0] ?? 'employee') : 'hr_safe',
        moved_at: nowLocal(),
        document_id: documents.find(d => d.is_current)?.id ? String(documents.find(d => d.is_current)?.id) : '',
        reason: '',
        notes: '',
    });

    const setAction = (action: string) => {
        setData(prev => ({ ...prev, action, holder: action === 'in' ? 'hr_safe' : (outHolders[0] ?? 'employee') }));
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        transform(d => ({ ...d, moved_at: d.moved_at ? d.moved_at.replace('T', ' ') : '', document_id: d.document_id || null }));
        post(route('hra.passport.store'), { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <DialogContent>
            <DialogHeader><DialogTitle>{t('Record passport movement')}</DialogTitle></DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <p className="text-sm text-muted-foreground">{employee.employee_no ? `${employee.employee_no} - ` : ''}{employee.name}</p>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={t('Movement')} required error={errors.action}>
                        <select className={selectClass} value={data.action} onChange={e => setAction(e.target.value)}>
                            <option value="out">{t('Taken out of the HR safe')}</option>
                            <option value="in">{t('Returned to the HR safe')}</option>
                        </select>
                    </Field>
                    <Field label={data.action === 'out' ? t('Given to') : t('Returned to')} required error={errors.holder}>
                        <select className={selectClass} value={data.holder} disabled={data.action === 'in'} onChange={e => setData('holder', e.target.value)}>
                            {(data.action === 'in' ? ['hr_safe'] : outHolders).map(h => <option key={h} value={h}>{labels[h] ?? h}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Date and time')} error={errors.moved_at}>
                        <Input type="datetime-local" value={data.moved_at} onChange={e => setData('moved_at', e.target.value)} />
                    </Field>
                    {documents.length > 0 && (
                        <Field label={t('Passport')} error={errors.document_id}>
                            <select className={selectClass} value={data.document_id} onChange={e => setData('document_id', e.target.value)}>
                                <option value="">{t('Not specified')}</option>
                                {documents.map(d => <option key={d.id} value={d.id}>{`${d.number ?? '-'}${d.expiry_date ? ` (${d.expiry_date})` : ''}${d.is_current ? '' : ` - ${t('Old version')}`}`}</option>)}
                            </select>
                        </Field>
                    )}
                    <Field label={t('Reason')} error={errors.reason} className="sm:col-span-2">
                        <Input value={data.reason} onChange={e => setData('reason', e.target.value)} placeholder={t('For example visa renewal')} />
                    </Field>
                    <Field label={t('Notes')} error={errors.notes} className="sm:col-span-2">
                        <Textarea rows={2} value={data.notes} onChange={e => setData('notes', e.target.value)} />
                    </Field>
                </div>
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Save')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}
