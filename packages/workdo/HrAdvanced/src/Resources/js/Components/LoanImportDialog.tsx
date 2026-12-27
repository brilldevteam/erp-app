import { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, CheckCircle2, FileSpreadsheet, LoaderCircle, Upload, XCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pill } from '@/components/list-kit';
import { Money } from './loan-kit';

export interface LoanImportIssue { sheet?: string | null; row: number; severity: 'error' | 'warning'; type: string; field: string | null; message: string }

export interface LoanImportReport {
    ok: boolean;
    committed: boolean;
    type: 'loans';
    sheets: Array<{ sheet: string; first_data_row: number; columns: Record<string, string>; month_columns: number }>;
    summary: {
        rows: number; loans_new: number; duplicates_skipped: number; instalments: number; paid_instalments: number;
        paid_total: number; open_loans: number; open_balance: number; approved_total: number;
    };
    issues: LoanImportIssue[];
    issues_truncated: boolean;
    issue_counts: { error?: number; warning?: number };
    error_types: Record<string, number>;
    warning_types: Record<string, number>;
}

/**
 * Import of the "Loans Record" workbook: dry run first (hra.loans.import), then confirm (hra.loans.import.confirm).
 * The report comes back as the page props `import_report` and `import_mode`; this dialog only shows them while they belong to the chosen file.
 */
export default function LoanImportDialog({ open, onOpenChange, report, mode }: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    report: LoanImportReport | null;
    mode: 'dry_run' | 'import' | null;
}) {
    const { t } = useTranslation();
    const [file, setFile] = useState<File | null>(null);
    const [checkedFile, setCheckedFile] = useState<File | null>(null);
    const [busy, setBusy] = useState<'check' | 'import' | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [severity, setSeverity] = useState<'all' | 'error' | 'warning'>('all');
    const input = useRef<HTMLInputElement>(null);

    const typeLabels: Record<string, string> = {
        unreadable_file: t('The file cannot be read'), missing_column: t('A required column is missing'), too_many_rows: t('Too many rows'),
        unknown_employee: t('Employee not found'), invalid_value: t('Invalid value'), bad_date: t('Invalid date'), no_instalments: t('No instalments found'),
        overpaid: t('More paid than approved'), balance_mismatch: t('Balance does not match'), duplicate: t('Already imported'), stale_balance: t('Balance in the file is out of date'),
    };

    const errorCount = report?.issue_counts?.error ?? 0;
    const warningCount = report?.issue_counts?.warning ?? 0;
    const reportIsCurrent = Boolean(report && file && checkedFile === file);
    const committed = Boolean(report?.committed && mode === 'import');
    const canImport = reportIsCurrent && mode === 'dry_run' && Boolean(report?.ok) && errorCount === 0 && !busy;
    const s = report?.summary;
    const visibleIssues = (report?.issues ?? []).filter(i => severity === 'all' || i.severity === severity);

    const send = (routeName: 'hra.loans.import' | 'hra.loans.import.confirm', kind: 'check' | 'import') => {
        if (!file) return;
        setBusy(kind);
        setErrors({});
        setSeverity('all');
        router.post(route(routeName), { file }, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => setCheckedFile(file),
            onError: e => setErrors(e as Record<string, string>),
            onFinish: () => { setBusy(null); setConfirming(false); },
        });
    };

    const reset = () => {
        setFile(null); setCheckedFile(null); setErrors({}); setSeverity('all');
        if (input.current) input.current.value = '';
    };

    return (
        <>
            <Dialog open={open} onOpenChange={onOpenChange}>
                <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{t('Import loans')}</DialogTitle>
                        <DialogDescription>{t('Choose the Loans Record workbook and press "Check file". Nothing is saved at this step.')}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4">
                        <div className="space-y-1.5">
                            <Label htmlFor="hra-loan-import-file">{t('Excel file')}</Label>
                            <Input
                                id="hra-loan-import-file" ref={input} type="file" accept=".xlsx"
                                onChange={e => { setFile(e.target.files?.[0] ?? null); setCheckedFile(null); setErrors({}); }}
                                disabled={Boolean(busy)}
                            />
                            <p className="text-xs text-muted-foreground">{t('Excel .xlsx file, up to 5 MB.')}</p>
                            <InputError message={errors.file} />
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button disabled={!file || Boolean(busy)} onClick={() => send('hra.loans.import', 'check')}>
                                {busy === 'check' ? <LoaderCircle className="me-2 h-4 w-4 animate-spin" /> : <FileSpreadsheet className="me-2 h-4 w-4" />}
                                {busy === 'check' ? t('Checking...') : t('Check file')}
                            </Button>
                            <Button disabled={!canImport} onClick={() => setConfirming(true)}>
                                {busy === 'import' ? <LoaderCircle className="me-2 h-4 w-4 animate-spin" /> : <Upload className="me-2 h-4 w-4" />}
                                {busy === 'import' ? t('Importing...') : t('Import')}
                            </Button>
                            {file && !reportIsCurrent && !busy && <span className="text-xs text-muted-foreground">{t('Check the file first.')}</span>}
                        </div>
                        {busy && <p className="text-sm text-muted-foreground" role="status">{busy === 'check' ? t('Reading the file. This can take a moment for a large file.') : t('Saving the data. Please do not close this page.')}</p>}

                        {report && s && (reportIsCurrent || committed) && (
                            <div className="space-y-4">
                                {committed ? (
                                    <div className="flex items-start gap-3 rounded-2xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 p-4 text-emerald-800 dark:text-emerald-200" role="status">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" />
                                        <div className="flex-1">
                                            <p className="font-semibold">{t('Import complete')}</p>
                                            <p className="text-sm">{t(':n loans were saved.').replace(':n', String(s.loans_new))}</p>
                                            <Button variant="outline" size="sm" className="mt-3" onClick={reset}>{t('Import another file')}</Button>
                                        </div>
                                    </div>
                                ) : report.ok && errorCount === 0 ? (
                                    <div className="flex items-start gap-3 rounded-2xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 p-4 text-emerald-800 dark:text-emerald-200" role="status">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" />
                                        <div>
                                            <p className="font-semibold">{t('The file is ready to import')}</p>
                                            <p className="text-sm">{warningCount > 0 ? t('There are :n warnings. Warnings do not stop the import, but please read them.').replace(':n', String(warningCount)) : t('No problems found. Nothing has been saved yet.')}</p>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="flex items-start gap-3 rounded-2xl border border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 p-4 text-rose-800 dark:text-rose-200" role="alert">
                                        <XCircle className="mt-0.5 h-5 w-5 shrink-0" />
                                        <div>
                                            <p className="font-semibold">{t('The file cannot be imported yet')}</p>
                                            <p className="text-sm">{t('Fix the :n errors below in your Excel file and check it again. Nothing has been saved.').replace(':n', String(errorCount))}</p>
                                        </div>
                                    </div>
                                )}

                                <dl className="grid grid-cols-2 gap-3 rounded-2xl border p-4 text-sm sm:grid-cols-3">
                                    {([
                                        [t('Rows read'), <bdi key="a" dir="ltr">{s.rows}</bdi>],
                                        [t('New loans'), <bdi key="b" dir="ltr">{s.loans_new}</bdi>],
                                        [t('Already imported (skipped)'), <bdi key="c" dir="ltr">{s.duplicates_skipped}</bdi>],
                                        [t('Instalments'), <bdi key="d" dir="ltr">{s.instalments}</bdi>],
                                        [t('Paid instalments'), <bdi key="e" dir="ltr">{s.paid_instalments}</bdi>],
                                        [t('Paid total'), <Money key="f" value={s.paid_total} />],
                                        [t('Open loans'), <bdi key="g" dir="ltr">{s.open_loans}</bdi>],
                                        [t('Open balance'), <Money key="h" value={s.open_balance} />],
                                        [t('Approved total'), <Money key="i" value={s.approved_total} />],
                                    ] as Array<[string, React.ReactNode]>).map(([label, value]) => (
                                        <div key={label} className="min-w-0"><dt className="text-xs text-muted-foreground">{label}</dt><dd className="mt-0.5 font-semibold">{value}</dd></div>
                                    ))}
                                </dl>

                                <div className="rounded-2xl border">
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3">
                                        <p className="text-sm font-semibold">{t('Issues')}</p>
                                        <div className="flex flex-wrap gap-1.5" role="group" aria-label={t('Filter by severity')}>
                                            {([['all', t('All')], ['error', `${t('Errors')} (${errorCount})`], ['warning', `${t('Warnings')} (${warningCount})`]] as Array<['all' | 'error' | 'warning', string]>).map(([value, label]) => (
                                                <Button key={value} size="sm" variant={severity === value ? 'secondary' : 'outline'} aria-pressed={severity === value} onClick={() => setSeverity(value)}>{label}</Button>
                                            ))}
                                        </div>
                                    </div>
                                    {visibleIssues.length === 0 ? (
                                        <p className="p-6 text-center text-sm text-muted-foreground">{severity === 'all' ? t('The file has no errors or warnings.') : t('No issues of this kind.')}</p>
                                    ) : (
                                        <ul className="max-h-72 divide-y overflow-y-auto">
                                            {visibleIssues.map((issue, index) => (
                                                <li key={index} className="grid gap-1 p-3 text-sm sm:grid-cols-[84px_110px_minmax(0,1fr)] sm:gap-3">
                                                    <span className="text-xs font-medium text-muted-foreground">{issue.row === 0 ? t('File') : `${t('Row')} ${issue.row}`}</span>
                                                    <span><Pill tone={issue.severity === 'error' ? 'rose' : 'amber'}>{issue.severity === 'error' ? t('Error') : t('Warning')}</Pill></span>
                                                    <span className="min-w-0 break-words">
                                                        <span className="block text-xs text-muted-foreground">{typeLabels[issue.type] ?? issue.type}</span>
                                                        {issue.message}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {report.issues_truncated && <p className="flex items-center gap-2 border-t p-3 text-xs text-muted-foreground"><AlertTriangle className="h-4 w-4" />{t('Only the first 500 issues are shown. Fix these and check the file again to see more.')}</p>}
                                </div>
                            </div>
                        )}
                    </div>
                </DialogContent>
            </Dialog>

            <ConfirmationDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={t('Import this file?')}
                message={t('The loans and instalments in the report will be saved. This cannot be undone with one click.')}
                confirmText={t('Import')}
                onConfirm={() => send('hra.loans.import.confirm', 'import')}
            />
        </>
    );
}
