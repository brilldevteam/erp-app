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
import { useExitStatusLabels, useExitTypeLabels, useFinalStatusLabels } from './exit-kit';

export interface ExitImportIssue { sheet?: string | null; row: number; severity: 'error' | 'warning'; type: string; field: string | null; message: string }

export interface ExitImportReport {
    ok: boolean;
    committed: boolean;
    type: 'exit';
    sheets: Array<Record<string, unknown>>;
    summary: { rows: number; cases_new: number; duplicates_skipped: number; by_final_status: Record<string, number>; by_exit_type: Record<string, number> };
    issues: ExitImportIssue[];
    issues_truncated: boolean;
    issue_counts: { error?: number; warning?: number };
    error_types: Record<string, number>;
    warning_types: Record<string, number>;
}

/** What the server flashes once after an import (the page prop `import_report`). */
export interface ExitImportFlash { mode: 'dry_run' | 'import'; report: ExitImportReport }

/**
 * Import of the "Cancelled" (ex-staff) sheet as closed exit cases: dry run first (hra.exits.import, commit=0), then save (commit=1).
 * The report comes back as the page prop `import_report`; it is shown only while it belongs to the chosen file.
 */
export default function ExitImportDialog({ open, onOpenChange, flash }: { open: boolean; onOpenChange: (open: boolean) => void; flash: ExitImportFlash | null }) {
    const { t } = useTranslation();
    const typeNames = useExitTypeLabels();
    const finalNames = useFinalStatusLabels();
    const statusNames = useExitStatusLabels();
    const [file, setFile] = useState<File | null>(null);
    const [checkedFile, setCheckedFile] = useState<File | null>(null);
    const [busy, setBusy] = useState<'check' | 'import' | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [severity, setSeverity] = useState<'all' | 'error' | 'warning'>('all');
    const input = useRef<HTMLInputElement>(null);

    const report = flash?.report ?? null;
    const mode = flash?.mode ?? null;
    const typeLabels: Record<string, string> = {
        unreadable_file: t('The file cannot be read'), missing_column: t('A required column is missing'), too_many_rows: t('Too many rows'),
        unknown_employee: t('Employee not found'), unknown_status: t('Unknown final status'), bad_date: t('Invalid date'),
        duplicate: t('Already imported'), exit_type_assumed: t('Exit type assumed'), open_case: t('The employee has an open case'),
    };

    const errorCount = report?.issue_counts?.error ?? 0;
    const warningCount = report?.issue_counts?.warning ?? 0;
    const reportIsCurrent = Boolean(report && file && checkedFile === file);
    const committed = Boolean(report?.committed && mode === 'import');
    const canImport = reportIsCurrent && mode === 'dry_run' && Boolean(report?.ok) && errorCount === 0 && !busy;
    const s = report?.summary;
    const visibleIssues = (report?.issues ?? []).filter(i => severity === 'all' || i.severity === severity);

    const send = (commit: 0 | 1, kind: 'check' | 'import') => {
        if (!file) return;
        setBusy(kind);
        setErrors({});
        setSeverity('all');
        router.post(route('hra.exits.import'), { file, commit }, {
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

    const breakdown = (title: string, values: Record<string, number> | undefined, names: Record<string, string>) => {
        const entries = Object.entries(values ?? {});
        if (entries.length === 0) return null;
        return (
            <div className="min-w-0">
                <dt className="text-xs text-muted-foreground">{title}</dt>
                <dd className="mt-0.5 space-y-0.5 text-sm">
                    {entries.map(([key, count]) => <p key={key} className="flex justify-between gap-2"><span className="min-w-0 break-words">{names[key] ?? key}</span><bdi dir="ltr" className="font-semibold">{count}</bdi></p>)}
                </dd>
            </div>
        );
    };

    return (
        <>
            <Dialog open={open} onOpenChange={onOpenChange}>
                <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{t('Import ex-staff')}</DialogTitle>
                        <DialogDescription>{t('Choose the workbook with the "Cancelled" sheet and press "Check file". Nothing is saved at this step.')}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4">
                        <div className="space-y-1.5">
                            <Label htmlFor="hra-exit-import-file">{t('Excel file')}</Label>
                            <Input
                                id="hra-exit-import-file" ref={input} type="file" accept=".xlsx"
                                onChange={e => { setFile(e.target.files?.[0] ?? null); setCheckedFile(null); setErrors({}); }}
                                disabled={Boolean(busy)}
                            />
                            <p className="text-xs text-muted-foreground">{t('Excel .xlsx file, up to 5 MB.')}</p>
                            <InputError message={errors.file} />
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button disabled={!file || Boolean(busy)} onClick={() => send(0, 'check')}>
                                {busy === 'check' ? <LoaderCircle className="me-2 h-4 w-4 animate-spin" /> : <FileSpreadsheet className="me-2 h-4 w-4" />}
                                {busy === 'check' ? t('Checking...') : t('Check file')}
                            </Button>
                            <Button disabled={!canImport} onClick={() => setConfirming(true)}>
                                {busy === 'import' ? <LoaderCircle className="me-2 h-4 w-4 animate-spin" /> : <Upload className="me-2 h-4 w-4" />}
                                {busy === 'import' ? t('Importing...') : t('Import')}
                            </Button>
                            {file && !reportIsCurrent && !busy && !committed && <span className="text-xs text-muted-foreground">{t('Check the file first.')}</span>}
                        </div>
                        {busy && <p className="text-sm text-muted-foreground" role="status">{busy === 'check' ? t('Reading the file. This can take a moment for a large file.') : t('Saving the data. Please do not close this page.')}</p>}

                        {report && s && (reportIsCurrent || committed) && (
                            <div className="space-y-4">
                                {committed ? (
                                    <div className="flex items-start gap-3 rounded-2xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 p-4 text-emerald-800 dark:text-emerald-200" role="status">
                                        <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" />
                                        <div className="flex-1">
                                            <p className="font-semibold">{t('Import complete')}</p>
                                            <p className="text-sm">{t(':n exit cases were saved.').replace(':n', String(s.cases_new))}</p>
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

                                <dl className="grid grid-cols-1 gap-3 rounded-2xl border p-4 text-sm sm:grid-cols-3">
                                    <div className="min-w-0"><dt className="text-xs text-muted-foreground">{t('Rows read')}</dt><dd className="mt-0.5 font-semibold"><bdi dir="ltr">{s.rows}</bdi></dd></div>
                                    <div className="min-w-0"><dt className="text-xs text-muted-foreground">{t('New exit cases')}</dt><dd className="mt-0.5 font-semibold"><bdi dir="ltr">{s.cases_new}</bdi></dd></div>
                                    <div className="min-w-0"><dt className="text-xs text-muted-foreground">{t('Already imported (skipped)')}</dt><dd className="mt-0.5 font-semibold"><bdi dir="ltr">{s.duplicates_skipped}</bdi></dd></div>
                                    {breakdown(t('By final status'), s.by_final_status, { ...statusNames, ...finalNames })}
                                    {breakdown(t('By exit type'), s.by_exit_type, typeNames)}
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
                message={t('The ex-staff in the report will be saved as closed exit cases. This cannot be undone with one click.')}
                confirmText={t('Import')}
                onConfirm={() => send(1, 'import')}
            />
        </>
    );
}
