import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, FileDown, Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatMoney } from '../Employees/types';
import { SettlementLine, SettlementView, sumLines } from '../../Components/settlement-kit';

/** Fixed labels on the printed settlement are bilingual (English / Arabic), like the PDF. */
const AR_LABELS: Record<string, string> = {"Final settlement": "المخالصة النهائية", "Employee": "الموظف", "Employee no.": "الرقم الوظيفي", "Job title": "المسمى الوظيفي", "Department": "القسم", "Nationality": "الجنسية", "Joining date": "تاريخ الالتحاق", "QID number": "رقم الهوية", "Exit type": "نوع الإنهاء", "Last working day": "آخر يوم عمل", "Reason": "السبب", "Residence permit outcome": "وضع الإقامة", "Payments": "المستحقات", "Deductions": "الاستقطاعات", "Item": "البند", "Details": "التفاصيل", "Amount": "المبلغ", "Total payments": "إجمالي المستحقات", "Total deductions": "إجمالي الاستقطاعات", "Net settlement": "صافي التسوية", "The employee owes the company": "الموظف مدين للشركة", "The company pays the employee": "الشركة تدفع للموظف", "Approval decisions": "قرارات الموافقة", "Step": "الخطوة", "Decision": "القرار", "By": "بواسطة", "Date and time": "التاريخ والوقت", "Comment": "التعليق", "Signature": "التوقيع", "Name": "الاسم", "Employee acknowledgement": "إقرار الموظف", "Prepared by HR": "إعداد الموارد البشرية", "Settlement no.": "رقم التسوية", "Printed": "تاريخ الطباعة", "Information only": "للعلم فقط", "Status": "الحالة"};
const EXIT_TYPES: Record<string, string> = {"resignation": "Resignation / استقالة", "termination": "Termination / إنهاء خدمة", "illness": "Illness / مرض", "contract_end_1y": "Contract ended (1 year) / انتهاء العقد (سنة)", "contract_end_2y": "Contract ended (2 years) / انتهاء العقد (سنتان)", "absconded": "Absconded / انقطاع عن العمل", "death": "Death / وفاة"};
const OUTCOMES: Record<string, string> = {"change_employer": "Change of employer / نقل كفالة", "cancel_and_leave": "Cancel and leave / إلغاء ومغادرة"};
const b = (en: string): string => (AR_LABELS[en] ? `${en} / ${AR_LABELS[en]}` : en);

/* A4 print layout for one final settlement. Always white with black text, whatever the app theme is. */

interface PrintData {
    number: string;
    status: string;
    mask: boolean;
    company: { name_en: string | null; name_ar: string | null; logo: string | null };
    employee: { name: string | null; employee_no: string | null; job_title: string | null; department: string | null; nationality: string | null; joining_date: string | null; qid_number: string | null };
    case: { exit_type: string; last_working_day: string | null; reason: string | null; residence_outcome: string | null };
    settlement: SettlementView;
    kind_labels: Record<string, [string, string]>;
    decisions: Array<{ step_en: string; step_ar: string | null; status: string; by: string | null; at: string | null; comment: string | null }>;
    qr_svg: string | null;
    generated_at: string | null;
}

interface Props {
    print: PrintData;
    pdf_url: string;
    [key: string]: unknown;
}

const cell = 'border border-black px-1.5 py-1 align-top';
const head = 'border-b border-black bg-gray-200 px-2 py-1 text-[10pt] font-bold [print-color-adjust:exact]';

function Bi({ en, ar }: { en?: string | null; ar?: string | null }) {
    return (
        <span className="flex items-baseline justify-between gap-3">
            <span dir="ltr" className="text-start">{en}</span>
            <span dir="rtl" className="text-end">{ar}</span>
        </span>
    );
}

export default function Print() {
    const { t } = useTranslation();
    const { print, pdf_url } = usePage<Props>().props;
    const s = print.settlement;
    const money = (value: number | string | null | undefined) => (print.mask || value === null || value === undefined ? '***' : formatMoney(value));
    const payments = s.lines.filter(l => l.direction === 'payment');
    const deductions = s.lines.filter(l => l.direction === 'deduction');
    const owes = s.employee_owes;
    const exitLabel = EXIT_TYPES[print.case.exit_type] ?? print.case.exit_type;

    const details = (line: SettlementLine): string => {
        const parts: string[] = [];
        if (!line.post_to_payroll) parts.push(b('Information only'));
        if (line.kind === 'leave' && s.leave_balance_days !== null) parts.push(`${s.leave_balance_days}`);
        if (line.kind === 'eos' && s.years_of_service !== null) parts.push(`${s.years_of_service} y`);
        if (line.kind === 'eos' && s.eos_is_overridden && s.eos_override_reason) parts.push(s.eos_override_reason);
        if (line.notes) parts.push(line.notes);
        return parts.join(' - ');
    };

    const lineTable = (title: string, lines: SettlementLine[], total: number | null) => (
        <section className="mt-3 break-inside-avoid-page border border-black">
            <h2 className={head}>{b(title)}</h2>
            <table className="w-full table-fixed border-collapse text-[9pt]">
                <thead>
                    <tr className="bg-gray-100 text-[8pt] [print-color-adjust:exact]">
                        <th className={`${cell} w-[38%] border-s-0 text-start font-semibold`}>{b('Item')}</th>
                        <th className={`${cell} text-start font-semibold`}>{b('Details')}</th>
                        <th className={`${cell} w-[22%] border-e-0 text-end font-semibold`}>{b('Amount')}</th>
                    </tr>
                </thead>
                <tbody>
                    {lines.length === 0 && <tr><td colSpan={3} className={`${cell} border-s-0 border-e-0 text-center`}>-</td></tr>}
                    {lines.map(line => {
                        const kind = print.kind_labels[line.kind];
                        return (
                            <tr key={line.id} className="break-inside-avoid">
                                <td className={`${cell} border-s-0 break-words`}>
                                    <span dir="auto" className="block font-medium">{line.label}</span>
                                    {kind && <span className="flex items-baseline justify-between gap-2 text-[8pt] text-gray-600"><span dir="ltr">{kind[0]}</span><span dir="rtl">{kind[1]}</span></span>}
                                </td>
                                <td className={`${cell} break-words text-[8.5pt]`}>{details(line)}</td>
                                <td className={`${cell} border-e-0 text-end`}><bdi dir="ltr" className="tabular-nums">{money(line.amount)}</bdi></td>
                            </tr>
                        );
                    })}
                </tbody>
                <tfoot>
                    <tr className="bg-gray-100 font-bold [print-color-adjust:exact]">
                        <td colSpan={2} className={`${cell} border-s-0`}>{b(title === 'Payments' ? 'Total payments' : 'Total deductions')}</td>
                        <td className={`${cell} border-e-0 text-end`}><bdi dir="ltr" className="tabular-nums">{money(total)}</bdi></td>
                    </tr>
                </tfoot>
            </table>
        </section>
    );

    const infoRows: Array<[string, string | null]> = [
        ['Employee', print.employee.name], ['Employee no.', print.employee.employee_no], ['Job title', print.employee.job_title], ['Department', print.employee.department],
        ['Nationality', print.employee.nationality], ['Joining date', print.employee.joining_date], ['QID number', print.employee.qid_number], ['Last working day', print.case.last_working_day],
        ['Exit type', exitLabel], ['Residence permit outcome', print.case.residence_outcome ? OUTCOMES[print.case.residence_outcome] ?? print.case.residence_outcome : null],
    ];

    return (
        <>
            <Head title={print.number} />
            <style>{'@page { size: A4 portrait; margin: 12mm 12mm 16mm; } @media print { html, body { background: #fff !important; } }'}</style>
            <div className="min-h-screen bg-slate-200 pb-10 text-black print:min-h-0 print:bg-white print:pb-0">
                <div className="sticky top-0 z-20 flex flex-wrap items-center gap-2 border-b bg-white px-4 py-2.5 text-slate-900 shadow-sm print:hidden">
                    <Button variant="outline" className="h-11" asChild>
                        <Link href={route('hra.settlements.show', s.id)}><ArrowLeft className="me-2 h-4 w-4 rtl:rotate-180" />{t('Back')}</Link>
                    </Button>
                    <Button className="h-11" onClick={() => window.print()}><Printer className="me-2 h-4 w-4" />{t('Print')}</Button>
                    <Button variant="outline" className="h-11" asChild><a href={pdf_url}><FileDown className="me-2 h-4 w-4" />{t('Download PDF')}</a></Button>
                    {print.mask && <span className="text-sm text-amber-700">{t('Amounts are hidden for your role.')}</span>}
                </div>

                <article dir="ltr" className="mx-auto mt-4 w-full max-w-[210mm] bg-white p-[10mm] text-[10pt] leading-snug shadow-md print:mt-0 print:max-w-none print:p-0 print:shadow-none">
                    <header className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3">
                        <p dir="ltr" className="text-start text-[11pt] font-bold">{print.company.name_en}</p>
                        <div className="flex h-[16mm] min-w-[16mm] items-center justify-center">{print.company.logo && <img src={print.company.logo} alt="" className="max-h-[16mm] max-w-[40mm] object-contain" />}</div>
                        <p dir="rtl" className="text-end text-[11pt] font-bold">{print.company.name_ar}</p>
                    </header>

                    <div className="mt-2 grid grid-cols-[minmax(0,1fr)_auto] gap-2">
                        <div className="flex flex-col justify-center border border-black p-2 text-center">
                            <p dir="ltr" className="text-[12pt] font-bold">Final settlement</p>
                            <p dir="rtl" className="text-[12pt] font-bold">{AR_LABELS['Final settlement']}</p>
                        </div>
                        <table className="border-collapse text-[8.5pt]">
                            <tbody>
                                <tr><th className={`${cell} bg-gray-100 text-start font-semibold [print-color-adjust:exact]`}>{b('Settlement no.')}</th><td className={`${cell} min-w-[30mm]`}><bdi dir="ltr" className="font-bold">{print.number}</bdi></td></tr>
                                <tr><th className={`${cell} bg-gray-100 text-start font-semibold [print-color-adjust:exact]`}>{b('Status')}</th><td className={cell}><bdi dir="ltr">{print.status}</bdi></td></tr>
                            </tbody>
                        </table>
                    </div>

                    <section className="mt-3 border border-black">
                        <dl className="grid grid-cols-[repeat(2,minmax(0,1fr))]">
                            {infoRows.map(([label, value]) => (
                                <div key={label} className="break-inside-avoid border-b border-black px-1.5 py-1 odd:border-e">
                                    <dt className="text-[7.5pt] text-gray-600">{b(label)}</dt>
                                    <dd dir="auto" className="min-h-[4mm] break-words text-[9.5pt] font-medium">{value ?? '-'}</dd>
                                </div>
                            ))}
                            {print.case.reason && (
                                <div className="col-span-2 px-1.5 py-1">
                                    <dt className="text-[7.5pt] text-gray-600">{b('Reason')}</dt>
                                    <dd dir="auto" className="whitespace-pre-wrap break-words text-[9.5pt]">{print.case.reason}</dd>
                                </div>
                            )}
                        </dl>
                    </section>

                    {lineTable('Payments', payments, sumLines(s.lines, 'payment'))}
                    {lineTable('Deductions', deductions, sumLines(s.lines, 'deduction'))}

                    <section className="mt-3 break-inside-avoid border-2 border-black">
                        <div className="flex items-center justify-between gap-3 bg-gray-100 px-2 py-2 [print-color-adjust:exact]">
                            <div>
                                <p className="text-[11pt] font-bold"><Bi en="Net settlement" ar={AR_LABELS['Net settlement']} /></p>
                                {!print.mask && s.net_amount !== null && (
                                    <p className="text-[8.5pt]">{owes ? b('The employee owes the company') : b('The company pays the employee')}</p>
                                )}
                            </div>
                            <p className="text-[16pt] font-bold tabular-nums"><bdi dir="ltr">{money(s.net_amount)}</bdi></p>
                        </div>
                    </section>

                    {print.decisions.length > 0 && (
                        <section className="mt-3 break-inside-avoid border border-black">
                            <h2 className={head}>{b('Approval decisions')}</h2>
                            <table className="w-full table-fixed border-collapse text-[8.5pt]">
                                <thead>
                                    <tr className="bg-gray-100 [print-color-adjust:exact]">
                                        <th className={`${cell} border-s-0 text-start`}>{b('Step')}</th>
                                        <th className={`${cell} w-[14%] text-start`}>{b('Decision')}</th>
                                        <th className={`${cell} text-start`}>{b('By')}</th>
                                        <th className={`${cell} w-[20%] text-start`}>{b('Date and time')}</th>
                                        <th className={`${cell} border-e-0 text-start`}>{b('Comment')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {print.decisions.map((d, i) => (
                                        <tr key={i} className="break-inside-avoid">
                                            <td className={`${cell} border-s-0 break-words`}><span dir="ltr" className="block">{d.step_en}</span>{d.step_ar && <span dir="rtl" className="block text-end">{d.step_ar}</span>}</td>
                                            <td className={cell}>{d.status}</td>
                                            <td className={`${cell} break-words`}>{d.by}</td>
                                            <td className={cell}><bdi dir="ltr">{d.at}</bdi></td>
                                            <td className={`${cell} border-e-0 break-words`}>{d.comment}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </section>
                    )}

                    <section className="mt-3 grid break-inside-avoid grid-cols-[repeat(2,minmax(0,1fr))] gap-3">
                        {['Employee acknowledgement', 'Prepared by HR'].map(title => (
                            <div key={title} className="border border-black text-[8.5pt]">
                                <p className="border-b border-black bg-gray-100 px-1.5 py-0.5 font-semibold [print-color-adjust:exact]">{b(title)}</p>
                                <div className="grid grid-cols-[repeat(2,minmax(0,1fr))]">
                                    <div className="min-h-[18mm] border-e border-black p-1.5"><p className="text-[7.5pt] text-gray-600">{b('Signature')}</p></div>
                                    <div className="p-1.5"><p className="text-[7.5pt] text-gray-600">{b('Date and time')}</p></div>
                                </div>
                                <div className="border-t border-black p-1.5"><p className="text-[7.5pt] text-gray-600">{b('Name')}</p><span className="block h-4" /></div>
                            </div>
                        ))}
                    </section>

                    <footer className="mt-4 flex items-end justify-between gap-3 border-t border-black pt-1.5 text-[8pt]">
                        <div className="min-w-0">
                            <p><span>{b('Settlement no.')}</span> <bdi dir="ltr" className="font-semibold">{print.number}</bdi></p>
                            {print.generated_at && <p>{b('Printed')}: <bdi dir="ltr">{print.generated_at}</bdi></p>}
                        </div>
                        {print.qr_svg && <img src={print.qr_svg} alt={t('QR code')} className="h-[18mm] w-[18mm]" />}
                    </footer>
                </article>
            </div>
        </>
    );
}
