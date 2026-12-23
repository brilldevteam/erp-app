import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Check, CornerUpLeft, Download, ExternalLink, FileDown, History, Paperclip, Printer, Save, Send, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import InputError from '@/components/ui/input-error';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { selectClass, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { Info, Notice, Section, useKindLabels } from '../../Components/leave-kit';
import { Person, Stamp, StepStatusPill, TimelineDialog } from '../../Components/approval-kit';
import {
    AirportOpt, BiPair, EmployeeOpt, FormSchemaDef, FormSignature, FormStatusPill, FormValues, FormatBox, LeaveOpt, LookupMap, SchemaForm,
    SectionValues, SignaturePad, SignatureValue, initialSignature, signaturePayload, signatureReady,
} from '../../Components/form-kit';

interface ActionableStep { id: number; name_en: string; name_ar: string | null; kind: 'approve' | 'checklist'; form_section: string | null; section_locked: boolean; requires_signature: boolean }

interface TimelineStepLite {
    id: number; position: number; name_en: string; name_ar: string | null; kind: string; status: string; assignees: Person[]; acted_by: Person | null;
    on_behalf_of: Person | null; acted_at: string | null; comment: string | null; is_fallback: boolean; overdue: boolean;
}

interface TimelineLite {
    request: { id: number; status: string; round: number };
    rounds: Array<{ round: number; steps: TimelineStepLite[] }>;
    actions: Array<{ id: number; round: number; action: string; comment: string | null; actor: Person | null; created_at: string }>;
}

interface Props {
    form: {
        id: number; number: string; status: string; round: number;
        template: { code: string; name_en: string; name_ar: string | null };
        employee: { id: number; employee_no: string | null; name: string | null };
        requested_by_name: string | null; submitted_at: string | null; final_at: string | null; cancelled_reason: string | null;
        leave_application_id: number | null; leave_url: string | null; has_final_pdf: boolean;
    };
    version: {
        id: number; revision: number; format_no: string | null; issue_date: string | null; revision_date: string | null; format_is_placeholder: boolean;
        conditions_en: string | null; conditions_ar: string | null;
    };
    schema: FormSchemaDef;
    data: FormValues;
    reason_hidden: boolean;
    lookup: LookupMap;
    leave: { id: number; kind: string; state: string; start_date: string; end_date: string; days: number } | null;
    signatures: FormSignature[];
    locked_sections: string[];
    attachments: Array<{ id: number; section: string; original_name: string; size: number; mime: string | null; uploaded_at: string | null; can_download: boolean }>;
    timeline: TimelineLite | null;
    viewer: {
        is_requester: boolean; is_employee: boolean; can_edit_request: boolean; can_submit: boolean; can_cancel: boolean; can_attach: boolean; can_attach_certificate: boolean; can_attach_scan: boolean;
        can_print: boolean; can_download: boolean; has_stored_signature: boolean; actionable_steps: ActionableStep[]; editable_sections: string[];
    };
    options: { employees: EmployeeOpt[]; airports: AirportOpt[]; leaves: LeaveOpt[] };
    [key: string]: unknown;
}

type DialogState =
    | null
    | { kind: 'submit' }
    | { kind: 'cancel' }
    | { kind: 'approve' | 'reject' | 'return'; step: ActionableStep };

export default function Show() {
    const { t } = useTranslation();
    const props = usePage<Props>().props;
    const { form, version, schema, data, reason_hidden, lookup, leave, signatures, locked_sections, attachments, timeline, viewer, options } = props;
    const name = useLocalName();
    const kinds = useKindLabels();
    useFlashMessages();

    const [edits, setEdits] = useState<FormValues>(data);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [dialog, setDialog] = useState<DialogState>(null);
    const [sig, setSig] = useState<SignatureValue>(initialSignature(viewer.has_stored_signature));
    const [comment, setComment] = useState('');
    const [override, setOverride] = useState('');
    const [busy, setBusy] = useState(false);
    const [timelineOpen, setTimelineOpen] = useState(false);
    const dataKey = JSON.stringify(data);
    useEffect(() => { setEdits(data); }, [dataKey]);

    const steps = viewer.actionable_steps;
    const hasActions = viewer.can_edit_request || steps.length > 0;
    const leaveOptions: LeaveOpt[] = [...options.leaves];
    if (leave && !leaveOptions.some(l => l.id === leave.id)) {
        leaveOptions.push({ ...leave, label: `${kinds[leave.kind] ?? leave.kind} ${leave.start_date} - ${leave.end_date}` });
    }
    const ctx = { employees: options.employees, airports: options.airports, leaves: leaveOptions, lookup, reasonHidden: reason_hidden };
    const latestRound = timeline ? [...timeline.rounds].sort((a, b) => b.round - a.round)[0] : null;
    const lastReturn = timeline ? [...timeline.actions].reverse().find(a => a.action === 'return') : null;

    const requestPayload = (): SectionValues => {
        const out = { ...(edits.request ?? {}) };
        if (reason_hidden) delete out.reason;
        return out;
    };
    const reset = () => { setComment(''); setOverride(''); setSig(initialSignature(viewer.has_stored_signature)); };
    const closeDialog = () => { setDialog(null); reset(); };
    const send = (method: 'post' | 'put', url: string, payload: Record<string, unknown>, options2: { closeOnFieldErrors?: boolean; forceFormData?: boolean; done?: () => void } = {}) => {
        setBusy(true);
        setErrors({});
        router[method](url, payload as never, {
            preserveScroll: true,
            forceFormData: options2.forceFormData ?? false,
            onSuccess: () => { closeDialog(); options2.done?.(); },
            onError: errs => {
                setErrors(errs as Record<string, string>);
                if (options2.closeOnFieldErrors && Object.keys(errs).some(k => k.startsWith('data.'))) setDialog(null);
            },
            onFinish: () => setBusy(false),
        });
    };

    const saveDraft = () => send('put', route('hra.forms.update', form.id), { data: { request: requestPayload() } });
    const confirm = () => {
        if (!dialog) return;
        const url = (r: string) => route(r, form.id);
        if (dialog.kind === 'submit') {
            send('post', url('hra.forms.submit'), { data: { request: requestPayload() }, ...signaturePayload(sig) }, { closeOnFieldErrors: true });
        } else if (dialog.kind === 'cancel') {
            send('post', url('hra.forms.cancel'), { reason: comment.trim() });
        } else {
            const step = dialog.step;
            const base = { request_step_id: step.id, action: dialog.kind };
            if (dialog.kind === 'approve') {
                send('post', url('hra.forms.act'), {
                    ...base, comment: comment.trim() || null, ...(step.form_section ? { data: edits[step.form_section] ?? {} } : {}),
                    ...signaturePayload(sig), ...(override.trim() ? { override_reason: override.trim() } : {}),
                }, { closeOnFieldErrors: true });
            } else {
                send('post', url('hra.forms.act'), { ...base, comment: comment.trim() });
            }
        }
    };

    const [attachSection, setAttachSection] = useState(viewer.can_attach_certificate ? 'medical_certificate' : 'scan');
    const [file, setFile] = useState<File | null>(null);
    const [fileProblem, setFileProblem] = useState<string | null>(null);
    const pickFile = (f: File | null) => {
        setFileProblem(f && f.size > 5 * 1024 * 1024 ? t('The file is larger than 5 MB.') : null);
        setFile(f);
    };
    const upload = () => {
        if (!file || fileProblem) return;
        send('post', route('hra.forms.attach', form.id), { section: attachSection, file }, { forceFormData: true, done: () => { setFile(null); } });
    };

    const sectionLabel: Record<string, string> = { medical_certificate: t('Medical certificate'), scan: t('Scanned copy') };
    const needsSignature = dialog?.kind === 'submit' || dialog?.kind === 'approve';
    const needsComment = dialog?.kind === 'reject' || dialog?.kind === 'return' || dialog?.kind === 'cancel';
    const canConfirm = !busy && (needsSignature ? signatureReady(sig) : true) && (needsComment ? comment.trim() !== '' : true);
    const dialogTitle = !dialog ? '' : {
        submit: form.status === 'returned' ? t('Sign and resubmit') : t('Sign and submit'),
        approve: t('Sign and approve'), reject: t('Reject this form'), return: t('Return for changes'), cancel: t('Cancel this form'),
    }[dialog.kind];
    const dialogHint = !dialog ? '' : {
        submit: t('Your signature locks the request section. Check the details first.'),
        approve: t('Your signature locks your section of the form.'),
        reject: t('The request ends here. Tell the employee why.'),
        return: t('The employee can change the request and send it again.'),
        cancel: t('The request is withdrawn. This cannot be undone.'),
    }[dialog.kind];
    const confirmLabel = !dialog ? '' : { submit: t('Sign and submit'), approve: t('Approve'), reject: t('Reject'), return: t('Return'), cancel: t('Cancel form') }[dialog.kind];

    const actionButtons = (compact: boolean) => (
        <div className={compact ? 'flex gap-2' : 'space-y-4'}>
            {viewer.can_edit_request && (
                <div className={compact ? 'flex flex-1 gap-2' : 'space-y-2'}>
                    {!compact && <p className="text-sm font-medium">{t('Your request')}</p>}
                    <div className={compact ? 'flex flex-1 gap-2' : 'flex flex-wrap gap-2'}>
                        <Button type="button" variant="outline" className={`h-11 ${compact ? 'flex-1' : ''}`} disabled={busy} onClick={saveDraft}><Save className="me-2 h-4 w-4" />{t('Save draft')}</Button>
                        {viewer.can_submit && <Button type="button" className={`h-11 ${compact ? 'flex-1' : ''}`} disabled={busy} onClick={() => { setErrors({}); setDialog({ kind: 'submit' }); }}><Send className="me-2 h-4 w-4" />{form.status === 'returned' ? t('Resubmit') : t('Submit')}</Button>}
                    </div>
                </div>
            )}
            {steps.map(step => (
                <div key={step.id} className={compact ? 'flex flex-1 gap-2' : 'space-y-2'}>
                    {!compact && <p className="text-sm font-medium">{t('Your step')}: {name(step.name_en, step.name_ar)}</p>}
                    <div className={compact ? 'flex flex-1 gap-2' : 'flex flex-wrap gap-2'}>
                        <Button type="button" className={`h-11 ${compact ? 'flex-1' : ''}`} disabled={busy} onClick={() => { setErrors({}); setDialog({ kind: 'approve', step }); }}><Check className="me-2 h-4 w-4" />{t('Approve')}</Button>
                        <Button type="button" variant="outline" className={`h-11 ${compact ? 'flex-1' : ''}`} disabled={busy} onClick={() => { setErrors({}); setDialog({ kind: 'return', step }); }}><CornerUpLeft className="me-2 h-4 w-4 rtl:rotate-180" />{t('Return')}</Button>
                        <Button type="button" variant="outline" className={`h-11 text-destructive hover:text-destructive ${compact ? 'flex-1' : ''}`} disabled={busy} onClick={() => { setErrors({}); setDialog({ kind: 'reject', step }); }}><X className="me-2 h-4 w-4" />{t('Reject')}</Button>
                    </div>
                </div>
            ))}
        </div>
    );

    const cancelButton = viewer.can_cancel ? (
        <Button type="button" variant="outline" className="h-11 text-destructive hover:text-destructive" disabled={busy} onClick={() => { setErrors({}); setDialog({ kind: 'cancel' }); }}>{t('Cancel form')}</Button>
    ) : null;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Forms'), url: route('hra.forms.index') }, { label: form.number }]}
            pageTitle={form.number}
            pageActions={
                <div className="flex flex-wrap justify-end gap-2">
                    {viewer.can_print && <Button size="sm" variant="outline" asChild><Link href={route('hra.forms.print', form.id)}><Printer className="me-1.5 h-4 w-4" />{t('Print')}</Link></Button>}
                    {viewer.can_print && <Button size="sm" variant="outline" asChild><Link href={route('hra.forms.print', { form: form.id, blank: 1 })}>{t('Blank print')}</Link></Button>}
                    {viewer.can_download && <Button size="sm" variant="outline" asChild><a href={route('hra.forms.pdf', form.id)}><FileDown className="me-1.5 h-4 w-4" />{t('Download PDF')}</a></Button>}
                </div>
            }
        >
            <Head title={form.number} />
            <div className={`mx-auto max-w-[1600px] space-y-5 ${hasActions ? 'pb-28 lg:pb-8' : 'pb-8'}`}>
                {errors.form && <Notice tone="rose">{errors.form}</Notice>}
                {form.status === 'returned' && (
                    <Notice tone="blue">
                        <p className="font-medium">{t('This form was returned for changes.')}</p>
                        {lastReturn?.comment && <p className="mt-1 whitespace-pre-wrap break-words">{lastReturn.comment}</p>}
                    </Notice>
                )}
                {form.status === 'rejected' && <Notice tone="rose">{t('This form was rejected.')}</Notice>}
                {form.cancelled_reason && <Notice tone="rose">{t('Cancelled')}: {form.cancelled_reason}</Notice>}

                <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="min-w-0 space-y-5">
                        <section className="rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 sm:p-5">
                            <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="text-lg font-semibold"><bdi dir="ltr">{form.number}</bdi></p>
                                    <p className="mt-0.5 text-sm"><BiPair en={form.template.name_en} ar={form.template.name_ar} /></p>
                                </div>
                                <FormStatusPill status={form.status} />
                            </div>
                            <dl className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))] xl:grid-cols-[repeat(4,minmax(0,1fr))]">
                                <Info label={t('Employee')}>{form.employee.employee_no ? `${form.employee.employee_no} - ` : ''}{form.employee.name}</Info>
                                <Info label={t('Requested by')}>{form.requested_by_name}</Info>
                                <Info label={t('Submitted')}><DateText value={form.submitted_at} /></Info>
                                <Info label={t('Finished')}><DateText value={form.final_at} /></Info>
                                <Info label={t('Approval round')}><bdi>{form.round}</bdi></Info>
                                {form.leave_url && <Info label={t('Leave request')}><Link href={form.leave_url} className="inline-flex items-center gap-1 font-medium text-primary hover:underline">{t('Open leave request')}<ExternalLink className="h-3.5 w-3.5" /></Link></Info>}
                            </dl>
                            <div className="mt-4">
                                <FormatBox format={{ format_no: version.format_no, issue_date: version.issue_date, revision: version.revision, revision_date: version.revision_date, is_placeholder: version.format_is_placeholder }} />
                            </div>
                        </section>

                        <SchemaForm
                            schema={schema}
                            values={edits}
                            ctx={ctx}
                            signatures={signatures}
                            editableSections={viewer.editable_sections}
                            lockedSections={locked_sections}
                            errors={errors}
                            onChange={(key, values) => setEdits(prev => ({ ...prev, [key]: values }))}
                        />
                    </div>

                    <aside className="min-w-0 space-y-4 lg:sticky lg:top-4 lg:self-start">
                        {hasActions && (
                            <Section title={t('Your actions')}>
                                <div className="hidden lg:block">{actionButtons(false)}</div>
                                <p className="text-sm text-muted-foreground lg:hidden">{t('Use the buttons at the bottom of the screen.')}</p>
                            </Section>
                        )}

                        <Section
                            title={t('Approval progress')}
                            actions={timeline ? <Button type="button" variant="ghost" size="sm" className="h-9" onClick={() => setTimelineOpen(true)}><History className="me-1.5 h-4 w-4" />{t('Timeline')}</Button> : undefined}
                        >
                            {!latestRound && <p className="text-sm text-muted-foreground">{t('The form has not been submitted yet.')}</p>}
                            {latestRound && (
                                <ol className="space-y-2.5">
                                    {latestRound.steps.map(step => (
                                        <li key={step.id} className="min-w-0 space-y-1 rounded-xl border p-2.5 text-sm">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <p className="min-w-0 break-words font-medium">{name(step.name_en, step.name_ar)}</p>
                                                <StepStatusPill status={step.status} />
                                            </div>
                                            {step.status === 'pending' && step.assignees.length > 0 && <p className="text-xs text-muted-foreground">{t('Assigned to')}: {step.assignees.map(a => a.name ?? '-').join(', ')}</p>}
                                            {step.acted_by && <p className="text-xs text-muted-foreground">{step.acted_by.name}{step.on_behalf_of ? ` (${t('on behalf of')} ${step.on_behalf_of.name ?? '-'})` : ''} - <Stamp value={step.acted_at} /></p>}
                                            {step.comment && <p className="whitespace-pre-wrap break-words rounded-lg bg-slate-50 p-2 text-xs dark:bg-white/5">{step.comment}</p>}
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Section>

                        {(attachments.length > 0 || viewer.can_attach) && (
                            <Section title={t('Attachments')}>
                                {attachments.length === 0 && <p className="mb-3 text-sm text-muted-foreground">{t('No files attached.')}</p>}
                                {attachments.length > 0 && (
                                    <ul className="mb-3 divide-y rounded-xl border">
                                        {attachments.map(a => (
                                            <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 p-2.5 text-sm">
                                                <div className="min-w-0">
                                                    <p className="flex items-center gap-1.5 break-all font-medium"><Paperclip className="h-3.5 w-3.5 shrink-0" />{a.original_name}</p>
                                                    <p className="text-xs text-muted-foreground">{sectionLabel[a.section] ?? a.section} - <bdi dir="ltr">{Math.max(1, Math.round(a.size / 1024))} KB</bdi>{a.uploaded_at ? <> - <Stamp value={a.uploaded_at} /></> : null}</p>
                                                </div>
                                                {a.can_download
                                                    ? <Button variant="outline" size="sm" className="h-10" asChild><a href={route('hra.forms.attachment', [form.id, a.id])}><Download className="me-1.5 h-4 w-4" />{t('Download')}</a></Button>
                                                    : <span className="text-xs text-muted-foreground">{t('Only HR can open it.')}</span>}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {viewer.can_attach && (
                                    <div className="space-y-2.5">
                                        {viewer.can_attach_certificate && viewer.can_attach_scan && (
                                            <div className="space-y-1.5">
                                                <Label>{t('Type')}</Label>
                                                <select className={`${selectClass} h-11`} value={attachSection} onChange={e => setAttachSection(e.target.value)}>
                                                    <option value="medical_certificate">{sectionLabel.medical_certificate}</option>
                                                    <option value="scan">{sectionLabel.scan}</option>
                                                </select>
                                            </div>
                                        )}
                                        <div className="space-y-1.5">
                                            <Label htmlFor="attach-file">{t('File')}</Label>
                                            <Input id="attach-file" type="file" className="h-11" accept=".pdf,.jpg,.jpeg,.png" onChange={e => pickFile(e.target.files?.[0] ?? null)} />
                                            <p className="text-xs text-muted-foreground">{t('PDF or image, 5 MB at most.')}</p>
                                            <InputError message={fileProblem ?? errors.file ?? errors.attachments ?? errors.section} />
                                        </div>
                                        <Button type="button" variant="outline" className="h-11" disabled={!file || Boolean(fileProblem) || busy} onClick={upload}><Paperclip className="me-2 h-4 w-4" />{t('Attach file')}</Button>
                                    </div>
                                )}
                            </Section>
                        )}

                        {cancelButton}
                    </aside>
                </div>
            </div>

            {hasActions && (
                <div className="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 p-3 shadow-[0_-4px_12px_rgba(0,0,0,0.06)] backdrop-blur lg:hidden" role="region" aria-label={t('Your actions')}>
                    {actionButtons(true)}
                </div>
            )}

            <Dialog open={dialog !== null} onOpenChange={open => !open && closeDialog()}>
                <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{dialogTitle}</DialogTitle>
                        <DialogDescription>{dialogHint}</DialogDescription>
                    </DialogHeader>
                    {dialog && (
                        <div className="space-y-4">
                            {(dialog.kind === 'approve' || dialog.kind === 'reject' || dialog.kind === 'return') && (
                                <p className="text-sm font-medium">{name(dialog.step.name_en, dialog.step.name_ar)}</p>
                            )}
                            {(dialog.kind !== 'submit') && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="dlg-comment" required={needsComment}>{dialog.kind === 'cancel' ? t('Reason') : t('Comment')}</Label>
                                    <Textarea id="dlg-comment" rows={3} maxLength={2000} value={comment} onChange={e => setComment(e.target.value)} />
                                    <InputError message={errors.comment ?? errors.reason} />
                                </div>
                            )}
                            {dialog.kind === 'approve' && errors.override_reason !== undefined && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="dlg-override" required>{t('Reason for approving anyway')}</Label>
                                    <Textarea id="dlg-override" rows={2} value={override} onChange={e => setOverride(e.target.value)} />
                                    <InputError message={errors.override_reason} />
                                </div>
                            )}
                            {needsSignature && (
                                <div className="space-y-1.5">
                                    <Label required>{t('Your signature')}</Label>
                                    <SignaturePad value={sig} onChange={setSig} hasStored={viewer.has_stored_signature} error={errors.signature_data ?? errors.use_stored_signature} />
                                </div>
                            )}
                        </div>
                    )}
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button type="button" variant="outline" className="h-11" onClick={closeDialog}>{t('Close')}</Button>
                        <Button type="button" className="h-11" variant={dialog?.kind === 'reject' || dialog?.kind === 'cancel' ? 'destructive' : 'default'} disabled={!canConfirm} onClick={confirm}>
                            {busy ? t('Saving...') : confirmLabel}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <TimelineDialog requestId={timelineOpen && timeline ? timeline.request.id : null} onClose={() => setTimelineOpen(false)} />
        </AuthenticatedLayout>
    );
}
