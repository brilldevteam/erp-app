import { useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, Building2, CheckCircle2, Download, FileSpreadsheet, FileText, ListChecks, LoaderCircle, Upload, UserPlus, Users, XCircle } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Card, CardContent } from '@/components/ui/card';
import { EmptyList, Pill, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import InputError from '@/components/ui/input-error';

interface Issue { sheet?: string; row: number; severity: 'error' | 'warning'; type: string; field: string | null; message: string }

interface Report {
    ok: boolean;
    committed: boolean;
    sheet: string | null;
    header_row: number | null;
    columns: Record<string, string>;
    summary: {
        rows: number; employees_new: number; employees_updated: number; ex_staff_rows?: number; ex_staff_new?: number; ex_staff_updated?: number; users_new: number; documents: number;
        masters_new: number; establishments_new: number; departments_new: number; branches_new: number;
    };
    new_masters: Array<{ type: string; name: string }>;
    issues: Issue[];
    issues_truncated: boolean;
    issue_counts: { error?: number; warning?: number };
    error_types: Record<string, number>;
    warning_types: Record<string, number>;
}

interface Props {
    limits: { max_mb: number; max_rows: number };
    report: Report | null;
    mode: 'dry_run' | 'import' | null;
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[72px_110px_minmax(0,1fr)_minmax(0,3fr)]';

export default function Index() {
    const { t } = useTranslation();
    const { limits, report, mode } = usePage<Props>().props;
    const [file, setFile] = useState<File | null>(null);
    const [checkedFile, setCheckedFile] = useState<File | null>(null);
    const [createMasters, setCreateMasters] = useState(true);
    const [includeCancelled, setIncludeCancelled] = useState(true);
    const [busy, setBusy] = useState<'check' | 'import' | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [severity, setSeverity] = useState<'all' | 'error' | 'warning'>('all');
    const input = useRef<HTMLInputElement>(null);
    useFlashMessages();

    const typeLabels: Record<string, string> = {
        work_location: t('Work location'), job_title: t('Job title'), id_profession: t('ID profession'),
        grade: t('Grade'), nationality: t('Nationality'), airport: t('Airport'),
    };

    const fieldLabels: Record<string, string> = {
        employee_no: t('Employee no'), name: t('Name (English)'), name_en: t('Name (English)'), name_ar: t('Name (Arabic)'), file_no: t('File no'), salary_no: t('Salary no'),
        gender: t('Gender'), date_of_birth: t('Date of birth'), qid_number: t('QID number'), qid_expiry: t('QID expiry date'), nationality: t('Nationality'),
        passport_number: t('Passport number'), passport_expiry: t('Passport expiry date'), establishment: t('Establishment'), work_location: t('Work location'),
        job_title: t('Job title'), id_profession: t('Profession on ID card'), grade: t('Grade'), branch: t('Branch'), department: t('Department'), designation: t('Designation'),
        date_of_joining: t('Joining date'), joining_date: t('Joining date'), status: t('Status'), email: t('Email'), mobile_no: t('Mobile'), mobile: t('Mobile'),
        basic_salary: t('Basic salary'), iban: t('IBAN'), bank_name: t('Bank name'), account_number: t('Account number'), bank_identifier_code: t('Bank identifier code'),
        emergency_contact_name: t('Emergency contact name'), emergency_contact_number: t('Emergency contact number'), superior: t('Direct superior'),
        health_card_expiry: t('Health card expiry date'), contract_expiry: t('Contract expiry date'), notes: t('Notes'), file: t('File'),
    };
    const fieldLabel = (key: string | null) => (key ? (fieldLabels[key] ?? key) : '-');
    const capitalise = (value: string) => (value ? value.charAt(0).toUpperCase() + value.slice(1) : value);

    const errorCount = report?.issue_counts?.error ?? 0;
    const warningCount = report?.issue_counts?.warning ?? 0;
    // The report only counts while it belongs to the file that is currently chosen.
    const reportIsCurrent = Boolean(report && file && checkedFile === file);
    const committed = Boolean(report?.committed && mode === 'import');
    const canImport = reportIsCurrent && mode === 'dry_run' && Boolean(report?.ok) && errorCount === 0 && !busy;

    const send = (routeName: 'hra.import.analyse' | 'hra.import.confirm', kind: 'check' | 'import') => {
        if (!file) return;
        setBusy(kind);
        setErrors({});
        setSeverity('all');
        router.post(route(routeName), { file, create_masters: createMasters ? 1 : 0, include_cancelled: includeCancelled ? 1 : 0 }, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setCheckedFile(file),
            onError: e => setErrors(e as Record<string, string>),
            onFinish: () => { setBusy(null); setConfirming(false); },
        });
    };

    const reset = () => {
        setFile(null); setCheckedFile(null); setErrors({}); setSeverity('all');
        if (input.current) input.current.value = '';
        router.get(route('hra.import.index'));
    };

    const visibleIssues = (report?.issues ?? []).filter(i => severity === 'all' || i.severity === severity);
    const s = report?.summary;

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('HR Import') }]} pageTitle={t('HR Import')}>
            <Head title={t('HR Import')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <Card className="rounded-2xl border shadow-sm shadow-slate-200/40">
                    <CardContent className="space-y-5 p-5 sm:p-6">
                        <div>
                            <h2 className="text-base font-semibold">{t('Import employees from Excel')}</h2>
                            <ol className="mt-2 list-decimal space-y-1 ps-5 text-sm text-muted-foreground">
                                <li>{t('Download the template and fill it in, or use your own file with the same column titles.')}</li>
                                <li>{t('Choose the file and press "Check file". Nothing is saved at this step.')}</li>
                                <li>{t('Fix every error shown in the report, then check the file again.')}</li>
                                <li>{t('When the report has no errors, press "Import" to save everything.')}</li>
                            </ol>
                            <p className="mt-2 text-xs text-muted-foreground">{t('Excel .xlsx file, up to :mb MB and :rows rows.').replace(':mb', String(limits.max_mb)).replace(':rows', String(limits.max_rows))}</p>
                        </div>

                        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
                            <div className="space-y-1.5">
                                <Label htmlFor="hra-import-file">{t('Excel file')}</Label>
                                <Input
                                    id="hra-import-file" ref={input} type="file" accept=".xlsx"
                                    onChange={e => { setFile(e.target.files?.[0] ?? null); setCheckedFile(null); setErrors({}); }}
                                    disabled={Boolean(busy)}
                                />
                                <InputError message={errors.file} />
                            </div>
                            <Button variant="outline" asChild className="h-10">
                                <a href={route('hra.import.template')}><Download className="me-2 h-4 w-4" />{t('Download template')}</a>
                            </Button>
                        </div>

                        <label className="flex cursor-pointer items-start gap-2 text-sm">
                            <Checkbox checked={createMasters} onCheckedChange={v => setCreateMasters(Boolean(v))} className="mt-0.5" />
                            <span>
                                {t('Create missing lists automatically')}
                                <span className="block text-xs text-muted-foreground">{t('New job titles, grades, nationalities, work locations and similar values found in the file are added. If this is off, an unknown value is reported as an error.')}</span>
                            </span>
                        </label>

                        <label className="flex cursor-pointer items-start gap-2 text-sm">
                            <Checkbox checked={includeCancelled} onCheckedChange={v => setIncludeCancelled(Boolean(v))} className="mt-0.5" />
                            <span>
                                {t('Include the ex-staff sheet "Cancelled"')}
                                <span className="block text-xs text-muted-foreground">{t('If the file has a sheet named "Cancelled", those people are added as ex-staff (sign-in off). Import their exit records afterwards from the Exit cases page.')}</span>
                            </span>
                        </label>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button disabled={!file || Boolean(busy)} onClick={() => send('hra.import.analyse', 'check')}>
                                {busy === 'check' ? <LoaderCircle className="me-2 h-4 w-4 animate-spin" /> : <FileSpreadsheet className="me-2 h-4 w-4" />}
                                {busy === 'check' ? t('Checking...') : t('Check file')}
                            </Button>
                            <Button variant="default" disabled={!canImport} onClick={() => setConfirming(true)}>
                                {busy === 'import' ? <LoaderCircle className="me-2 h-4 w-4 animate-spin" /> : <Upload className="me-2 h-4 w-4" />}
                                {busy === 'import' ? t('Importing...') : t('Import')}
                            </Button>
                            {file && !reportIsCurrent && !busy && <span className="text-xs text-muted-foreground">{t('Check the file first.')}</span>}
                        </div>
                        {busy && <p className="text-sm text-muted-foreground" role="status">{busy === 'check' ? t('Reading the file. This can take a moment for a large file.') : t('Saving the data. Please do not close this page.')}</p>}
                    </CardContent>
                </Card>

                {report && (reportIsCurrent || committed) && s && (
                    <>
                        {committed ? (
                            <div className="flex items-start gap-3 rounded-2xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 p-5 text-emerald-800 dark:text-emerald-200" role="status">
                                <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" />
                                <div className="flex-1">
                                    <p className="font-semibold">{t('Import complete')}</p>
                                    <p className="text-sm">{t(':new new and :updated updated employees were saved.').replace(':new', String(s.employees_new + (s.ex_staff_new ?? 0))).replace(':updated', String(s.employees_updated + (s.ex_staff_updated ?? 0)))}</p>
                                    <Button variant="outline" size="sm" className="mt-3" onClick={reset}>{t('Import another file')}</Button>
                                </div>
                            </div>
                        ) : report.ok && errorCount === 0 ? (
                            <div className="flex items-start gap-3 rounded-2xl border border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 p-5 text-emerald-800 dark:text-emerald-200" role="status">
                                <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" />
                                <div>
                                    <p className="font-semibold">{t('The file is ready to import')}</p>
                                    <p className="text-sm">{warningCount > 0 ? t('There are :n warnings. Warnings do not stop the import, but please read them.').replace(':n', String(warningCount)) : t('No problems found. Nothing has been saved yet.')}</p>
                                </div>
                            </div>
                        ) : (
                            <div className="flex items-start gap-3 rounded-2xl border border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 p-5 text-rose-800 dark:text-rose-200" role="alert">
                                <XCircle className="mt-0.5 h-5 w-5 shrink-0" />
                                <div>
                                    <p className="font-semibold">{t('The file cannot be imported yet')}</p>
                                    <p className="text-sm">{t('Fix the :n errors below in your Excel file and check it again. Nothing has been saved.').replace(':n', String(errorCount))}</p>
                                </div>
                            </div>
                        )}

                        <SummaryCards label={t('Import summary')} cards={[
                            { label: t('Rows read'), value: s.rows, icon: FileSpreadsheet, tone: 'blue' },
                            { label: t('New employees'), value: s.employees_new, icon: UserPlus, tone: 'emerald', show: s.employees_new > 0 },
                            { label: t('Employees updated'), value: s.employees_updated, icon: Users, tone: 'violet', show: s.employees_updated > 0 },
                            { label: t('Ex-staff added'), value: s.ex_staff_new ?? 0, icon: UserPlus, tone: 'amber', show: (s.ex_staff_new ?? 0) > 0 },
                            { label: t('Ex-staff updated'), value: s.ex_staff_updated ?? 0, icon: Users, tone: 'violet', show: (s.ex_staff_updated ?? 0) > 0 },
                            { label: t('Documents'), value: s.documents, icon: FileText, tone: 'blue', show: s.documents > 0 },
                        ]} />
                        <SummaryCards label={t('Import details')} cards={[
                            { label: t('New logins (sign-in off)'), value: s.users_new, icon: UserPlus, tone: 'blue', show: s.users_new > 0 },
                            { label: t('New list items'), value: s.masters_new, icon: ListChecks, tone: 'amber', show: s.masters_new > 0 },
                            { label: t('New establishments'), value: s.establishments_new, icon: Building2, tone: 'amber', show: s.establishments_new > 0 },
                            { label: t('New departments and branches'), value: s.departments_new + s.branches_new, icon: Building2, tone: 'amber', show: s.departments_new + s.branches_new > 0 },
                        ]} />

                        {report.new_masters.length > 0 && (
                            <Card className="rounded-2xl border shadow-sm shadow-slate-200/40">
                                <CardContent className="space-y-3 p-5">
                                    <p className="text-sm font-semibold">{t('New list items that will be created')}</p>
                                    <div className="flex flex-wrap gap-2">
                                        {report.new_masters.map((m, i) => (
                                            <Pill key={`${m.type}-${m.name}-${i}`} tone="amber">{typeLabels[m.type] ?? capitalise(m.type.replace(/_/g, ' '))}: {capitalise(m.name)}</Pill>
                                        ))}
                                    </div>
                                </CardContent>
                            </Card>
                        )}

                        <TableCard
                            gridClass={GRID}
                            title={
                                <>
                                    <p className="font-semibold">{t('Issues')}</p>
                                    <div className="flex flex-wrap gap-1.5" role="group" aria-label={t('Filter by severity')}>
                                        {([['all', t('All')], ['error', `${t('Errors')} (${errorCount})`], ['warning', `${t('Warnings')} (${warningCount})`]] as Array<['all' | 'error' | 'warning', string]>).map(([value, label]) => (
                                            <Button key={value} size="sm" variant={severity === value ? 'secondary' : 'outline'} aria-pressed={severity === value} onClick={() => setSeverity(value)}>{label}</Button>
                                        ))}
                                    </div>
                                </>
                            }
                            headers={[{ label: t('Row') }, { label: t('Severity') }, { label: t('Field') }, { label: t('Problem') }]}
                            isEmpty={!visibleIssues.length}
                            empty={<EmptyList icon={CheckCircle2} title={t('No issues')} description={severity === 'all' ? t('The file has no errors or warnings.') : t('No issues of this kind.')} />}
                            footer={report.issues_truncated ? <p className="flex items-center gap-2 p-3 text-xs text-muted-foreground"><AlertTriangle className="h-4 w-4" />{t('Only the first 500 issues are shown. Fix these and check the file again to see more.')}</p> : undefined}
                        >
                            {visibleIssues.map((issue, index) => (
                                <TableRow key={index} gridClass={GRID}>
                                    <p className="text-sm font-medium tabular-nums">{issue.row === 0 ? t('File') : issue.row}{issue.sheet && issue.row !== 0 && issue.sheet !== report.sheet ? <span className="block text-[10px] font-normal text-muted-foreground">{issue.sheet}</span> : null}</p>
                                    <div><Pill tone={issue.severity === 'error' ? 'rose' : 'amber'}>{issue.severity === 'error' ? t('Error') : t('Warning')}</Pill></div>
                                    <p className="text-sm text-muted-foreground" title={issue.field ?? undefined}>{fieldLabel(issue.field)}</p>
                                    <p className="text-sm">{issue.message}</p>
                                </TableRow>
                            ))}
                        </TableCard>
                    </>
                )}
            </div>

            <ConfirmationDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={t('Import this file?')}
                message={t('The employees, documents and list items in the report will be saved. This cannot be undone with one click.')}
                confirmText={t('Import')}
                onConfirm={() => send('hra.import.confirm', 'import')}
            />
        </AuthenticatedLayout>
    );
}
