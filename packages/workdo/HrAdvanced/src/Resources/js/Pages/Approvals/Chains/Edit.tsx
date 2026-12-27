import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, ArrowDown, ArrowLeft, ArrowUp, Pencil, Plus, Trash2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import InputError from '@/components/ui/input-error';
import { Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, selectClass, useLocalName } from '../../../Components/hra-kit';
import { Notice } from '../../../Components/leave-kit';
import { ApprovalNav, SectionCard } from '../../../Components/approval-kit';
import type { ChainRow } from './Index';

interface Condition { field: string; operator: string; setting?: string | null; value?: number | string | null }

interface StepRow {
    id: number;
    position: number;
    name_en: string;
    name_ar: string | null;
    kind: string;
    form_section: string | null;
    approver_type: string;
    role_id: number | null;
    role_label: string | null;
    user_id: number | null;
    user_name: string | null;
    condition: Condition | null;
    escalation_user_id: number | null;
    escalation_user_name: string | null;
    is_placeholder: boolean;
}

interface Options {
    roles: Array<{ id: number; name: string; label: string }>;
    users: Array<{ id: number; name: string }>;
    kinds: string[];
    approver_types: string[];
    operators: string[];
    condition_fields: string[];
    condition_settings: Array<{ key: string; value: string | null; is_confirmed: boolean }>;
}

interface Props {
    chain: ChainRow;
    steps: StepRow[];
    options: Options;
    permissions: { manage: boolean };
    errors?: Record<string, string>;
    [key: string]: unknown;
}

function useLabels() {
    const { t } = useTranslation();
    return {
        kind: { approve: t('Approval'), checklist: t('Checklist') } as Record<string, string>,
        approver: {
            role: t('A role'), direct_superior: t('Direct superior'), department_head: t('Department head'), fixed_user: t('A fixed person'),
        } as Record<string, string>,
        field: { days: t('Leave days'), amount: t('Amount') } as Record<string, string>,
        setting: {
            approval_gm_leave_days: t('General manager leave days limit'),
            approval_gm_loan_amount: t('General manager loan amount limit'),
        } as Record<string, string>,
    };
}

const toStr = (v: unknown) => (v === null || v === undefined ? '' : String(v));

function StepForm({ chain, step, options, nextPosition, onDone }: { chain: ChainRow; step: StepRow | null; options: Options; nextPosition: number; onDone: () => void }) {
    const { t } = useTranslation();
    const labels = useLabels();
    const cond = step?.condition ?? null;
    const { data, setData, post, put, processing, errors, transform } = useForm({
        name_en: step?.name_en ?? '',
        name_ar: step?.name_ar ?? '',
        kind: step?.kind ?? 'approve',
        form_section: step?.form_section ?? '',
        approver_type: step?.approver_type ?? 'role',
        role_id: toStr(step?.role_id),
        user_id: toStr(step?.user_id),
        escalation_user_id: toStr(step?.escalation_user_id),
        position: step ? String(step.position) : '',
        cond_on: Boolean(cond),
        cond_field: cond?.field ?? options.condition_fields[0] ?? 'days',
        cond_operator: cond?.operator ?? '>',
        cond_source: cond && !cond.setting && cond.value !== undefined && cond.value !== null ? 'value' : 'setting',
        cond_setting: cond?.setting ?? options.condition_settings[0]?.key ?? '',
        cond_value: toStr(cond?.value),
    });
    const err = errors as Record<string, string | undefined>;

    transform(d => ({
        name_en: d.name_en,
        name_ar: d.name_ar || null,
        kind: d.kind,
        form_section: d.form_section || null,
        approver_type: d.approver_type,
        role_id: d.approver_type === 'role' && d.role_id ? Number(d.role_id) : null,
        user_id: d.approver_type === 'fixed_user' && d.user_id ? Number(d.user_id) : null,
        escalation_user_id: d.escalation_user_id ? Number(d.escalation_user_id) : null,
        position: d.position ? Number(d.position) : null,
        condition: d.cond_on
            ? (d.cond_source === 'setting'
                ? { field: d.cond_field, operator: d.cond_operator, setting: d.cond_setting }
                : { field: d.cond_field, operator: d.cond_operator, value: d.cond_value === '' ? null : Number(d.cond_value) })
            : null,
    }));

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onDone };
        if (step) put(route('hra.approvals.chains.steps.update', [chain.id, step.id]), opts);
        else post(route('hra.approvals.chains.steps.store', chain.id), opts);
    };
    const settingInfo = options.condition_settings.find(s => s.key === data.cond_setting);

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader><DialogTitle>{step ? t('Edit step') : t('Add step')}</DialogTitle></DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                    <Field label={t('Step name (English)')} required error={err.name_en}><Input value={data.name_en} maxLength={120} onChange={e => setData('name_en', e.target.value)} /></Field>
                    <Field label={t('Step name (Arabic)')} error={err.name_ar}><Input dir="rtl" value={data.name_ar} maxLength={120} onChange={e => setData('name_ar', e.target.value)} /></Field>
                    <Field label={t('Step type')} required error={err.kind} hint={data.kind === 'checklist' ? t('A checklist step is ticked and signed by its owner and usually runs together with other checklist steps.') : undefined}>
                        <select className={selectClass} value={data.kind} onChange={e => setData('kind', e.target.value)}>
                            {options.kinds.map(k => <option key={k} value={k}>{labels.kind[k] ?? k}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Form section')} error={err.form_section} hint={t('The part of the form this step fills in and signs. Lowercase letters, numbers and underscores.')}>
                        <Input dir="ltr" value={data.form_section} maxLength={40} onChange={e => setData('form_section', e.target.value)} />
                    </Field>
                    <Field label={t('Who approves')} required error={err.approver_type}>
                        <select className={selectClass} value={data.approver_type} onChange={e => setData('approver_type', e.target.value)}>
                            {options.approver_types.map(a => <option key={a} value={a}>{labels.approver[a] ?? a}</option>)}
                        </select>
                    </Field>
                    {data.approver_type === 'role' && (
                        <Field label={t('Role')} error={err.role_id} hint={data.role_id === '' ? t('Approver not set: sent to the company account') : undefined}>
                            <select className={selectClass} value={data.role_id} onChange={e => setData('role_id', e.target.value)}>
                                <option value="">{t('Not set yet')}</option>
                                {options.roles.map(r => <option key={r.id} value={r.id}>{r.label}</option>)}
                            </select>
                        </Field>
                    )}
                    {data.approver_type === 'fixed_user' && (
                        <Field label={t('Person')} error={err.user_id} hint={data.user_id === '' ? t('Approver not set: sent to the company account') : undefined}>
                            <select className={selectClass} value={data.user_id} onChange={e => setData('user_id', e.target.value)}>
                                <option value="">{t('Not set yet')}</option>
                                {options.users.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
                            </select>
                        </Field>
                    )}
                    {data.approver_type === 'direct_superior' && <p className="self-end pb-2 text-xs text-muted-foreground">{t("Taken from the employee's profile. If none is set, the request goes to the company account.")}</p>}
                    {data.approver_type === 'department_head' && <p className="self-end pb-2 text-xs text-muted-foreground">{t('Taken from the department heads in the approval settings.')}</p>}
                    <Field label={t('Escalate to')} error={err.escalation_user_id} hint={t('Empty uses the default escalation person from the settings.')}>
                        <select className={selectClass} value={data.escalation_user_id} onChange={e => setData('escalation_user_id', e.target.value)}>
                            <option value="">{t('Default from settings')}</option>
                            {options.users.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Position')} error={err.position} hint={step ? t('Steps with the same position run at the same time.') : `${t('Leave empty to add at the end')} (${nextPosition}). ${t('Steps with the same position run at the same time.')}`}>
                        <Input type="number" min="1" max="100" step="1" value={data.position} onChange={e => setData('position', e.target.value)} />
                    </Field>
                </div>

                <div className="space-y-3 rounded-xl border p-3.5">
                    <div className="flex items-center gap-2">
                        <Switch id="step-cond" checked={data.cond_on} onCheckedChange={v => setData('cond_on', Boolean(v))} />
                        <label htmlFor="step-cond" className="cursor-pointer text-sm font-medium">{t('Only when a condition is met')}</label>
                    </div>
                    {data.cond_on && (
                        <>
                            <p className="text-xs text-muted-foreground">{t('When the condition is not met the step is skipped. If the value is unknown the step is included.')}</p>
                            <div className="grid gap-3 sm:grid-cols-[repeat(3,minmax(0,1fr))]">
                                <Field label={t('Value to check')} required error={err['condition.field']}>
                                    <select className={selectClass} value={data.cond_field} onChange={e => setData('cond_field', e.target.value)}>
                                        {options.condition_fields.map(f => <option key={f} value={f}>{labels.field[f] ?? f}</option>)}
                                    </select>
                                </Field>
                                <Field label={t('Comparison')} required error={err['condition.operator']}>
                                    <select className={selectClass} dir="ltr" value={data.cond_operator} onChange={e => setData('cond_operator', e.target.value)}>
                                        {options.operators.map(o => <option key={o} value={o}>{o}</option>)}
                                    </select>
                                </Field>
                                <Field label={t('Compare with')} required>
                                    <select className={selectClass} value={data.cond_source} onChange={e => setData('cond_source', e.target.value)}>
                                        <option value="setting">{t('A company setting')}</option>
                                        <option value="value">{t('A fixed number')}</option>
                                    </select>
                                </Field>
                            </div>
                            {data.cond_source === 'setting' ? (
                                <Field label={t('Company setting')} required error={err['condition.setting']}
                                    hint={settingInfo ? `${t('Current value')}: ${settingInfo.value ?? '-'}${settingInfo.is_confirmed ? '' : ` (${t('Not confirmed by HR')})`}` : undefined}>
                                    <select className={selectClass} value={data.cond_setting} onChange={e => setData('cond_setting', e.target.value)}>
                                        {options.condition_settings.map(s => <option key={s.key} value={s.key}>{labels.setting[s.key] ?? s.key}</option>)}
                                    </select>
                                </Field>
                            ) : (
                                <Field label={t('Number')} required error={err['condition.value']}>
                                    <Input type="number" step="any" min="0" value={data.cond_value} onChange={e => setData('cond_value', e.target.value)} />
                                </Field>
                            )}
                        </>
                    )}
                </div>
                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Save')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}

export default function Edit() {
    const { t } = useTranslation();
    const { chain, steps, options, errors } = usePage<Props>().props;
    const pageErrors = (errors ?? {}) as Record<string, string | undefined>;
    const name = useLocalName();
    const labels = useLabels();
    const [form, setForm] = useState<{ open: boolean; step: StepRow | null }>({ open: false, step: null });
    const [removing, setRemoving] = useState<StepRow | null>(null);
    useFlashMessages();

    const head = useForm({ name_en: chain.name_en, name_ar: chain.name_ar ?? '', description: chain.description ?? '' });
    const headErr = head.errors as Record<string, string | undefined>;
    const saveHead = (e: React.FormEvent) => {
        e.preventDefault();
        head.transform(d => ({ name_en: d.name_en, name_ar: d.name_ar || null, description: d.description || null }));
        head.put(route('hra.approvals.chains.update', chain.id), { preserveScroll: true });
    };

    const groups: StepRow[][] = [];
    [...steps].sort((a, b) => a.position - b.position || a.id - b.id).forEach(s => {
        const last = groups[groups.length - 1];
        if (last && last[0].position === s.position) last.push(s); else groups.push([s]);
    });
    const nextPosition = groups.length + 1;
    const close = () => setForm({ open: false, step: null });

    const saveOrder = (next: number[][]) => {
        const payload = next.flatMap((ids, index) => ids.map(id => ({ id, position: index + 1 })));
        router.post(route('hra.approvals.chains.steps.reorder', chain.id), { steps: payload }, { preserveScroll: true });
    };
    const move = (step: StepRow, dir: -1 | 1) => {
        const ids = groups.map(g => g.map(s => s.id));
        const gi = ids.findIndex(g => g.includes(step.id));
        const group = ids[gi];
        if (group.length > 1) {
            ids[gi] = group.filter(id => id !== step.id);
            ids.splice(dir === -1 ? gi : gi + 1, 0, [step.id]);
        } else {
            const to = gi + dir;
            if (to < 0 || to >= ids.length) return;
            [ids[gi], ids[to]] = [ids[to], ids[gi]];
        }
        saveOrder(ids);
    };
    const canMove = (step: StepRow, dir: -1 | 1) => {
        const gi = groups.findIndex(g => g.some(s => s.id === step.id));
        return groups[gi].length > 1 || (gi + dir >= 0 && gi + dir < groups.length);
    };
    const remove = () => {
        if (!removing) return;
        router.delete(route('hra.approvals.chains.steps.destroy', [chain.id, removing.id]), { preserveScroll: true, onFinish: () => setRemoving(null) });
    };

    const approverText = (s: StepRow) => {
        if (s.approver_type === 'role') return s.role_label ?? t('Role not set');
        if (s.approver_type === 'fixed_user') return s.user_name ?? t('Person not set');
        return labels.approver[s.approver_type] ?? s.approver_type;
    };
    const conditionText = (c: Condition) => {
        const setting = c.setting ? options.condition_settings.find(x => x.key === c.setting) : null;
        const right = c.setting ? `${labels.setting[c.setting] ?? c.setting}${setting ? ` (${setting.value ?? '-'})` : ''}` : String(c.value ?? '-');
        return `${labels.field[c.field] ?? c.field} ${c.operator} ${right}`;
    };

    const renderStep = (s: StepRow) => (
        <div key={s.id} className="min-w-0 rounded-xl border bg-background p-3.5">
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="break-words font-medium leading-snug">{name(s.name_en, s.name_ar)}</p>
                    <p className="mt-0.5 break-words text-sm text-muted-foreground">{approverText(s)}</p>
                </div>
                <div className="flex shrink-0 items-center">
                    <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg sm:h-8 sm:w-8" title={t('Move up')} aria-label={t('Move up')} disabled={!canMove(s, -1)} onClick={() => move(s, -1)}><ArrowUp className="h-4 w-4" /></Button>
                    <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg sm:h-8 sm:w-8" title={t('Move down')} aria-label={t('Move down')} disabled={!canMove(s, 1)} onClick={() => move(s, 1)}><ArrowDown className="h-4 w-4" /></Button>
                    <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg sm:h-8 sm:w-8" title={t('Edit')} aria-label={t('Edit')} onClick={() => setForm({ open: true, step: s })}><Pencil className="h-4 w-4" /></Button>
                    <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg text-destructive hover:text-destructive sm:h-8 sm:w-8" title={t('Delete')} aria-label={t('Delete')} onClick={() => setRemoving(s)}><Trash2 className="h-4 w-4" /></Button>
                </div>
            </div>
            <div className="mt-2 flex flex-wrap gap-1.5">
                <Pill tone={s.kind === 'checklist' ? 'slate' : 'blue'}>{labels.kind[s.kind] ?? s.kind}</Pill>
                {s.is_placeholder && <Pill tone="amber"><AlertTriangle className="h-3 w-3" />{t('Approver not set')}</Pill>}
                {s.form_section && <Pill tone="slate"><bdi dir="ltr">{s.form_section}</bdi></Pill>}
                {s.condition && <Pill tone="amber">{t('Only if')} <bdi dir="ltr">{conditionText(s.condition)}</bdi></Pill>}
                {s.escalation_user_name && <Pill tone="slate">{t('Escalates to')} {s.escalation_user_name}</Pill>}
            </div>
        </div>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Approval chains'), url: route('hra.approvals.chains.index') }, { label: name(chain.name_en, chain.name_ar) }]}
            pageTitle={name(chain.name_en, chain.name_ar)}
            pageActions={<Button size="sm" onClick={() => setForm({ open: true, step: null })}><Plus className="me-2 h-4 w-4" />{t('Add step')}</Button>}
        >
            <Head title={name(chain.name_en, chain.name_ar)} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <ApprovalNav current="chains" manage />
                <Link href={route('hra.approvals.chains.index')} className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
                    <ArrowLeft className="h-4 w-4 rtl:rotate-180" />{t('All chains')}
                </Link>

                {chain.is_placeholder && (
                    <Notice>
                        <p className="font-medium">{t('Approvers not confirmed')}</p>
                        <p>{t('Choose a role or person for every step marked "Approver not set". Until then those steps are sent to the company account.')}</p>
                    </Notice>
                )}
                {chain.open_requests > 0 && (
                    <Notice tone="blue"><p>{t('Changes do not affect requests that already started. They keep the steps they began with.')}</p></Notice>
                )}

                <SectionCard>
                    <form onSubmit={saveHead} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                            <Field label={t('Chain name (English)')} required error={headErr.name_en}><Input value={head.data.name_en} maxLength={120} onChange={e => head.setData('name_en', e.target.value)} /></Field>
                            <Field label={t('Chain name (Arabic)')} error={headErr.name_ar}><Input dir="rtl" value={head.data.name_ar} maxLength={120} onChange={e => head.setData('name_ar', e.target.value)} /></Field>
                        </div>
                        <Field label={t('Description')} error={headErr.description}><Textarea rows={2} value={head.data.description} onChange={e => head.setData('description', e.target.value)} /></Field>
                        <div className="flex justify-end"><Button type="submit" disabled={head.processing}>{head.processing ? t('Saving...') : t('Save')}</Button></div>
                    </form>
                </SectionCard>

                <section className="space-y-3">
                    <h2 className="text-sm font-semibold">{t('Steps')}</h2>
                    <InputError message={pageErrors.step ?? pageErrors.steps} />
                    {groups.map((group, index) => (
                        <div key={group[0].position} className="flex gap-3">
                            <span className="mt-3.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full border bg-slate-50 text-sm font-semibold tabular-nums dark:bg-white/5"><bdi>{index + 1}</bdi></span>
                            {group.length > 1 ? (
                                <div className="min-w-0 flex-1 space-y-2 rounded-2xl border border-dashed p-2.5">
                                    <p className="text-xs font-medium text-muted-foreground">{t('These steps run at the same time')}</p>
                                    <div className="grid gap-2 lg:grid-cols-[repeat(2,minmax(0,1fr))]">{group.map(renderStep)}</div>
                                </div>
                            ) : <div className="min-w-0 flex-1">{renderStep(group[0])}</div>}
                        </div>
                    ))}
                </section>
            </div>

            <Dialog open={form.open} onOpenChange={open => !open && close()}>
                {form.open && <StepForm key={form.step?.id ?? 'new'} chain={chain} step={form.step} options={options} nextPosition={nextPosition} onDone={close} />}
            </Dialog>
            <ConfirmationDialog
                open={Boolean(removing)}
                onOpenChange={open => !open && setRemoving(null)}
                title={t('Delete step')}
                message={t('Are you sure you want to delete this step?')}
                confirmText={t('Delete')}
                onConfirm={remove}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
