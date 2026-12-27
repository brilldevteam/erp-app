import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import SignatureCanvas from 'react-signature-canvas';
import { useTranslation } from 'react-i18next';
import { Check, Eraser, Lock } from 'lucide-react';
import { Pill } from '@/components/list-kit';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import InputError from '@/components/ui/input-error';
import { selectClass, useLocalName } from './hra-kit';
import { useIsArabic } from './LocalizedName';
import DateText from './DateText';
import { Stamp } from './approval-kit';
import { Info } from './leave-kit';

/* Shared types and widgets for the HR Advanced form pages (Release 3): the schema renderer, signature pad and status labels. */

/* ---------------------------------------------------------------- types */

export interface FormOption { value: string; label_en: string; label_ar: string }

export interface FieldDef {
    key: string;
    label_en: string;
    label_ar: string;
    type: string;
    source?: string;
    required?: boolean;
    options?: FormOption[];
    options_source?: string;
    leave_kinds?: string[];
}

export interface ItemDef { key: string; label_en: string; label_ar: string }

export interface SectionDef {
    key: string;
    title_en: string;
    title_ar: string;
    type: 'lookup' | 'input' | 'checklist' | 'approval' | 'result' | string;
    signed_by: string;
    fields: FieldDef[];
    items?: ItemDef[];
    item_statuses?: FormOption[];
    item_value?: boolean;
}

export interface FormSchemaDef { sections: SectionDef[] }

export interface ItemValue { status: string | null; remarks: string | null; value: number | string | null }
export type SectionValues = Record<string, unknown> & { items?: Record<string, ItemValue> };
export type FormValues = Record<string, SectionValues>
export type LookupMap = Record<string, string | number | null | undefined>;

export interface AirportOpt { id: number; name_en: string; name_ar?: string | null }
export interface EmployeeOpt { id: number; employee_no: string | null; name: string | null }
export interface LeaveOpt { id: number; kind: string; state: string; start_date: string; end_date: string; days: number; label?: string }

export interface FormSignature {
    id: number;
    section: string;
    round: number;
    signer_name: string;
    signer_role: string;
    signed_at: string | null;
    on_behalf_of_name: string | null;
    method: 'drawn' | 'stored';
    image_url: string;
}

export interface FormatInfo { format_no: string | null; issue_date: string | null; revision: number; revision_date: string | null; is_placeholder: boolean }

export interface FormCtx {
    employees: EmployeeOpt[];
    airports: AirportOpt[];
    leaves: LeaveOpt[];
    lookup: LookupMap;
    reasonHidden?: boolean;
}

type Tone = 'blue' | 'emerald' | 'amber' | 'rose' | 'slate';

/* ---------------------------------------------------------------- status */

export function useFormStatusLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        draft: t('Draft'), submitted: t('Submitted'), in_approval: t('In approval'), returned: t('Returned'),
        approved: t('Approved'), rejected: t('Rejected'), cancelled: t('Cancelled'),
    };
}

export const formStatusTone = (status: string): Tone =>
    ({ draft: 'slate', submitted: 'blue', in_approval: 'amber', returned: 'blue', approved: 'emerald', rejected: 'rose', cancelled: 'slate' } as Record<string, Tone>)[status] ?? 'slate';

export function FormStatusPill({ status }: { status: string }) {
    const labels = useFormStatusLabels();
    return <Pill tone={formStatusTone(status)}>{labels[status] ?? status}</Pill>;
}

/* ---------------------------------------------------------------- small helpers */

export const isBlank = (v: unknown): boolean => v === null || v === undefined || v === '';
const dash = <span className="text-slate-400">-</span>;

export const csrfToken = (): string => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

/** Submits a real HTML form (a file comes back, so this is not an Inertia visit). */
export function postNative(url: string, fields: Record<string, string | number | null | undefined>, target = '_blank') {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = url;
    form.target = target;
    form.style.display = 'none';
    const add = (name: string, value: string) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    };
    add('_token', csrfToken());
    Object.entries(fields).forEach(([name, value]) => { if (value !== null && value !== undefined && value !== '') add(name, String(value)); });
    document.body.appendChild(form);
    form.submit();
    window.setTimeout(() => form.remove(), 1000);
}

/** Picks the errors of one section out of the flat server errors (data.request.<field>, data.<field>, data.items.<item>). */
export function sectionErrors(errors: Record<string, string>, sectionKey: string): Record<string, string> {
    const out: Record<string, string> = {};
    const prefix = sectionKey === 'request' ? 'data.request.' : 'data.';
    Object.entries(errors).forEach(([key, message]) => {
        if (!key.startsWith(prefix)) return;
        if (sectionKey !== 'request' && key.startsWith('data.request.')) return;
        out[key.slice(prefix.length)] = message;
    });
    return out;
}

export function useOptionLabel() {
    const isAr = useIsArabic();
    return (o: FormOption) => (isAr && o.label_ar ? o.label_ar : o.label_en || o.label_ar);
}

/* ---------------------------------------------------------------- bilingual text */

function useBilingual(en?: string | null, ar?: string | null) {
    const isAr = useIsArabic();
    const hasBoth = Boolean(en) && Boolean(ar) && en !== ar;
    const first = isAr ? (ar || en) : (en || ar);
    const second = hasBoth ? (isAr ? en : ar) : null;
    return { isAr, first: first ?? '', second };
}

/** English and Arabic text side by side, like the paper forms. The language in use comes first. */
export function BiPair({ en, ar, className = '' }: { en?: string | null; ar?: string | null; className?: string }) {
    const { isAr, first, second } = useBilingual(en, ar);
    return (
        <span className={`flex min-w-0 flex-wrap items-baseline justify-between gap-x-3 ${className}`}>
            <span dir={isAr ? 'rtl' : 'ltr'}>{first}</span>
            {second && <span dir={isAr ? 'ltr' : 'rtl'} className="text-xs font-normal text-muted-foreground">{second}</span>}
        </span>
    );
}

export function BiLabel({ en, ar, required, htmlFor, className = '' }: { en?: string | null; ar?: string | null; required?: boolean; htmlFor?: string; className?: string }) {
    return (
        <Label htmlFor={htmlFor} required={required ?? false} className={`flex items-baseline leading-snug ${className}`}>
            <BiPair en={en} ar={ar} className="flex-1" />
        </Label>
    );
}

/* ---------------------------------------------------------------- inputs */

/** Big tap-friendly choice buttons (one choice). */
export function Segmented({ value, options, onChange, ariaLabel, clearable = false, disabled = false }: {
    value: string; options: Array<[string, string]>; onChange: (value: string) => void; ariaLabel: string; clearable?: boolean; disabled?: boolean;
}) {
    return (
        <div role="radiogroup" aria-label={ariaLabel} className="flex flex-wrap gap-1.5">
            {options.map(([v, text]) => {
                const active = value === v;
                return (
                    <button
                        key={v}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        disabled={disabled}
                        onClick={() => onChange(active && clearable ? '' : v)}
                        className={`min-h-11 min-w-11 rounded-lg border px-3.5 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-50 ${active ? 'border-primary bg-primary text-primary-foreground' : 'bg-background hover:bg-slate-50 dark:hover:bg-white/5'}`}
                    >
                        {text}
                    </button>
                );
            })}
        </div>
    );
}

export function useChoiceLabels() {
    const { t } = useTranslation();
    return {
        yes_no_na: { yes: t('Yes'), no: t('No'), na: t('N/A') } as Record<string, string>,
        returned_status: { returned_yes: t('Returned'), returned_no: t('Not returned'), damaged: t('Damaged'), missing: t('Missing'), na: t('N/A') } as Record<string, string>,
    };
}

function Control({ field, value, onChange, ctx, id, invalid }: {
    field: FieldDef; value: unknown; onChange: (value: unknown) => void; ctx: FormCtx; id: string; invalid: boolean;
}) {
    const { t } = useTranslation();
    const name = useLocalName();
    const optLabel = useOptionLabel();
    const choices = useChoiceLabels();
    const text = value === null || value === undefined ? '' : String(value);
    const ring = invalid ? 'border-destructive' : '';

    switch (field.type) {
        case 'textarea':
            return <Textarea id={id} rows={3} maxLength={4000} value={text} onChange={e => onChange(e.target.value)} className={`min-h-[5.5rem] ${ring}`} />;
        case 'date':
            return <Input id={id} type="date" dir="ltr" value={text} onChange={e => onChange(e.target.value)} className={`h-11 text-start ${ring}`} />;
        case 'number':
        case 'money':
            return <Input id={id} type="number" inputMode="decimal" min="0" step={field.type === 'money' ? '0.01' : 'any'} dir="ltr" value={text} onChange={e => onChange(e.target.value)} className={`h-11 text-start ${ring}`} />;
        case 'yes_no_na':
            return <Segmented ariaLabel={field.label_en} value={text} options={Object.entries(choices.yes_no_na)} onChange={onChange} clearable />;
        case 'returned_status':
            return <Segmented ariaLabel={field.label_en} value={text} options={Object.entries(choices.returned_status)} onChange={onChange} clearable />;
        case 'employee':
            return (
                <select id={id} className={`${selectClass} h-11 ${ring}`} value={text} onChange={e => onChange(e.target.value)}>
                    <option value="">{t('Select an employee')}</option>
                    {ctx.employees.map(emp => <option key={emp.id} value={emp.id}>{`${emp.employee_no ? `${emp.employee_no} - ` : ''}${emp.name ?? ''}`}</option>)}
                </select>
            );
        case 'leave':
            return (
                <select id={id} className={`${selectClass} h-11 ${ring}`} value={text} onChange={e => onChange(e.target.value)}>
                    <option value="">{ctx.leaves.length ? t('Select a leave') : t('No leave available to select')}</option>
                    {ctx.leaves.map(l => <option key={l.id} value={l.id}>{l.label ?? `${l.kind} ${l.start_date} - ${l.end_date}`}</option>)}
                </select>
            );
        case 'select':
            if (field.options && field.options.length) {
                return (
                    <select id={id} className={`${selectClass} h-11 ${ring}`} value={text} onChange={e => onChange(e.target.value)}>
                        <option value="">{t('Select an option')}</option>
                        {field.options.map(o => <option key={o.value} value={o.value}>{optLabel(o)}</option>)}
                    </select>
                );
            }
            if (field.options_source === 'airport') {
                return (
                    <select id={id} className={`${selectClass} h-11 ${ring}`} value={text} onChange={e => onChange(e.target.value)}>
                        <option value="">{t('Not specified')}</option>
                        {ctx.airports.map(a => <option key={a.id} value={a.id}>{name(a.name_en, a.name_ar)}</option>)}
                    </select>
                );
            }
            return <Input id={id} maxLength={255} value={text} onChange={e => onChange(e.target.value)} className={`h-11 ${ring}`} />;
        default:
            return <Input id={id} maxLength={255} value={text} onChange={e => onChange(e.target.value)} className={`h-11 ${ring}`} />;
    }
}

/** A saved value shown as text (read-only forms, signed sections, lookups). */
function ReadValue({ field, value, ctx }: { field: FieldDef; value: unknown; ctx: FormCtx }) {
    const { t } = useTranslation();
    const name = useLocalName();
    const optLabel = useOptionLabel();
    const choices = useChoiceLabels();

    if (field.source) {
        const looked = ctx.lookup[field.source];
        return isBlank(looked) ? dash : <bdi className="break-words">{String(looked)}</bdi>;
    }
    if (field.type === 'checkbox') {
        return value ? <span className="inline-flex items-center gap-1.5"><Check className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />{t('Yes')}</span> : <span>{t('No')}</span>;
    }
    if (isBlank(value)) return dash;
    const text = String(value);
    switch (field.type) {
        case 'date': return <DateText value={text} />;
        case 'number':
        case 'money': return <bdi dir="ltr" className="tabular-nums">{text}</bdi>;
        case 'yes_no_na': return <span>{choices.yes_no_na[text] ?? text}</span>;
        case 'returned_status': return <span>{choices.returned_status[text] ?? text}</span>;
        case 'employee': {
            const e = ctx.employees.find(x => String(x.id) === text);
            return <span>{e ? `${e.employee_no ? `${e.employee_no} - ` : ''}${e.name ?? ''}` : `#${text}`}</span>;
        }
        case 'leave': {
            const l = ctx.leaves.find(x => String(x.id) === text);
            return <span>{l ? (l.label ?? `${l.kind} ${l.start_date} - ${l.end_date}`) : `#${text}`}</span>;
        }
        case 'select': {
            const o = field.options?.find(x => x.value === text);
            if (o) return <span>{optLabel(o)}</span>;
            if (field.options_source === 'airport') {
                const a = ctx.airports.find(x => String(x.id) === text);
                return <span>{a ? name(a.name_en, a.name_ar) : `#${text}`}</span>;
            }
            return <span className="break-words">{text}</span>;
        }
        default: return <span className="whitespace-pre-wrap break-words">{text}</span>;
    }
}

/* ---------------------------------------------------------------- signature */

export interface SignatureValue { mode: 'drawn' | 'stored'; data: string | null }

export const initialSignature = (hasStored: boolean): SignatureValue => ({ mode: hasStored ? 'stored' : 'drawn', data: null });
export const signatureReady = (v: SignatureValue): boolean => v.mode === 'stored' || Boolean(v.data);
export const signaturePayload = (v: SignatureValue): Record<string, unknown> =>
    v.mode === 'stored' ? { use_stored_signature: 1 } : v.data ? { signature_data: v.data } : {};

/** A drawing area (react-signature-canvas). Gives back a PNG data URL, or null when empty. */
export function DrawPad({ onChange, height = 168 }: { onChange: (dataUrl: string | null) => void; height?: number }) {
    const { t } = useTranslation();
    const pad = useRef<SignatureCanvas>(null);
    const box = useRef<HTMLDivElement>(null);
    const strokes = useRef<unknown[]>([]);
    const [width, setWidth] = useState(0);

    useEffect(() => {
        const el = box.current;
        if (!el) return;
        const measure = () => setWidth(prev => { const w = Math.floor(el.clientWidth); return w > 0 && w !== prev ? w : prev; });
        measure();
        const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(measure) : null;
        observer?.observe(el);
        return () => observer?.disconnect();
    }, []);

    // Changing the canvas size wipes it, so the strokes are put back.
    useEffect(() => {
        if (strokes.current.length) pad.current?.fromData(strokes.current);
    }, [width]);

    const end = () => {
        const current = pad.current;
        if (!current) return;
        if (current.isEmpty()) { onChange(null); return; }
        strokes.current = current.toData();
        onChange(current.toDataURL('image/png'));
    };
    const clear = () => { pad.current?.clear(); strokes.current = []; onChange(null); };

    return (
        <div className="space-y-2">
            <div ref={box} className="overflow-hidden rounded-xl border-2 border-dashed border-slate-300 bg-white dark:border-white/25" style={{ height }}>
                {width > 0 && (
                    <SignatureCanvas
                        ref={pad}
                        penColor="#111827"
                        onEnd={end}
                        canvasProps={{ width, height: height - 4, className: 'block touch-none', 'aria-label': t('Signature area') }}
                    />
                )}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-xs text-muted-foreground">{t('Sign inside the box with your finger or mouse.')}</p>
                <Button type="button" variant="outline" className="h-11 min-w-11" onClick={clear}><Eraser className="me-2 h-4 w-4" />{t('Clear')}</Button>
            </div>
        </div>
    );
}

/** Draw a signature, or use the saved one. */
export function SignaturePad({ value, onChange, hasStored, error }: { value: SignatureValue; onChange: (value: SignatureValue) => void; hasStored: boolean; error?: string }) {
    const { t } = useTranslation();
    const useStored = hasStored && value.mode === 'stored';
    return (
        <div className="space-y-3">
            {hasStored && (
                <Segmented
                    ariaLabel={t('Signature method')}
                    value={value.mode}
                    options={[['stored', t('Use my saved signature')], ['drawn', t('Draw a signature')]]}
                    onChange={v => v && onChange({ mode: v as 'stored' | 'drawn', data: null })}
                />
            )}
            {useStored ? (
                <p className="rounded-xl border bg-slate-50 p-3 text-sm dark:bg-white/5">{t('Your saved signature will be used.')}</p>
            ) : (
                <DrawPad onChange={data => onChange({ mode: 'drawn', data })} />
            )}
            {!hasStored && (
                <p className="text-xs text-muted-foreground">
                    {t('Save your signature once to approve with one tap.')}{' '}
                    <Link href={route('hra.forms.signature')} className="font-medium text-primary hover:underline">{t('My signature')}</Link>
                </p>
            )}
            <InputError message={error} />
        </div>
    );
}

/** A signed section: the signature image with who, in what role and when. */
export function SignedStamp({ signature }: { signature: FormSignature }) {
    const { t } = useTranslation();
    return (
        <div className="flex flex-wrap items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-800/60 dark:bg-emerald-950/30">
            <img src={signature.image_url} alt={t('Signature')} loading="lazy" className="h-14 w-32 shrink-0 rounded-md bg-white object-contain p-1 ring-1 ring-slate-200" />
            <div className="min-w-0 flex-1 text-sm">
                <p className="break-words font-medium">{signature.signer_name}</p>
                <p className="break-words text-xs text-muted-foreground">{signature.signer_role} - <Stamp value={signature.signed_at} /></p>
                {signature.on_behalf_of_name && <p className="text-xs text-muted-foreground">{t('on behalf of')} {signature.on_behalf_of_name}</p>}
            </div>
        </div>
    );
}

/* ---------------------------------------------------------------- sections */

function FieldBlock({ field, section, values, ctx, editable, error, onChange }: {
    field: FieldDef; section: SectionDef; values: SectionValues; ctx: FormCtx; editable: boolean; error?: string; onChange: (key: string, value: unknown) => void;
}) {
    const { t } = useTranslation();
    const id = `f-${section.key}-${field.key}`;
    const hiddenReason = section.key === 'request' && field.key === 'reason' && ctx.reasonHidden;
    const wide = field.type === 'textarea' || field.type === 'checkbox';

    if (editable && !field.source && !hiddenReason && field.type === 'checkbox') {
        return (
            <div className="min-w-0 space-y-1 sm:col-span-2">
                <div className="flex items-start gap-1">
                    <span className="flex h-11 w-11 shrink-0 items-center justify-center">
                        <Checkbox id={id} className="h-5 w-5" checked={Boolean(values[field.key])} onCheckedChange={v => onChange(field.key, Boolean(v))} />
                    </span>
                    <div className="min-w-0 flex-1 pt-3"><BiLabel htmlFor={id} en={field.label_en} ar={field.label_ar} required={field.required} className="cursor-pointer" /></div>
                </div>
                <InputError message={error} />
            </div>
        );
    }

    return (
        <div className={`min-w-0 space-y-1.5 ${wide ? 'sm:col-span-2' : ''}`}>
            <BiLabel htmlFor={editable && !field.source && !hiddenReason ? id : undefined} en={field.label_en} ar={field.label_ar} required={editable && !field.source ? field.required : false} />
            {hiddenReason ? (
                <p className="flex items-center gap-1.5 border-b border-dashed pb-1 text-sm italic text-muted-foreground"><Lock className="h-3.5 w-3.5" />{t('Hidden')}</p>
            ) : editable && !field.source ? (
                <Control field={field} value={values[field.key]} onChange={v => onChange(field.key, v)} ctx={ctx} id={id} invalid={Boolean(error)} />
            ) : (
                <div className="min-h-6 border-b border-dashed border-slate-300 pb-1 text-sm dark:border-white/15"><ReadValue field={field} value={values[field.key]} ctx={ctx} /></div>
            )}
            <InputError message={error} />
        </div>
    );
}

function ItemRow({ section, item, value, editable, error, onChange }: {
    section: SectionDef; item: ItemDef; value: ItemValue | undefined; editable: boolean; error?: string; onChange: (patch: Partial<ItemValue>) => void;
}) {
    const { t } = useTranslation();
    const optLabel = useOptionLabel();
    const statuses = section.item_statuses ?? [];
    const current = statuses.find(s => s.value === value?.status);
    return (
        <li className="space-y-2.5 p-3.5">
            <p className="text-sm font-medium"><BiPair en={item.label_en} ar={item.label_ar} /></p>
            {editable ? (
                <>
                    <Segmented ariaLabel={item.label_en} value={value?.status ?? ''} options={statuses.map(s => [s.value, optLabel(s)] as [string, string])} onChange={v => onChange({ status: v || null })} clearable />
                    <div className={`grid gap-2 ${section.item_value ? 'sm:grid-cols-[repeat(2,minmax(0,1fr))]' : ''}`}>
                        <Input className="h-11" maxLength={1000} placeholder={t('Remarks')} aria-label={t('Remarks')} value={value?.remarks ?? ''} onChange={e => onChange({ remarks: e.target.value })} />
                        {section.item_value && (
                            <Input className="h-11 text-start" dir="ltr" type="number" inputMode="decimal" min="0" step="0.01" placeholder={t('Value')} aria-label={t('Value')}
                                value={value?.value === null || value?.value === undefined ? '' : String(value.value)} onChange={e => onChange({ value: e.target.value })} />
                        )}
                    </div>
                </>
            ) : (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                    {current ? <Pill tone="slate">{optLabel(current)}</Pill> : dash}
                    {value?.remarks && <span className="break-words text-muted-foreground">{value.remarks}</span>}
                    {section.item_value && !isBlank(value?.value) && <span>{t('Value')}: <bdi dir="ltr" className="tabular-nums">{String(value?.value)}</bdi></span>}
                </div>
            )}
            <InputError message={error} />
        </li>
    );
}

/** One section of a form. Editable sections show inputs, others show the saved values. A signed section is locked and shows the signature. */
export function SectionView({ section, values, ctx, editable, locked, signature, errors = {}, onChange }: {
    section: SectionDef;
    values: SectionValues;
    ctx: FormCtx;
    editable: boolean;
    locked: boolean;
    signature: FormSignature | null;
    errors?: Record<string, string>;
    onChange?: (patch: SectionValues) => void;
}) {
    const { t } = useTranslation();
    const isLookup = section.type === 'lookup';
    const canEdit = editable && !locked && !isLookup && section.type !== 'result';
    const setField = (key: string, value: unknown) => onChange?.({ ...values, [key]: value });
    const setItem = (key: string, patch: Partial<ItemValue>) => {
        const items = { ...(values.items ?? {}) };
        const prev = items[key];
        items[key] = { status: prev?.status ?? null, remarks: prev?.remarks ?? null, value: prev?.value ?? null, ...patch };
        onChange?.({ ...values, items });
    };
    const fields = section.fields ?? [];

    return (
        <section className={`rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 sm:p-5 ${canEdit ? 'ring-1 ring-primary/40' : ''}`} aria-labelledby={`s-${section.key}`}>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 id={`s-${section.key}`} className="min-w-0 flex-1 text-sm font-semibold text-slate-800 dark:text-slate-200"><BiPair en={section.title_en} ar={section.title_ar} /></h2>
                <div className="flex flex-wrap gap-1.5">
                    {locked && <Pill tone="emerald"><Lock className="h-3 w-3" />{t('Signed')}</Pill>}
                    {canEdit && <Pill tone="blue">{t('Open for you')}</Pill>}
                </div>
            </div>

            {fields.length > 0 && (
                <div className={`grid gap-x-5 gap-y-4 ${isLookup ? 'sm:grid-cols-[repeat(2,minmax(0,1fr))] lg:grid-cols-[repeat(3,minmax(0,1fr))]' : 'sm:grid-cols-[repeat(2,minmax(0,1fr))]'}`}>
                    {fields.map(field => (
                        <FieldBlock key={field.key} field={field} section={section} values={values} ctx={ctx} editable={canEdit} error={errors[field.key]} onChange={setField} />
                    ))}
                </div>
            )}

            {section.type === 'result' && !fields.some(f => !isBlank(values[f.key])) && (
                <p className="mt-3 text-xs text-muted-foreground">{t('This part is filled by the system when the form is approved.')}</p>
            )}

            {section.items && section.items.length > 0 && (
                <ul className={`divide-y rounded-xl border ${fields.length ? 'mt-4' : ''}`}>
                    {section.items.map(item => (
                        <ItemRow key={item.key} section={section} item={item} value={values.items?.[item.key]} editable={canEdit} error={errors[`items.${item.key}`]} onChange={patch => setItem(item.key, patch)} />
                    ))}
                </ul>
            )}

            {errors.form && <InputError message={errors.form} className="mt-3" />}
            {signature && <div className="mt-4"><SignedStamp signature={signature} /></div>}
        </section>
    );
}

/** All sections of a template version. */
export function SchemaForm({ schema, values, ctx, signatures, editableSections, lockedSections, errors = {}, onChange, hide = [] }: {
    schema: FormSchemaDef;
    values: FormValues;
    ctx: FormCtx;
    signatures: FormSignature[];
    editableSections: string[];
    lockedSections: string[];
    errors?: Record<string, string>;
    onChange?: (sectionKey: string, values: SectionValues) => void;
    hide?: string[];
}) {
    return (
        <div className="space-y-5">
            {schema.sections.filter(s => !hide.includes(s.key)).map(section => (
                <SectionView
                    key={section.key}
                    section={section}
                    values={values[section.key] ?? {}}
                    ctx={ctx}
                    editable={editableSections.includes(section.key)}
                    locked={lockedSections.includes(section.key)}
                    signature={signatures.find(s => s.section === section.key) ?? null}
                    errors={sectionErrors(errors, section.key)}
                    onChange={patch => onChange?.(section.key, patch)}
                />
            ))}
        </div>
    );
}

/* ---------------------------------------------------------------- format box */

/** Format number, revision and dates of a template version (held as company data). */
export function FormatBox({ format }: { format: FormatInfo }) {
    const { t } = useTranslation();
    return (
        <div className="space-y-2">
            <dl className="grid grid-cols-2 gap-x-4 gap-y-2 rounded-xl border bg-slate-50/50 p-3 dark:bg-white/5 sm:grid-cols-[repeat(4,minmax(0,1fr))]">
                <Info label={t('Format no.')}>{format.format_no ? <bdi dir="ltr">{format.format_no}</bdi> : null}</Info>
                <Info label={t('Issue date')}><DateText value={format.issue_date} /></Info>
                <Info label={t('Revision')}><bdi dir="ltr">{format.revision}</bdi></Info>
                <Info label={t('Revision date')}><DateText value={format.revision_date} /></Info>
            </dl>
            {format.is_placeholder && <p className="text-xs text-amber-700 dark:text-amber-300">{t('Placeholder: the format number and dates are not confirmed by HR yet.')}</p>}
        </div>
    );
}

export function FormCard({ children, className = '' }: { children: ReactNode; className?: string }) {
    return <div className={`rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 sm:p-5 ${className}`}>{children}</div>;
}
