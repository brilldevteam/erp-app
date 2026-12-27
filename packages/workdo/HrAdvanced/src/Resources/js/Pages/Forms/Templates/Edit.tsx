import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Lock, Plus, Printer, Save, Send, Trash2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field } from '../../../Components/hra-kit';
import { Notice, Section } from '../../../Components/leave-kit';
import { Stamp } from '../../../Components/approval-kit';
import { BiPair } from '../../../Components/form-kit';

interface Person { en: string; ar: string }
interface VersionPayload {
    id: number; revision: number; status: 'draft' | 'published'; format_no: string | null; issue_date: string | null; revision_date: string | null;
    format_is_placeholder: boolean; conditions_en: string | null; conditions_ar: string | null; distribution: { to: Person[]; cc: Person[] };
    schema: { sections: Array<{
        key: string; type: string; title_en: string; title_ar: string;
        fields: Array<{ key: string; label_en: string; label_ar: string; type: string; source?: string }>;
        items?: Array<{ key: string; label_en: string; label_ar: string }>;
    }> };
    published_at: string | null;
}

interface Props {
    template: { id: number; code: string; name_en: string; name_ar: string | null; number_prefix: string; chain_code: string };
    current: VersionPayload | null;
    draft: VersionPayload | null;
    revisions: Array<{ id: number; revision: number; status: string; format_no: string | null; published_at: string | null }>;
    protected_items: Record<string, string[]> | never[];
    [key: string]: unknown;
}

interface EditItem { key?: string; label_en: string; label_ar: string }
interface EditSection {
    key: string; type: string; title_en: string; title_ar: string;
    fields: Array<{ key: string; label_en: string; label_ar: string; type: string; source?: string }>;
    items: EditItem[] | null;
}
interface EditState {
    format_no: string; issue_date: string; revision_date: string; format_confirmed: boolean; conditions_en: string; conditions_ar: string;
    distribution: { to: Person[]; cc: Person[] }; sections: EditSection[];
}

const fromVersion = (v: VersionPayload | null): EditState => ({
    format_no: v?.format_no ?? '', issue_date: v?.issue_date ?? '', revision_date: v?.revision_date ?? '',
    format_confirmed: v ? !v.format_is_placeholder : false,
    conditions_en: v?.conditions_en ?? '', conditions_ar: v?.conditions_ar ?? '',
    distribution: { to: v?.distribution?.to ?? [], cc: v?.distribution?.cc ?? [] },
    sections: (v?.schema.sections ?? []).map(s => ({
        key: s.key, type: s.type, title_en: s.title_en, title_ar: s.title_ar,
        fields: s.fields.map(f => ({ key: f.key, label_en: f.label_en, label_ar: f.label_ar, type: f.type, source: f.source })),
        items: s.items ? s.items.map(i => ({ key: i.key, label_en: i.label_en, label_ar: i.label_ar })) : null,
    })),
});

function PeopleList({ title, rows, onChange }: { title: string; rows: Person[]; onChange: (rows: Person[]) => void }) {
    const { t } = useTranslation();
    const set = (i: number, patch: Partial<Person>) => onChange(rows.map((r, idx) => (idx === i ? { ...r, ...patch } : r)));
    return (
        <div className="space-y-2">
            <div className="flex items-center justify-between gap-2">
                <Label>{title}</Label>
                <Button type="button" variant="outline" size="sm" className="h-10" onClick={() => onChange([...rows, { en: '', ar: '' }])}><Plus className="me-1.5 h-4 w-4" />{t('Add')}</Button>
            </div>
            {rows.length === 0 && <p className="text-sm text-muted-foreground">{t('Nobody listed.')}</p>}
            {rows.map((row, i) => (
                <div key={i} className="grid grid-cols-[minmax(0,1fr)_auto] gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                    <Input className="h-11" dir="ltr" placeholder={t('Name in English')} aria-label={t('Name in English')} value={row.en} onChange={e => set(i, { en: e.target.value })} />
                    <Input className="col-start-1 row-start-2 h-11 sm:col-start-auto sm:row-start-auto" dir="rtl" placeholder={t('Name in Arabic')} aria-label={t('Name in Arabic')} value={row.ar} onChange={e => set(i, { ar: e.target.value })} />
                    <Button type="button" variant="ghost" size="icon" className="h-11 w-11 text-destructive hover:text-destructive" title={t('Remove')} aria-label={t('Remove')} onClick={() => onChange(rows.filter((_, idx) => idx !== i))}><Trash2 className="h-4 w-4" /></Button>
                </div>
            ))}
        </div>
    );
}

function LabelPair({ en, ar, onEn, onAr, label }: { en: string; ar: string; onEn: (v: string) => void; onAr: (v: string) => void; label?: string }) {
    const { t } = useTranslation();
    return (
        <div className="grid gap-2 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
            <Input className="h-11" dir="ltr" maxLength={255} aria-label={`${label ?? t('Label')} (${t('English')})`} placeholder={t('English')} value={en} onChange={e => onEn(e.target.value)} />
            <Input className="h-11" dir="rtl" maxLength={255} aria-label={`${label ?? t('Label')} (${t('Arabic')})`} placeholder={t('Arabic')} value={ar} onChange={e => onAr(e.target.value)} />
        </div>
    );
}

export default function Edit() {
    const { t } = useTranslation();
    const { template, current, draft, revisions, protected_items } = usePage<Props>().props;
    const protectedMap: Record<string, string[]> = Array.isArray(protected_items) ? {} : protected_items;
    const working = draft ?? current;
    const initial = fromVersion(working);
    const initialKey = JSON.stringify(initial);
    const [form, setForm] = useState<EditState>(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [confirmPublish, setConfirmPublish] = useState(false);
    useFlashMessages();

    useEffect(() => { setForm(JSON.parse(initialKey) as EditState); }, [initialKey]);
    const dirty = JSON.stringify(form) !== initialKey;

    const patch = (p: Partial<EditState>) => setForm(f => ({ ...f, ...p }));
    const patchSection = (i: number, p: Partial<EditSection>) => setForm(f => ({ ...f, sections: f.sections.map((s, idx) => (idx === i ? { ...s, ...p } : s)) }));
    const patchField = (i: number, fi: number, p: { label_en?: string; label_ar?: string }) =>
        patchSection(i, { fields: form.sections[i].fields.map((f, idx) => (idx === fi ? { ...f, ...p } : f)) });
    const patchItems = (i: number, items: EditItem[]) => patchSection(i, { items });

    const save = () => {
        setBusy(true);
        setErrors({});
        router.put(route('hra.forms.templates.update', template.id), {
            format_no: form.format_no.trim() || null,
            issue_date: form.issue_date || null,
            revision_date: form.revision_date || null,
            format_confirmed: form.format_confirmed,
            conditions_en: form.conditions_en,
            conditions_ar: form.conditions_ar,
            distribution: {
                to: form.distribution.to.filter(p => p.en.trim() || p.ar.trim()),
                cc: form.distribution.cc.filter(p => p.en.trim() || p.ar.trim()),
            },
            sections: form.sections.map(s => ({
                key: s.key, title_en: s.title_en, title_ar: s.title_ar,
                fields: s.fields.map(f => ({ key: f.key, label_en: f.label_en, label_ar: f.label_ar })),
                ...(s.items ? { items: s.items.map(i => ({ ...(i.key ? { key: i.key } : {}), label_en: i.label_en, label_ar: i.label_ar })) } : {}),
            })),
        } as never, {
            preserveScroll: true,
            onError: errs => setErrors(errs as Record<string, string>),
            onFinish: () => setBusy(false),
        });
    };

    const publish = () => {
        setConfirmPublish(false);
        setBusy(true);
        router.post(route('hra.forms.templates.publish', template.id), {}, {
            preserveScroll: true,
            onError: errs => setErrors(errs as Record<string, string>),
            onFinish: () => setBusy(false),
        });
    };

    const known = (key: string) => key === 'label' || key === 'format_no' || /^sections\.\d+\.items$/.test(key);
    const otherErrors = Object.entries(errors).filter(([key]) => !known(key));
    const canPublish = Boolean(draft) && !dirty && !busy;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Forms'), url: route('hra.forms.index') }, { label: t('Form templates'), url: route('hra.forms.templates.index') }, { label: template.name_en }]}
            pageTitle={template.name_en}
            pageActions={
                <div className="flex flex-wrap justify-end gap-2">
                    <Button size="sm" variant="outline" asChild><a href={route('hra.forms.blank.print', template.code)} target="_blank" rel="noopener"><Printer className="me-1.5 h-4 w-4" />{t('Blank print')}</a></Button>
                </div>
            }
        >
            <Head title={template.name_en} />
            <div className="mx-auto grid max-w-[1600px] gap-5 pb-28 lg:grid-cols-[minmax(0,1fr)_340px] lg:pb-8">
                <div className="min-w-0 space-y-5">
                    {!draft && <Notice tone="blue">{t('You are editing a copy of the published revision. Nothing changes for staff until you save a draft and publish it.')}</Notice>}
                    {draft && <Notice tone="blue">{t('This is a draft revision. Forms use it only after you publish it.')}</Notice>}
                    {otherErrors.length > 0 && <Notice tone="rose"><ul className="space-y-0.5">{otherErrors.map(([key, message]) => <li key={key}>{message}</li>)}</ul></Notice>}
                    {errors.label && <Notice tone="rose">{errors.label}</Notice>}

                    <Section title={t('Format box')}>
                        <div className="grid gap-4 sm:grid-cols-[repeat(3,minmax(0,1fr))]">
                            <Field label={t('Format no.')} required error={errors.format_no}>
                                <Input className="h-11" dir="ltr" maxLength={40} value={form.format_no} onChange={e => patch({ format_no: e.target.value })} />
                            </Field>
                            <Field label={t('Issue date')}>
                                <Input className="h-11 text-start" dir="ltr" type="date" value={form.issue_date} onChange={e => patch({ issue_date: e.target.value })} />
                            </Field>
                            <Field label={t('Revision date')}>
                                <Input className="h-11 text-start" dir="ltr" type="date" value={form.revision_date} onChange={e => patch({ revision_date: e.target.value })} />
                            </Field>
                        </div>
                        <div className="mt-4 flex items-start gap-1">
                            <span className="flex h-11 w-11 shrink-0 items-center justify-center"><Checkbox id="confirmed" className="h-5 w-5" checked={form.format_confirmed} onCheckedChange={v => patch({ format_confirmed: Boolean(v) })} /></span>
                            <Label htmlFor="confirmed" className="cursor-pointer pt-3.5 leading-snug">{t('HR has confirmed the format number and dates')}</Label>
                        </div>
                        {!form.format_confirmed && <p className="mt-1 text-xs text-amber-700 dark:text-amber-300">{t('Until this is ticked the format box is shown as a placeholder.')}</p>}
                    </Section>

                    {form.sections.map((section, i) => {
                        const locked = protectedMap[section.key] ?? [];
                        return (
                            <section key={section.key} className="rounded-2xl border bg-background shadow-sm shadow-slate-200/30">
                                <details open={section.type !== 'lookup' && section.type !== 'result'} className="group">
                                    <summary className="flex min-h-12 cursor-pointer items-center justify-between gap-2 px-4 py-3 text-sm font-semibold sm:px-5">
                                        <span className="min-w-0 flex-1"><BiPair en={form.sections[i].title_en} ar={form.sections[i].title_ar} /></span>
                                        <Pill tone="slate">{section.type}</Pill>
                                    </summary>
                                    <div className="space-y-5 border-t p-4 sm:p-5">
                                        <div className="space-y-1.5">
                                            <Label>{t('Section title')}</Label>
                                            <LabelPair en={section.title_en} ar={section.title_ar} onEn={v => patchSection(i, { title_en: v })} onAr={v => patchSection(i, { title_ar: v })} label={t('Section title')} />
                                        </div>

                                        {section.fields.length > 0 && (
                                            <div className="space-y-3">
                                                <p className="text-sm font-medium">{t('Fields')}</p>
                                                {section.fields.map((f, fi) => (
                                                    <div key={f.key} className="space-y-1.5">
                                                        <p className="text-xs text-muted-foreground"><bdi dir="ltr">{f.key}</bdi> - {f.type}</p>
                                                        <LabelPair en={f.label_en} ar={f.label_ar} onEn={v => patchField(i, fi, { label_en: v })} onAr={v => patchField(i, fi, { label_ar: v })} label={f.key} />
                                                    </div>
                                                ))}
                                            </div>
                                        )}

                                        {section.items && (
                                            <div className="space-y-3">
                                                <div className="flex items-center justify-between gap-2">
                                                    <p className="text-sm font-medium">{t('Checklist items')}</p>
                                                    <Button type="button" variant="outline" size="sm" className="h-10" onClick={() => patchItems(i, [...(section.items ?? []), { label_en: '', label_ar: '' }])}><Plus className="me-1.5 h-4 w-4" />{t('Add item')}</Button>
                                                </div>
                                                {section.items.map((item, ii) => {
                                                    const isProtected = Boolean(item.key && locked.includes(item.key));
                                                    return (
                                                        <div key={item.key ?? `new-${ii}`} className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-2">
                                                            <LabelPair en={item.label_en} ar={item.label_ar} label={t('Item')}
                                                                onEn={v => patchItems(i, (section.items ?? []).map((x, idx) => (idx === ii ? { ...x, label_en: v } : x)))}
                                                                onAr={v => patchItems(i, (section.items ?? []).map((x, idx) => (idx === ii ? { ...x, label_ar: v } : x)))} />
                                                            {isProtected ? (
                                                                <span className="flex h-11 w-11 items-center justify-center text-muted-foreground" title={t('This item is used by the system and cannot be removed.')}><Lock className="h-4 w-4" /><span className="sr-only">{t('This item is used by the system and cannot be removed.')}</span></span>
                                                            ) : (
                                                                <Button type="button" variant="ghost" size="icon" className="h-11 w-11 text-destructive hover:text-destructive" title={t('Remove')} aria-label={t('Remove')}
                                                                    onClick={() => patchItems(i, (section.items ?? []).filter((_, idx) => idx !== ii))}><Trash2 className="h-4 w-4" /></Button>
                                                            )}
                                                        </div>
                                                    );
                                                })}
                                                <InputError message={errors[`sections.${i}.items`]} />
                                            </div>
                                        )}
                                    </div>
                                </details>
                            </section>
                        );
                    })}

                    <Section title={t('Conditions (back page)')}>
                        <div className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                            <Field label={t('Conditions in English')}>
                                <Textarea dir="ltr" rows={8} value={form.conditions_en} onChange={e => patch({ conditions_en: e.target.value })} />
                            </Field>
                            <Field label={t('Conditions in Arabic')}>
                                <Textarea dir="rtl" rows={8} value={form.conditions_ar} onChange={e => patch({ conditions_ar: e.target.value })} />
                            </Field>
                        </div>
                    </Section>

                    <Section title={t('Distribution list')}>
                        <div className="space-y-5">
                            <PeopleList title={t('Distribution to')} rows={form.distribution.to} onChange={rows => patch({ distribution: { ...form.distribution, to: rows } })} />
                            <PeopleList title={t('Copy to')} rows={form.distribution.cc} onChange={rows => patch({ distribution: { ...form.distribution, cc: rows } })} />
                        </div>
                    </Section>
                </div>

                <aside className="min-w-0 space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Section title={t('Form')}>
                        <dl className="space-y-2 text-sm">
                            <div className="flex justify-between gap-3"><dt className="text-muted-foreground">{t('Code')}</dt><dd><bdi dir="ltr">{template.code}</bdi></dd></div>
                            <div className="flex justify-between gap-3"><dt className="text-muted-foreground">{t('Prefix')}</dt><dd><bdi dir="ltr">{template.number_prefix}</bdi></dd></div>
                            <div className="flex justify-between gap-3"><dt className="text-muted-foreground">{t('Approval chain')}</dt><dd><bdi dir="ltr">{template.chain_code}</bdi></dd></div>
                        </dl>
                        <p className="mt-3 text-xs text-muted-foreground">{t('Fields, field types and sections are fixed because they drive posting and the approval steps. Labels, items and the format box can be changed.')}</p>
                    </Section>

                    <Section title={t('Revisions')}>
                        <ul className="space-y-2">
                            {revisions.map(r => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border p-2.5 text-sm">
                                    <div className="min-w-0">
                                        <p className="font-medium">{t('Revision')} <bdi dir="ltr">{r.revision}</bdi>{r.format_no ? <span className="font-normal text-muted-foreground"> - <bdi dir="ltr">{r.format_no}</bdi></span> : null}</p>
                                        {r.published_at && <p className="text-xs text-muted-foreground"><Stamp value={r.published_at} /></p>}
                                    </div>
                                    <Pill tone={r.status === 'published' ? 'emerald' : 'blue'}>{r.status === 'published' ? t('Published') : t('Draft')}</Pill>
                                </li>
                            ))}
                        </ul>
                    </Section>

                    <div className="hidden space-y-2 lg:block">
                        <Button type="button" className="h-11 w-full" disabled={busy || !dirty} onClick={save}><Save className="me-2 h-4 w-4" />{t('Save draft')}</Button>
                        <Button type="button" variant="outline" className="h-11 w-full" disabled={!canPublish} onClick={() => setConfirmPublish(true)}><Send className="me-2 h-4 w-4" />{t('Publish')}</Button>
                        {dirty && draft && <p className="text-xs text-muted-foreground">{t('Save the draft before publishing.')}</p>}
                        {!draft && <p className="text-xs text-muted-foreground">{t('Save a draft first, then publish it.')}</p>}
                        <Button type="button" variant="ghost" className="h-11 w-full" asChild><Link href={route('hra.forms.templates.index')}>{t('Back to templates')}</Link></Button>
                    </div>
                </aside>
            </div>

            <div className="fixed inset-x-0 bottom-0 z-30 flex gap-2 border-t bg-background/95 p-3 shadow-[0_-4px_12px_rgba(0,0,0,0.06)] backdrop-blur lg:hidden">
                <Button type="button" className="h-11 flex-1" disabled={busy || !dirty} onClick={save}><Save className="me-2 h-4 w-4" />{t('Save draft')}</Button>
                <Button type="button" variant="outline" className="h-11 flex-1" disabled={!canPublish} onClick={() => setConfirmPublish(true)}><Send className="me-2 h-4 w-4" />{t('Publish')}</Button>
            </div>

            <ConfirmationDialog
                open={confirmPublish}
                onOpenChange={setConfirmPublish}
                title={t('Publish this revision?')}
                message={t('New forms will use this revision. Forms already created keep the revision they were made with, and signed forms never change.')}
                confirmText={t('Publish')}
                onConfirm={publish}
            />
        </AuthenticatedLayout>
    );
}
