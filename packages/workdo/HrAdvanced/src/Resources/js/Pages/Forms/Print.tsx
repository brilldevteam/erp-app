import { useEffect, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import QRCode from 'qrcode';
import { ArrowLeft, FileDown, Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';

/** Fixed labels on the printed form are bilingual (English / Arabic), like the PDF. */
const AR_LABELS: Record<string, string> = {"Signature": "التوقيع", "Name": "الاسم", "Date and time": "التاريخ والوقت", "Item": "البند", "Status": "الحالة", "Remarks": "ملاحظات", "Format no.": "رقم النموذج", "Issue date": "تاريخ الإصدار", "Revision": "المراجعة", "Revision date": "تاريخ المراجعة", "Approval decisions": "قرارات الموافقة", "Round": "الجولة", "Step": "الخطوة", "Decision": "القرار", "By": "بواسطة", "Comment": "التعليق", "Request no.": "رقم الطلب", "Printed": "تاريخ الطباعة", "Conditions": "الشروط", "Distribution to": "التوزيع إلى", "Copy to": "نسخة إلى"};
const b = (en: string): string => (AR_LABELS[en] ? `${en} / ${AR_LABELS[en]}` : en);

/* A4 print layout for one form (or a blank form). Always white with black text, whatever the app theme is. */

interface PrintField {
    key: string; label_en: string; label_ar: string; type: string; is_lookup: boolean;
    value_en: string | null; value_ar: string | null; hidden: boolean; checked: boolean | null;
}
interface PrintItem { key: string; label_en: string; label_ar: string; status: string | null; status_en: string | null; status_ar: string | null; remarks: string | null; value: number | string | null }
interface PrintSignature { signer_name: string; signer_role: string; signed_at: string | null; on_behalf_of: string | null; method: string; image: string | null }
interface PrintSection {
    key: string; type: string; title_en: string; title_ar: string; fields: PrintField[]; items: PrintItem[]; item_value: boolean;
    signature: PrintSignature | null; is_signable: boolean;
}
interface PrintData {
    blank: boolean;
    template: { code: string; name_en: string; name_ar: string | null };
    number: string | null;
    status: string | null;
    format: { format_no: string | null; issue_date: string | null; revision: number; revision_date: string | null; is_placeholder: boolean };
    company: { name_en: string | null; name_ar: string | null; logo: string | null };
    sections: PrintSection[];
    conditions: { en: string | null; ar: string | null };
    distribution: { to?: Array<{ en: string; ar: string }>; cc?: Array<{ en: string; ar: string }> } | null;
    decisions: Array<{ round: number; step_en: string; step_ar: string | null; status: string; by: string | null; at: string | null; comment: string | null }>;
    qr_url: string | null;
    generated_at: string | null;
}

interface Props {
    print: PrintData;
    blank: boolean;
    form_id: number | null;
    pdf_url: string;
    [key: string]: unknown;
}

const cell = 'border border-black px-1.5 py-1 align-top';
const hasText = (v: string | null | undefined): v is string => typeof v === 'string' && v.trim() !== '';

function Bi({ en, ar, className = '' }: { en?: string | null; ar?: string | null; className?: string }) {
    return (
        <span className={`flex items-baseline justify-between gap-3 ${className}`}>
            <span dir="ltr" className="text-start">{en}</span>
            <span dir="rtl" className="text-end">{ar}</span>
        </span>
    );
}

function FieldCell({ field, blank }: { field: PrintField; blank: boolean }) {
    const { t } = useTranslation();
    const wide = field.type === 'textarea';
    const value = hasText(field.value_en) ? field.value_en : field.value_ar;
    const differs = hasText(field.value_ar) && hasText(field.value_en) && field.value_ar !== field.value_en;
    let body: React.ReactNode;
    if (blank && !field.is_lookup) {
        body = field.type === 'checkbox' ? <span className="inline-block h-3.5 w-3.5 border border-black" /> : <span className={`block ${wide ? 'h-12' : 'h-5'}`} />;
    } else if (field.hidden) {
        body = <span>***</span>;
    } else if (field.type === 'checkbox') {
        body = <span className="text-[12pt] leading-none">{field.checked ? '\u2611' : '\u2610'}</span>;
    } else if (!hasText(value)) {
        body = <span className={wide ? 'block h-10' : ''}>{blank ? '' : '-'}</span>;
    } else {
        body = (
            <>
                <span dir="auto" className="block whitespace-pre-wrap break-words">{value}</span>
                {differs && <span dir="rtl" className="block whitespace-pre-wrap break-words text-end">{field.value_ar}</span>}
            </>
        );
    }
    return (
        <div className={`break-inside-avoid border border-black ${wide ? 'col-span-2' : ''}`}>
            <div className="flex items-baseline justify-between gap-2 border-b border-black bg-gray-100 px-1.5 py-0.5 text-[8pt] [print-color-adjust:exact]">
                <span dir="ltr" className="text-start">{field.label_en}</span>
                <span dir="rtl" className="text-end">{field.label_ar}</span>
            </div>
            <div className="min-h-[6mm] px-1.5 py-1 text-[10pt]" aria-label={t('Value')}>{body}</div>
        </div>
    );
}

function SignatureBox({ section, blank }: { section: PrintSection; blank: boolean }) {
    const { t } = useTranslation();
    const sig = blank ? null : section.signature;
    return (
        <div className="mt-1.5 grid break-inside-avoid grid-cols-[repeat(3,minmax(0,1fr))] border border-black text-[8.5pt]">
            <div className="min-h-[16mm] border-e border-black p-1.5">
                <p className="text-[7.5pt] text-gray-600">{b('Signature')}</p>
                {sig?.image && <img src={sig.image} alt={t('Signature')} className="mt-0.5 h-[11mm] max-w-full object-contain" />}
            </div>
            <div className="border-e border-black p-1.5">
                <p className="text-[7.5pt] text-gray-600">{b('Name')}</p>
                {sig && <p className="break-words font-medium">{sig.signer_name}</p>}
                {sig && <p className="break-words text-[8pt]">{sig.signer_role}{sig.on_behalf_of ? ` (${t('on behalf of')} ${sig.on_behalf_of})` : ''}</p>}
            </div>
            <div className="p-1.5">
                <p className="text-[7.5pt] text-gray-600">{b('Date and time')}</p>
                {sig?.signed_at && <p dir="ltr" className="text-start">{sig.signed_at}</p>}
            </div>
        </div>
    );
}

function SectionBlock({ section, blank }: { section: PrintSection; blank: boolean }) {
    const { t } = useTranslation();
    return (
        <section className="break-inside-avoid-page mt-3">
            <h2 className="border border-black bg-gray-200 px-2 py-1 text-[10pt] font-bold [print-color-adjust:exact]"><Bi en={section.title_en} ar={section.title_ar} /></h2>
            {section.fields.length > 0 && (
                <div className="grid grid-cols-[repeat(2,minmax(0,1fr))]">
                    {section.fields.map(field => <FieldCell key={field.key} field={field} blank={blank} />)}
                </div>
            )}
            {section.items.length > 0 && (
                <table className="w-full table-fixed border-collapse text-[9pt]">
                    <thead>
                        <tr className="bg-gray-100 text-[8pt] [print-color-adjust:exact]">
                            <th className={`${cell} w-[30%] text-start font-semibold`}>{b('Item')}</th>
                            <th className={`${cell} text-start font-semibold`}>{b('Status')}</th>
                            <th className={`${cell} text-start font-semibold`}>{b('Remarks')}</th>
                            {section.item_value && <th className={`${cell} w-[14%] text-start font-semibold`}>{t('Value')}</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {section.items.map(item => (
                            <tr key={item.key} className="break-inside-avoid">
                                <td className={cell}><span dir="ltr" className="block text-start">{item.label_en}</span><span dir="rtl" className="block text-end">{item.label_ar}</span></td>
                                <td className={cell}>{blank ? '' : (item.status_en || item.status_ar) && (<><span dir="ltr" className="block text-start">{item.status_en}</span>{item.status_ar && item.status_ar !== item.status_en && <span dir="rtl" className="block text-end">{item.status_ar}</span>}</>)}</td>
                                <td className={`${cell} break-words`}>{blank ? '' : item.remarks}</td>
                                {section.item_value && <td className={cell}>{blank || item.value === null || item.value === '' ? '' : <bdi dir="ltr">{String(item.value)}</bdi>}</td>}
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
            {section.is_signable && <SignatureBox section={section} blank={blank} />}
        </section>
    );
}

export default function Print() {
    const { t } = useTranslation();
    const { print, blank, form_id, pdf_url } = usePage<Props>().props;
    const [qr, setQr] = useState<string | null>(null);
    const title = print.number ?? print.template.name_en;

    useEffect(() => {
        if (!print.qr_url || blank) { setQr(null); return; }
        let live = true;
        QRCode.toDataURL(print.qr_url, { margin: 0, width: 200 }).then(url => { if (live) setQr(url); }).catch(() => { if (live) setQr(null); });
        return () => { live = false; };
    }, [print.qr_url, blank]);

    const format = print.format;
    const dist = print.distribution ?? {};
    const formatRows: Array<[string, React.ReactNode]> = [
        [b('Format no.'), format.format_no ?? ''], [b('Issue date'), format.issue_date ?? ''],
        [b('Revision'), format.revision], [b('Revision date'), format.revision_date ?? ''],
    ];

    return (
        <>
            <Head title={title} />
            <style>{'@page { size: A4 portrait; margin: 12mm 12mm 16mm; @bottom-center { content: counter(page) " / " counter(pages); font-size: 8pt; } } @media print { html, body { background: #fff !important; } }'}</style>
            <div className="min-h-screen bg-slate-200 pb-10 text-black print:min-h-0 print:bg-white print:pb-0">
                <div className="sticky top-0 z-20 flex flex-wrap items-center gap-2 border-b bg-white px-4 py-2.5 text-slate-900 shadow-sm print:hidden">
                    <Button variant="outline" className="h-11" asChild>
                        <Link href={form_id ? route('hra.forms.show', form_id) : route('hra.forms.index')}><ArrowLeft className="me-2 h-4 w-4 rtl:rotate-180" />{t('Back')}</Link>
                    </Button>
                    <Button className="h-11" onClick={() => window.print()}><Printer className="me-2 h-4 w-4" />{t('Print')}</Button>
                    <Button variant="outline" className="h-11" asChild><a href={pdf_url}><FileDown className="me-2 h-4 w-4" />{t('Download PDF')}</a></Button>
                    {blank && <span className="text-sm text-slate-600">{t('Blank form')}</span>}
                    {format.is_placeholder && <span className="text-sm text-amber-700">{t('Placeholder: the format number and dates are not confirmed by HR yet.')}</span>}
                </div>

                <article dir="ltr" className="mx-auto mt-4 w-full max-w-[210mm] bg-white p-[10mm] text-[10pt] leading-snug shadow-md print:mt-0 print:max-w-none print:p-0 print:shadow-none">
                    {/* Header */}
                    <header className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3">
                        <p dir="ltr" className="text-start text-[11pt] font-bold">{print.company.name_en}</p>
                        <div className="flex h-[16mm] min-w-[16mm] items-center justify-center">{print.company.logo && <img src={print.company.logo} alt="" className="max-h-[16mm] max-w-[40mm] object-contain" />}</div>
                        <p dir="rtl" className="text-end text-[11pt] font-bold">{print.company.name_ar}</p>
                    </header>

                    <div className="mt-2 grid grid-cols-[minmax(0,1fr)_auto] gap-2">
                        <div className="flex flex-col justify-center border border-black p-2 text-center">
                            <p dir="ltr" className="text-[12pt] font-bold">{print.template.name_en}</p>
                            {print.template.name_ar && <p dir="rtl" className="text-[12pt] font-bold">{print.template.name_ar}</p>}
                            {print.number && !blank && <p className="mt-1 text-[10pt]"><bdi dir="ltr" className="font-bold">{print.number}</bdi></p>}
                        </div>
                        <table className="border-collapse text-[8.5pt]">
                            <tbody>
                                {formatRows.map(([label, value]) => (
                                    <tr key={label}>
                                        <th className={`${cell} bg-gray-100 text-start font-semibold [print-color-adjust:exact]`}>{label}</th>
                                        <td className={`${cell} min-w-[26mm]`}><bdi dir="ltr">{value}</bdi></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {print.sections.map(section => <SectionBlock key={section.key} section={section} blank={blank} />)}

                    {!blank && print.decisions.length > 0 && (
                        <section className="mt-3 break-inside-avoid">
                            <h2 className="border border-black bg-gray-200 px-2 py-1 text-[10pt] font-bold [print-color-adjust:exact]">{b('Approval decisions')}</h2>
                            <table className="w-full table-fixed border-collapse text-[8.5pt]">
                                <thead>
                                    <tr className="bg-gray-100 [print-color-adjust:exact]">
                                        <th className={`${cell} w-[7%] text-start`}>{b('Round')}</th>
                                        <th className={`${cell} text-start`}>{b('Step')}</th>
                                        <th className={`${cell} w-[14%] text-start`}>{b('Decision')}</th>
                                        <th className={`${cell} text-start`}>{b('By')}</th>
                                        <th className={`${cell} w-[20%] text-start`}>{b('Date and time')}</th>
                                        <th className={`${cell} text-start`}>{b('Comment')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {print.decisions.map((d, i) => (
                                        <tr key={i} className="break-inside-avoid">
                                            <td className={cell}><bdi dir="ltr">{d.round}</bdi></td>
                                            <td className={`${cell} break-words`}><span dir="ltr" className="block">{d.step_en}</span>{d.step_ar && <span dir="rtl" className="block text-end">{d.step_ar}</span>}</td>
                                            <td className={cell}>{d.status}</td>
                                            <td className={`${cell} break-words`}>{d.by}</td>
                                            <td className={cell}><bdi dir="ltr">{d.at}</bdi></td>
                                            <td className={`${cell} break-words`}>{d.comment}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>
                    )}

                    <footer className="mt-4 flex items-end justify-between gap-3 border-t border-black pt-1.5 text-[8pt]">
                        <div className="min-w-0">
                            {print.number && !blank && <p><span>{b('Request no.')}</span> <bdi dir="ltr" className="font-semibold">{print.number}</bdi></p>}
                            <p><bdi dir="ltr">{format.format_no}</bdi> - {b('Revision')} <bdi dir="ltr">{format.revision}</bdi></p>
                            {print.generated_at && <p>{b('Printed')}: <bdi dir="ltr">{print.generated_at}</bdi></p>}
                            <p className="text-gray-600">{t('Page numbers are shown at the bottom of each printed page.')}</p>
                        </div>
                        {qr && <img src={qr} alt={t('QR code')} className="h-[18mm] w-[18mm]" />}
                    </footer>

                    {(hasText(print.conditions.en) || hasText(print.conditions.ar) || (dist.to?.length ?? 0) > 0 || (dist.cc?.length ?? 0) > 0) && (
                        <div style={{ breakBefore: 'page' }} className="break-before-page pt-2">
                            <p className="mb-2 flex items-baseline justify-between gap-3 border-b border-black pb-1 text-[9pt]">
                                <span dir="ltr">{print.template.name_en}{print.number && !blank ? ` - ${print.number}` : ''}</span>
                                <span dir="rtl">{print.template.name_ar}</span>
                            </p>
                            <h2 className="border border-black bg-gray-200 px-2 py-1 text-[10pt] font-bold [print-color-adjust:exact]">{b('Conditions')}</h2>
                            <div className="grid grid-cols-[repeat(2,minmax(0,1fr))] gap-4 border border-t-0 border-black p-2 text-[9pt] leading-relaxed">
                                <p dir="ltr" className="whitespace-pre-wrap text-start">{print.conditions.en}</p>
                                <p dir="rtl" className="whitespace-pre-wrap text-start">{print.conditions.ar}</p>
                            </div>
                            {((dist.to?.length ?? 0) > 0 || (dist.cc?.length ?? 0) > 0) && (
                                <div className="mt-3 grid grid-cols-[repeat(2,minmax(0,1fr))] gap-3 text-[9pt]">
                                    {(['to', 'cc'] as const).map(kind => (dist[kind]?.length ?? 0) > 0 && (
                                        <div key={kind} className="border border-black p-2">
                                            <p className="mb-1 font-bold">{kind === 'to' ? b('Distribution to') : b('Copy to')}</p>
                                            <ul className="space-y-0.5">{dist[kind]?.map((p, i) => <li key={i} className="flex justify-between gap-2"><span dir="ltr">{p.en}</span><span dir="rtl">{p.ar}</span></li>)}</ul>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}
                </article>
            </div>
        </>
    );
}
