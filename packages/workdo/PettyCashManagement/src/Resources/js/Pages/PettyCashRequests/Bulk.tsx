import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { DatePicker } from '@/components/ui/date-picker';
import InputError from '@/components/ui/input-error';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Plus, Trash2, Paperclip, Download, X, CheckCircle, XCircle, Undo2 } from 'lucide-react';

interface Attachment { id: number; file_name: string; file_size: number; uploader?: string | null }
interface Line {
    id?: number;
    line_no?: number;
    date: string;
    category_id: string;
    amount: string;
    description: string;
    transaction_number?: string | null;
    attachments?: Attachment[];
    files: File[];
}
interface BulkRequest {
    id: number;
    request_number: string;
    user_id: number;
    request_date: string;
    status: string;
    remarks: string | null;
    requested_amount: number;
    approved_amount: number | null;
    approved_at: string | null;
    rejection_reason: string | null;
    return_reason: string | null;
    creator_id: number;
    user?: { id: number; name: string } | null;
    approver?: { id: number; name: string } | null;
    lines: (Omit<Line, 'files' | 'category_id' | 'amount'> & { category_id: number; amount: number; category?: string })[];
}
interface PageProps {
    pettycashrequest: BulkRequest | null;
    users: { id: number; name: string }[];
    pettycashcategories: { id: number; name: string }[];
    auth: any;
    [key: string]: any;
}

const STATUS: Record<string, { label: string; className: string }> = {
    '0': { label: 'Waiting for approval', className: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' },
    '1': { label: 'Approved', className: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' },
    '2': { label: 'Rejected', className: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' },
    '3': { label: 'Draft', className: 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200' },
    '4': { label: 'Returned for changes', className: 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-200' },
};

const MAX_FILES = 5;
const today = () => new Date().toISOString().slice(0, 10);
const emptyLine = (): Line => ({ date: today(), category_id: '', amount: '', description: '', files: [] });

/** Bulk petty cash request: several spending lines in one request (Sithari's review #5). */
export default function Bulk() {
    const existing = usePage<PageProps>().props.pettycashrequest;
    useFlashMessages();
    // Inertia keeps the page state after a save, so start the form again whenever the saved request changes
    // (new line ids, files, status, transaction numbers). A failed save changes none of these and keeps the typing.
    const version = existing
        ? JSON.stringify([existing.id, existing.status, existing.lines.map(line => [line.id, line.transaction_number, (line.attachments || []).map(file => file.id)])])
        : 'new';

    return <BulkForm key={version} />;
}

function BulkForm() {
    const { t } = useTranslation();
    const { pettycashrequest: existing, users, pettycashcategories, auth } = usePage<PageProps>().props;
    const permissions: string[] = auth.user?.permissions || [];

    const status = existing?.status ?? '3';
    const editable = !existing
        ? permissions.includes('create-petty-cash-requests')
        : permissions.includes('edit-petty-cash-requests') && ['3', '4'].includes(status);
    const canDecide = !!existing && status === '0' && permissions.includes('approve-petty-cash-requests');

    const { data, setData, post, processing, errors, transform } = useForm({
        user_id: existing?.user_id?.toString() || (users.length === 1 ? users[0].id.toString() : ''),
        request_date: existing?.request_date || today(),
        remarks: existing?.remarks || '',
        submit: false as boolean,
        lines: (existing?.lines?.length
            ? existing.lines.map(line => ({
                id: line.id,
                line_no: line.line_no,
                date: line.date,
                category_id: String(line.category_id),
                amount: String(line.amount),
                description: line.description || '',
                transaction_number: line.transaction_number,
                attachments: line.attachments || [],
                files: [] as File[],
            }))
            : [emptyLine()]) as Line[],
    });

    const [decision, setDecision] = useState<null | 'approve' | 'reject' | 'return'>(null);
    const [reason, setReason] = useState('');
    const [deciding, setDeciding] = useState(false);

    const total = data.lines.reduce((sum, line) => sum + (parseFloat(line.amount) || 0), 0);
    const err = errors as Record<string, string>;

    const updateLine = (index: number, patch: Partial<Line>) => {
        setData('lines', data.lines.map((line, i) => (i === index ? { ...line, ...patch } : line)));
    };

    const save = (submit: boolean) => {
        transform(values => ({
            ...values,
            submit: submit ? 1 : 0,
            lines: values.lines.map(line => ({
                id: line.id ?? '',
                date: line.date,
                category_id: line.category_id,
                amount: line.amount,
                description: line.description,
                attachments: line.files,
            })),
        }) as any);
        const url = existing
            ? route('petty-cash-management.petty-cash-requests.bulk.update', existing.id)
            : route('petty-cash-management.petty-cash-requests.bulk.store');
        post(url, { forceFormData: true, preserveScroll: true });
    };

    const decide = () => {
        if (!existing || !decision) return;
        setDeciding(true);
        router.post(route('petty-cash-management.petty-cash-requests.bulk.decide', existing.id), { action: decision, reason }, {
            preserveScroll: true,
            onFinish: () => setDeciding(false),
            onSuccess: () => { setDecision(null); setReason(''); },
        });
    };

    const removeAttachment = (id: number) => {
        router.delete(route('petty-cash-management.attachments.destroy', id), { preserveScroll: true });
    };

    const statusInfo = STATUS[status] || STATUS['3'];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Petty Cash Management') },
                { label: t('Petty Cash Requests'), url: route('petty-cash-management.petty-cash-requests.index') },
                { label: existing ? existing.request_number : t('New Bulk Request') },
            ]}
            pageTitle={existing ? `${t('Bulk Request')} ${existing.request_number}` : t('New Bulk Request')}
        >
            <Head title={t('Bulk Request')} />

            <Card className="shadow-sm">
                <CardContent className="p-4 sm:p-6 space-y-5">
                    {existing && (
                        <div className="flex flex-wrap items-center gap-3">
                            <span className={`px-2 py-1 rounded-full text-sm ${statusInfo.className}`}>{t(statusInfo.label)}</span>
                            {existing.approver && existing.approved_at && (
                                <span className="text-sm text-gray-600 dark:text-gray-400">
                                    {t('Approved by')} {existing.approver.name} {t('on')} {formatDate(existing.approved_at)}
                                </span>
                            )}
                        </div>
                    )}
                    {existing?.status === '4' && existing.return_reason && (
                        <div className="rounded-md border border-orange-300 bg-orange-50 dark:bg-orange-950 dark:border-orange-800 p-3 text-sm">
                            <p className="font-medium">{t('Accounts returned this request for changes:')}</p>
                            <p className="mt-1 whitespace-pre-line">{existing.return_reason}</p>
                        </div>
                    )}
                    {existing?.status === '2' && existing.rejection_reason && (
                        <div className="rounded-md border border-red-300 bg-red-50 dark:bg-red-950 dark:border-red-800 p-3 text-sm">
                            <p className="font-medium">{t('Rejection reason')}</p>
                            <p className="mt-1 whitespace-pre-line">{existing.rejection_reason}</p>
                        </div>
                    )}

                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <Label required>{t('Requester')}</Label>
                            <Select value={data.user_id} onValueChange={value => setData('user_id', value)} disabled={!editable}>
                                <SelectTrigger><SelectValue placeholder={t('Select User')} /></SelectTrigger>
                                <SelectContent searchable>
                                    {users.map(user => <SelectItem key={user.id} value={user.id.toString()}>{user.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                            <InputError message={err.user_id} />
                        </div>
                        <div>
                            <Label required>{t('Request Date')}</Label>
                            {editable
                                ? <DatePicker value={data.request_date} onChange={value => setData('request_date', value)} />
                                : <p className="text-sm py-2">{formatDate(data.request_date)}</p>}
                            <InputError message={err.request_date} />
                        </div>
                        <div>
                            <Label>{t('Remarks')}</Label>
                            <Textarea rows={1} value={data.remarks} onChange={e => setData('remarks', e.target.value)} disabled={!editable} />
                            <InputError message={err.remarks} />
                        </div>
                    </div>

                    <div className="overflow-x-auto border rounded-md dark:border-gray-700">
                        <table className="w-full min-w-[900px]">
                            <thead className="bg-gray-100 dark:bg-gray-800">
                                <tr className="text-sm">
                                    <th className="px-3 py-2 text-left rtl:text-right w-10">#</th>
                                    <th className="px-3 py-2 text-left rtl:text-right w-40">{t('Date')}</th>
                                    <th className="px-3 py-2 text-left rtl:text-right w-48">{t('Expense Category')}</th>
                                    <th className="px-3 py-2 text-right rtl:text-left w-32">{t('Amount')}</th>
                                    <th className="px-3 py-2 text-left rtl:text-right">{t('Description')}</th>
                                    <th className="px-3 py-2 text-left rtl:text-right w-56">{t('Supporting Documents')}</th>
                                    {existing?.status === '1' && <th className="px-3 py-2 text-left rtl:text-right w-40">{t('Transaction Number')}</th>}
                                    {editable && <th className="w-10"></th>}
                                </tr>
                            </thead>
                            <tbody>
                                {data.lines.map((line, index) => {
                                    const kept = line.attachments?.length || 0;
                                    return (
                                        <tr key={line.id ?? `new-${index}`} className="border-t dark:border-gray-700 align-top">
                                            <td className="px-3 py-2 text-sm">{index + 1}</td>
                                            <td className="px-3 py-2">
                                                {editable
                                                    ? <DatePicker value={line.date} onChange={value => updateLine(index, { date: value })} />
                                                    : <span className="text-sm">{formatDate(line.date)}</span>}
                                                <InputError message={err[`lines.${index}.date`]} />
                                            </td>
                                            <td className="px-3 py-2">
                                                {editable ? (
                                                    <Select value={line.category_id} onValueChange={value => updateLine(index, { category_id: value })}>
                                                        <SelectTrigger><SelectValue placeholder={t('Select Category')} /></SelectTrigger>
                                                        <SelectContent searchable>
                                                            {pettycashcategories.map(category => <SelectItem key={category.id} value={category.id.toString()}>{category.name}</SelectItem>)}
                                                        </SelectContent>
                                                    </Select>
                                                ) : <span className="text-sm">{pettycashcategories.find(c => c.id.toString() === line.category_id)?.name || '-'}</span>}
                                                <InputError message={err[`lines.${index}.category_id`]} />
                                            </td>
                                            <td className="px-3 py-2 text-right">
                                                {editable
                                                    ? <Input type="number" step="0.01" min="0.01" className="text-right" value={line.amount} onChange={e => updateLine(index, { amount: e.target.value })} />
                                                    : <span className="text-sm tabular-nums">{formatCurrency(line.amount)}</span>}
                                                <InputError message={err[`lines.${index}.amount`]} />
                                            </td>
                                            <td className="px-3 py-2">
                                                {editable
                                                    ? <Input value={line.description} maxLength={500} onChange={e => updateLine(index, { description: e.target.value })} placeholder={t('What was it for?')} />
                                                    : <span className="text-sm">{line.description || '-'}</span>}
                                                <InputError message={err[`lines.${index}.description`]} />
                                            </td>
                                            <td className="px-3 py-2 text-sm space-y-1">
                                                {(line.attachments || []).map(file => (
                                                    <div key={file.id} className="flex items-center gap-1">
                                                        <a href={route('petty-cash-management.attachments.download', file.id)} className="text-blue-600 dark:text-blue-300 hover:underline truncate max-w-[150px]" title={file.file_name}>
                                                            <Download className="inline h-3 w-3 mr-1" />{file.file_name}
                                                        </a>
                                                        {editable && (
                                                            <button type="button" onClick={() => removeAttachment(file.id)} className="text-red-600" title={t('Remove')}><X className="h-3 w-3" /></button>
                                                        )}
                                                    </div>
                                                ))}
                                                {line.files.map((file, fileIndex) => (
                                                    <div key={`${file.name}-${fileIndex}`} className="flex items-center gap-1 text-gray-600 dark:text-gray-400">
                                                        <Paperclip className="h-3 w-3" /><span className="truncate max-w-[150px]">{file.name}</span>
                                                        <button type="button" onClick={() => updateLine(index, { files: line.files.filter((_, i) => i !== fileIndex) })} className="text-red-600"><X className="h-3 w-3" /></button>
                                                    </div>
                                                ))}
                                                {editable && kept + line.files.length < MAX_FILES && (
                                                    <label className="inline-flex items-center gap-1 text-blue-600 dark:text-blue-300 cursor-pointer hover:underline">
                                                        <Paperclip className="h-3 w-3" />{t('Attach')}
                                                        <input
                                                            type="file"
                                                            multiple
                                                            className="hidden"
                                                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.zip"
                                                            onChange={e => {
                                                                const picked = Array.from(e.target.files || []);
                                                                updateLine(index, { files: [...line.files, ...picked].slice(0, MAX_FILES - kept) });
                                                                e.target.value = '';
                                                            }}
                                                        />
                                                    </label>
                                                )}
                                                {Object.keys(err).filter(key => key.startsWith(`lines.${index}.attachments`)).map(key => <InputError key={key} message={err[key]} />)}
                                            </td>
                                            {existing?.status === '1' && <td className="px-3 py-2 text-sm font-mono">{line.transaction_number || '-'}</td>}
                                            {editable && (
                                                <td className="px-1 py-2">
                                                    {data.lines.length > 1 && (
                                                        <Button type="button" variant="ghost" size="sm" className="h-8 w-8 p-0 text-destructive" onClick={() => setData('lines', data.lines.filter((_, i) => i !== index))}>
                                                            <Trash2 className="h-4 w-4" />
                                                        </Button>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })}
                                <tr className="border-t-2 dark:border-gray-600 font-semibold">
                                    <td className="px-3 py-2" colSpan={3}>{t('Total')}</td>
                                    <td className="px-3 py-2 text-right tabular-nums">{formatCurrency(total)}</td>
                                    <td colSpan={editable ? 3 : (existing?.status === '1' ? 3 : 2)}></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <InputError message={err.lines} />

                    <div className="flex flex-wrap items-center gap-2">
                        {editable && (
                            <>
                                <Button type="button" variant="outline" size="sm" onClick={() => setData('lines', [...data.lines, emptyLine()])}>
                                    <Plus className="h-4 w-4 mr-1 rtl:mr-0 rtl:ml-1" />{t('Add Line')}
                                </Button>
                                <div className="flex-1" />
                                <Button type="button" variant="outline" disabled={processing} onClick={() => save(false)}>{t('Save Draft')}</Button>
                                <Button type="button" disabled={processing} onClick={() => save(true)}>{t('Submit to Accounts')}</Button>
                            </>
                        )}
                        {canDecide && (
                            <>
                                <div className="flex-1" />
                                <Button type="button" variant="outline" onClick={() => setDecision('return')}><Undo2 className="h-4 w-4 mr-1 rtl:mr-0 rtl:ml-1" />{t('Return for Changes')}</Button>
                                <Button type="button" variant="outline" className="text-red-600" onClick={() => setDecision('reject')}><XCircle className="h-4 w-4 mr-1 rtl:mr-0 rtl:ml-1" />{t('Reject')}</Button>
                                <Button type="button" onClick={() => setDecision('approve')}><CheckCircle className="h-4 w-4 mr-1 rtl:mr-0 rtl:ml-1" />{t('Approve and Post')}</Button>
                            </>
                        )}
                    </div>
                </CardContent>
            </Card>

            <Dialog open={!!decision} onOpenChange={open => { if (!open) { setDecision(null); setReason(''); } }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {decision === 'approve' ? t('Approve and Post') : decision === 'reject' ? t('Reject Request') : t('Return for Changes')}
                        </DialogTitle>
                        <DialogDescription>
                            {decision === 'approve'
                                ? t('Each line is posted to its category expense account with its own transaction number. Total: :total').replace(':total', formatCurrency(existing?.requested_amount ?? total))
                                : decision === 'return'
                                    ? t('The requester can change the lines and send the request again.')
                                    : t('The request is closed and nothing is posted.')}
                        </DialogDescription>
                    </DialogHeader>
                    {decision !== 'approve' && (
                        <div>
                            <Label required={decision === 'return'}>{decision === 'return' ? t('What needs to be changed?') : t('Reason')}</Label>
                            <Textarea rows={3} value={reason} onChange={e => setReason(e.target.value)} maxLength={1000} />
                            <InputError message={err.reason} />
                        </div>
                    )}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => { setDecision(null); setReason(''); }}>{t('Cancel')}</Button>
                        <Button onClick={decide} disabled={deciding || (decision === 'return' && !reason.trim())}>
                            {decision === 'approve' ? t('Approve and Post') : decision === 'reject' ? t('Reject') : t('Return')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
