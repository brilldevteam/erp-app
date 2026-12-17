import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import html2pdf from 'html2pdf.js';
import { getCompanySetting } from '@/utils/helpers';

interface PageProps {
    columns: string[];
    rows: string[][];
    filters: { label: string; value: string }[];
    notes: string[];
    auth: { lang: string };
    [key: string]: unknown;
}

/** An A4 sheet in landscape at 96 dots for each inch. */
const SHEET = { width: 1122, height: 793 };
const PADDING = 28;
const FOOTER = 24;
const WIDTHS = ['9%', '11%', '9%', '11%', '8%', '6%', '23%', '23%'];
/** More text lines than this continue in a further row, so that a row always fits on a sheet. */
const LINES = 24;

/** Splits a row with long values into rows that fit on a sheet. */
const split = (row: string[]): string[][] => {
    const [before, after] = [row[6].split('\n'), row[7].split('\n')];
    const parts: string[][] = [];
    for (let start = 0; start === 0 || start < Math.max(before.length, after.length); start += LINES) {
        parts.push([
            ...(start === 0 ? row.slice(0, 6) : Array(6).fill('')),
            before.slice(start, start + LINES).join('\n'),
            after.slice(start, start + LINES).join('\n'),
        ]);
    }
    return parts;
};

/** html2canvas turns the brackets around Latin text the wrong way on a right-to-left page, unless it has a direction of its own. */
const keepBrackets = (value: string) => value.split(/(\([^()\u0600-\u06FF]*\))/).map((part, index) => (index % 2 ? <bdi key={index} dir="ltr">{part}</bdi> : part));

function Rows({ columns, rows }: { columns: string[]; rows: string[][] }) {
    const cell = 'border border-gray-300 px-1.5 py-1 text-left rtl:text-right align-top';
    return (
        <table className="w-full table-fixed border-collapse text-[10px] leading-[13px] text-gray-900">
            <colgroup>{WIDTHS.map((width, index) => <col key={index} style={{ width }} />)}</colgroup>
            <thead>
                <tr className="bg-gray-100">{columns.map((column) => <th key={column} className={`${cell} font-semibold`}>{column}</th>)}</tr>
            </thead>
            <tbody>
                {rows.map((row, index) => (
                    <tr key={index}>
                        {row.map((value, column) => <td key={column} className={cell} style={{ whiteSpace: 'pre-line', overflowWrap: 'anywhere' }}>{keepBrackets(value)}</td>)}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

export default function Print() {
    const { t, i18n } = useTranslation();
    const { columns, rows, filters, notes, auth } = usePage<PageProps>().props;
    const parts = useMemo(() => rows.flatMap(split), [rows]);
    const measure = useRef<HTMLDivElement>(null);
    const sheets = useRef<HTMLDivElement>(null);
    const [pages, setPages] = useState<string[][][] | null>(null);
    const [ready, setReady] = useState(false);
    const [progress, setProgress] = useState('');
    const started = useRef(false);

    // The layout of the normal pages sets the language; this page has no layout. The direction follows the language.
    useEffect(() => {
        i18n.changeLanguage(auth.lang).finally(() => setReady(true));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // The browser cannot draw hundreds of sheets as one picture, so the rows are put on sheets here and drawn one by one.
    useLayoutEffect(() => {
        if (!ready || !measure.current) return;
        const tableHead = measure.current.querySelector('thead')!.getBoundingClientRect().height;
        const room = SHEET.height - 2 * PADDING - FOOTER - tableHead;
        const result: string[][][] = [[]];
        let used = measure.current.querySelector('header')!.getBoundingClientRect().height;
        measure.current.querySelectorAll('tbody tr').forEach((row, index) => {
            const height = row.getBoundingClientRect().height;
            if (used + height > room && result[result.length - 1].length > 0) {
                result.push([]);
                used = 0;
            }
            result[result.length - 1].push(parts[index]);
            used += height;
        });
        setPages(result);
    }, [parts, ready]);

    useEffect(() => {
        if (!pages || started.current || new URLSearchParams(window.location.search).get('download') !== 'pdf') return;
        started.current = true;
        downloadPDF();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pages]);

    const downloadPDF = async () => {
        const elements = Array.from(sheets.current?.children ?? []) as HTMLElement[];
        try {
            let worker: any = html2pdf().set({
                margin: 0,
                filename: `audit-trail-${new Date().toISOString().slice(0, 10)}.pdf`,
                image: { type: 'jpeg', quality: 0.92 },
                html2canvas: { scale: 1.6 },
                jsPDF: { unit: 'in', format: 'a4', orientation: 'landscape', compress: true },
            } as any);
            for (let index = 0; index < elements.length; index++) {
                setProgress(`${index + 1} / ${elements.length}`);
                if (index > 0) worker = worker.get('pdf').then((pdf: any) => { pdf.addPage(); });
                worker = worker.from(elements[index]).toContainer().toCanvas().toPdf();
                await worker;
            }
            await worker.save();
            setTimeout(() => window.close(), 1000);
        } catch (error) {
            console.error('PDF generation failed:', error);
        }
        setProgress('');
    };

    const heading = (
        <header className="pb-3 text-gray-900">
            <div className="flex justify-between items-start gap-6 border-b-2 border-gray-800 pb-2 mb-2">
                <h1 className="text-lg font-bold">{getCompanySetting('company_name') || ''}</h1>
                <h2 className="text-lg font-bold">{t('Audit Trail')}</h2>
            </div>
            <p className="text-[11px] text-gray-700">
                {filters.map((filter, index) => <span key={index} className="inline-block me-4">{filter.label}: <bdi>{filter.value}</bdi></span>)}
            </p>
            {notes.map((note, index) => <p key={index} className="text-[11px] font-semibold">{note}</p>)}
            {rows.length === 0 && <p className="text-[11px]">{t('No records for the selected filters.')}</p>}
        </header>
    );

    return (
        <div className="min-h-screen bg-white">
            <Head title={t('Audit Trail')} />

            {progress && (
                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div className="bg-white p-6 rounded-lg shadow-lg text-lg font-semibold text-gray-700">{t('Generating PDF...')} <bdi>{progress}</bdi></div>
                </div>
            )}

            {!pages && (
                <div ref={measure} style={{ width: SHEET.width, padding: PADDING }}>
                    {heading}
                    <Rows columns={columns} rows={parts} />
                </div>
            )}

            {/* For each sheet html2canvas copies the whole page; html2pdf hands it a copy of the sheet, so the others can be left out. */}
            <div ref={sheets} data-html2canvas-ignore>
                {pages?.map((page, index) => (
                    <div key={index} className="sheet relative bg-white overflow-hidden" style={{ width: SHEET.width, height: SHEET.height, padding: PADDING }}>
                        {index === 0 && heading}
                        {page.length > 0 && <Rows columns={columns} rows={page} />}
                        <div className="absolute inset-x-0 text-center text-[10px] text-gray-600" style={{ bottom: 12 }}>
                            {t('Page')} <bdi>{index + 1} / {pages.length}</bdi>
                        </div>
                    </div>
                ))}
            </div>

            {/* html2canvas measures the text with an img element; as a block it would put every text too low.
                With letter spacing it would draw the letters of an Arabic word apart. */}
            <style>{`
                img { display: inline !important; }
                header * { letter-spacing: normal !important; }
                body { -webkit-print-color-adjust: exact; print-color-adjust: exact; font-family: Arial, sans-serif; }
                @page { margin: 0; size: A4 landscape; }
                @media print { .sheet { break-after: page; } }
            `}</style>
        </div>
    );
}
