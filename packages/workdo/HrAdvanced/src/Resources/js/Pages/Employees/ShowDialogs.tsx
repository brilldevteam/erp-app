import type { FormEvent, ReactNode } from 'react';
import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { DatePicker } from '@/components/ui/date-picker';
import InputError from '@/components/ui/input-error';
import { useLocalizedName } from '../../Components/LocalizedName';
import type { DocumentRow, DocumentTypeOpt } from './types';

export function useHolderLabel() {
    const { t } = useTranslation();
    const labels: Record<string, string> = {
        employee: t('Employee'), hr_safe: t('HR safe'), pro: t('PRO'), embassy: t('Embassy'), sponsor: t('Sponsor'), other: t('Other'),
    };
    return (holder: string) => labels[holder] ?? holder;
}

function Field({ id, label, error, required, children }: { id: string; label: string; error?: string; required?: boolean; children: ReactNode }) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id} required={required}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

const selectClass = 'h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none';
const fileClass = 'block w-full rounded-md border border-input bg-background text-sm file:me-3 file:border-0 file:bg-muted file:px-3 file:py-2.5 file:text-sm file:font-medium';

function Shell({ open, onClose, title, onSubmit, processing, submitLabel, children }: {
    open: boolean; onClose: () => void; title: string; onSubmit: (e: FormEvent) => void; processing: boolean; submitLabel: string; children: ReactNode;
}) {
    const { t } = useTranslation();
    return (
        <Dialog open={open} onOpenChange={value => { if (!value) onClose(); }}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader><DialogTitle>{title}</DialogTitle></DialogHeader>
                <form onSubmit={onSubmit} className="space-y-4" noValidate>
                    {children}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" disabled={processing}>{submitLabel}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

// ------------------------------------------------------------ documents

interface DocumentDialogProps {
    open: boolean;
    onClose: () => void;
    employeeId: number;
    types: DocumentTypeOpt[];
    /** Present = renew this document; absent = upload a new one. */
    renewing?: DocumentRow | null;
    /** Document types the employee already has a current document for (cannot be uploaded again, use renew). */
    takenTypeIds: number[];
}

export function DocumentDialog({ open, onClose, employeeId, types, renewing, takenTypeIds }: DocumentDialogProps) {
    const { t } = useTranslation();
    const name = useLocalizedName();
    const available = types.filter(type => type.is_active && !takenTypeIds.includes(type.id));
    const form = useForm<Record<string, string | File | null>>({
        employee_id: String(employeeId),
        document_type_id: renewing ? String(renewing.document_type_id) : '',
        number: renewing?.number && !/^\*/.test(renewing.number) ? renewing.number : '',
        issue_date: '',
        expiry_date: '',
        file: null,
        notes: '',
    });
    const { data, setData, errors, processing } = form;
    const err = errors as Record<string, string | undefined>;
    const type = renewing ? types.find(item => item.id === renewing.document_type_id) : types.find(item => String(item.id) === data.document_type_id);
    const close = () => { form.reset(); form.clearErrors(); onClose(); };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = { forceFormData: true, preserveScroll: true, onSuccess: close };
        if (renewing) {
            form.transform(values => { const { employee_id, document_type_id, ...rest } = values; return rest; });
            form.post(route('hra.documents.renew', renewing.id), options);
        } else {
            form.transform(values => values);
            form.post(route('hra.documents.store'), options);
        }
    };

    return (
        <Shell open={open} onClose={close} title={renewing ? t('Renew document') : t('Upload document')} onSubmit={submit} processing={processing} submitLabel={renewing ? t('Renew') : t('Upload')}>
            {renewing ? (
                <p className="rounded-lg bg-muted/50 px-3 py-2 text-sm">{name({ name_en: renewing.type_name_en, name_ar: renewing.type_name_ar })} · {t('Version')} {renewing.version}</p>
            ) : (
                <Field id="document_type_id" label={t('Document type')} error={err.document_type_id} required>
                    <select id="document_type_id" value={String(data.document_type_id)} onChange={e => setData('document_type_id', e.target.value)} className={selectClass}>
                        <option value="">{t('Select document type')}</option>
                        {available.map(item => <option key={item.id} value={item.id}>{name(item)}</option>)}
                    </select>
                    {err.employee_id && <InputError message={err.employee_id} />}
                </Field>
            )}
            <Field id="doc_number" label={t('Document number')} error={err.number} required={Boolean(type?.requires_number)}>
                <Input id="doc_number" dir="ltr" className="text-start" value={String(data.number)} onChange={e => setData('number', e.target.value)} />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="doc_issue" label={t('Issue date')} error={err.issue_date}>
                    <DatePicker id="doc_issue" value={String(data.issue_date)} onChange={value => setData('issue_date', value)} placeholder={t('Select date')} showYearDropdown showMonthDropdown />
                </Field>
                <Field id="doc_expiry" label={renewing ? t('New expiry date') : t('Expiry date')} error={err.expiry_date} required={Boolean(renewing)}>
                    <DatePicker id="doc_expiry" value={String(data.expiry_date)} onChange={value => setData('expiry_date', value)} placeholder={t('Select date')} showYearDropdown showMonthDropdown />
                </Field>
            </div>
            <Field id="doc_file" label={t('Scan (PDF, JPG or PNG, up to 5 MB)')} error={err.file}>
                <input id="doc_file" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" onChange={e => setData('file', e.target.files?.[0] ?? null)} className={fileClass} />
            </Field>
            <Field id="doc_notes" label={t('Notes')} error={err.notes}>
                <Textarea id="doc_notes" rows={2} value={String(data.notes)} onChange={e => setData('notes', e.target.value)} />
            </Field>
        </Shell>
    );
}

// ------------------------------------------------------------- passport

export function PassportDialog({ open, onClose, employeeId, holders, passports }: {
    open: boolean; onClose: () => void; employeeId: number; holders: string[]; passports: DocumentRow[];
}) {
    const { t } = useTranslation();
    const holderLabel = useHolderLabel();
    const form = useForm({ employee_id: String(employeeId), action: 'out', holder: 'pro', moved_at: '', document_id: passports.find(p => p.is_current)?.id.toString() ?? '', reason: '', notes: '' });
    const { data, setData, errors, processing } = form;
    const err = errors as Record<string, string | undefined>;
    const close = () => { form.clearErrors(); onClose(); };
    const available = data.action === 'in' ? ['hr_safe'] : holders.filter(h => h !== 'hr_safe');

    const setAction = (action: string) => {
        setData(values => ({ ...values, action, holder: action === 'in' ? 'hr_safe' : (values.holder === 'hr_safe' ? 'pro' : values.holder) }));
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('hra.passport.store'), { preserveScroll: true, onSuccess: () => { form.reset(); close(); } });
    };

    return (
        <Shell open={open} onClose={close} title={t('Record passport movement')} onSubmit={submit} processing={processing} submitLabel={t('Save movement')}>
            <Field id="pm_action" label={t('Movement')} error={err.action} required>
                <select id="pm_action" value={data.action} onChange={e => setAction(e.target.value)} className={selectClass}>
                    <option value="out">{t('Passport taken out of the HR safe')}</option>
                    <option value="in">{t('Passport returned to the HR safe')}</option>
                </select>
            </Field>
            <Field id="pm_holder" label={data.action === 'in' ? t('Held by') : t('Handed to')} error={err.holder} required>
                <select id="pm_holder" value={data.holder} onChange={e => setData('holder', e.target.value)} className={selectClass}>
                    {available.map(holder => <option key={holder} value={holder}>{holderLabel(holder)}</option>)}
                </select>
            </Field>
            <Field id="pm_when" label={t('Date and time (leave empty for now)')} error={err.moved_at}>
                <Input id="pm_when" type="datetime-local" dir="ltr" className="text-start" value={data.moved_at} onChange={e => setData('moved_at', e.target.value)} />
            </Field>
            {passports.length > 0 && (
                <Field id="pm_doc" label={t('Passport record')} error={err.document_id}>
                    <select id="pm_doc" value={data.document_id} onChange={e => setData('document_id', e.target.value)} className={selectClass}>
                        <option value="">{t('Not set')}</option>
                        {passports.map(p => <option key={p.id} value={p.id}>{`${p.number ?? '-'} · ${t('Version')} ${p.version}${p.is_current ? '' : ` (${t('Old version')})`}`}</option>)}
                    </select>
                </Field>
            )}
            <Field id="pm_reason" label={t('Reason')} error={err.reason}>
                <Input id="pm_reason" value={data.reason} onChange={e => setData('reason', e.target.value)} />
            </Field>
            <Field id="pm_notes" label={t('Notes')} error={err.notes}>
                <Textarea id="pm_notes" rows={2} value={data.notes} onChange={e => setData('notes', e.target.value)} />
            </Field>
        </Shell>
    );
}

// --------------------------------------------------------------- salary

const salaryParts: Array<[string, string]> = [
    ['basic_salary', 'Basic salary'], ['accommodation_allowance', 'Accommodation allowance'], ['transport_allowance', 'Transport allowance'],
    ['other_allowance', 'Other allowance'], ['mobile_allowance', 'Mobile allowance'],
];

export function SalaryDialog({ open, onClose, employeeId }: { open: boolean; onClose: () => void; employeeId: number }) {
    const { t } = useTranslation();
    const form = useForm<Record<string, string>>({ effective_date: '', basic_salary: '', accommodation_allowance: '', transport_allowance: '', other_allowance: '', mobile_allowance: '', reason: '', notes: '' });
    const { data, setData, errors, processing } = form;
    const err = errors as Record<string, string | undefined>;
    const close = () => { form.clearErrors(); onClose(); };
    const total = salaryParts.reduce((sum, [key]) => sum + (Number(data[key]) || 0), 0);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('hra.employees.salary-history.store', employeeId), { preserveScroll: true, onSuccess: () => { form.reset(); close(); } });
    };

    return (
        <Shell open={open} onClose={close} title={t('Add salary record')} onSubmit={submit} processing={processing} submitLabel={t('Save')}>
            <Field id="sal_date" label={t('Effective date')} error={err.effective_date} required>
                <DatePicker id="sal_date" value={data.effective_date} onChange={value => setData('effective_date', value)} placeholder={t('Select date')} showYearDropdown showMonthDropdown />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                {salaryParts.map(([key, label]) => (
                    <Field key={key} id={`sal_${key}`} label={t(label)} error={err[key]} required={key === 'basic_salary'}>
                        <Input id={`sal_${key}`} type="number" min={0} step="0.01" dir="ltr" className="text-start" value={data[key]} onChange={e => setData(key, e.target.value)} />
                    </Field>
                ))}
                <div className="space-y-1.5">
                    <Label>{t('New total')}</Label>
                    <div className="flex h-10 items-center rounded-md border bg-muted/40 px-3 text-sm font-semibold tabular-nums"><bdi>{total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</bdi></div>
                </div>
            </div>
            <Field id="sal_reason" label={t('Reason')} error={err.reason}>
                <Input id="sal_reason" value={data.reason} onChange={e => setData('reason', e.target.value)} />
            </Field>
            <Field id="sal_notes" label={t('Notes')} error={err.notes}>
                <Textarea id="sal_notes" rows={2} value={data.notes} onChange={e => setData('notes', e.target.value)} />
            </Field>
        </Shell>
    );
}

// -------------------------------------------------------------- reviews

export function ReviewDialog({ open, onClose, employeeId }: { open: boolean; onClose: () => void; employeeId: number }) {
    const { t } = useTranslation();
    const form = useForm<Record<string, string>>({ review_date: '', period_label: '', score: '', rating: '', comments: '' });
    const { data, setData, errors, processing } = form;
    const err = errors as Record<string, string | undefined>;
    const close = () => { form.clearErrors(); onClose(); };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('hra.employees.reviews.store', employeeId), { preserveScroll: true, onSuccess: () => { form.reset(); close(); } });
    };

    return (
        <Shell open={open} onClose={close} title={t('Add performance review')} onSubmit={submit} processing={processing} submitLabel={t('Save')}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="rev_date" label={t('Review date')} error={err.review_date} required>
                    <DatePicker id="rev_date" value={data.review_date} onChange={value => setData('review_date', value)} placeholder={t('Select date')} showYearDropdown showMonthDropdown />
                </Field>
                <Field id="rev_period" label={t('Period')} error={err.period_label}>
                    <Input id="rev_period" placeholder="2026" value={data.period_label} onChange={e => setData('period_label', e.target.value)} />
                </Field>
                <Field id="rev_score" label={t('Score (0 to 100)')} error={err.score}>
                    <Input id="rev_score" type="number" min={0} max={100} step="0.01" dir="ltr" className="text-start" value={data.score} onChange={e => setData('score', e.target.value)} />
                </Field>
                <Field id="rev_rating" label={t('Rating')} error={err.rating}>
                    <Input id="rev_rating" value={data.rating} onChange={e => setData('rating', e.target.value)} />
                </Field>
            </div>
            <Field id="rev_comments" label={t('Comments')} error={err.comments}>
                <Textarea id="rev_comments" rows={3} value={data.comments} onChange={e => setData('comments', e.target.value)} />
            </Field>
        </Shell>
    );
}
