import { useEffect, useState, type ReactNode } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { BookUser, CalendarDays, Download, Edit3, FileText, History, Mail, MapPin, Plus, RefreshCw, ScrollText, ShieldCheck, Trash2, UserRound } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pill } from '@/components/list-kit';
import { formatDate } from '@/utils/helpers';
import DateText from '../../Components/DateText';
import StatusBadge, { useEmployeeStatusLabel } from '../../Components/StatusBadge';
import DocumentStatusBadge from '../../Components/DocumentStatusBadge';
import LoanBalanceCard from '../../Components/LoanBalanceCard';
import { useIsArabic, useLocalizedName } from '../../Components/LocalizedName';
import { DocumentDialog, PassportDialog, ReviewDialog, SalaryDialog, useHolderLabel } from './ShowDialogs';
import { formatMoney, type DocumentRow, type Opt, type ShowProps } from './types';

type TabKey = 'profile' | 'salary' | 'reviews' | 'documents' | 'passport';

function Detail({ label, children, wide = false }: { label: string; children?: ReactNode; wide?: boolean }) {
    const empty = children === null || children === undefined || children === '';
    return (
        <div className={wide ? 'sm:col-span-2 xl:col-span-3' : ''}>
            <p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{label}</p>
            <div className="mt-1 break-words text-sm">{empty ? <span className="text-muted-foreground">-</span> : children}</div>
        </div>
    );
}

function Group({ title, children }: { title: string; children: ReactNode }) {
    return (
        <Card className="rounded-2xl border p-5 shadow-sm shadow-slate-200/40">
            <h3 className="mb-4 text-sm font-semibold">{title}</h3>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">{children}</div>
        </Card>
    );
}

function Empty({ icon: Icon, title, description }: { icon: typeof FileText; title: string; description?: string }) {
    return (
        <div className="p-10 text-center">
            <Icon className="mx-auto mb-3 h-9 w-9 text-muted-foreground" />
            <p className="font-medium">{title}</p>
            {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
        </div>
    );
}

/** Left-to-right text for numbers/codes; renders nothing when empty so Detail shows "-". */
const Ltr = ({ children }: { children?: ReactNode }) => (children === null || children === undefined || children === '' ? null : <bdi>{children}</bdi>);

const Money = ({ value }: { value: unknown }) => <bdi className="tabular-nums">{formatMoney(value)}</bdi>;

export default function Show() {
    const { t } = useTranslation();
    const { employee, documents, passport, salary_history, performance_reviews, options, permissions } = usePage<ShowProps>().props;
    const name = useLocalizedName();
    const arabic = useIsArabic();
    const statusLabel = useEmployeeStatusLabel();
    const holderLabel = useHolderLabel();
    useFlashMessages();

    const requested = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
    const showSalary = permissions.sensitive;
    const tabs: Array<[TabKey, string]> = [['profile', t('Profile')], ...(showSalary ? [['salary', t('Salary')] as [TabKey, string]] : []), ['reviews', t('Reviews')], ['documents', t('Documents')], ['passport', t('Passport custody')]];
    const [tab, setTab] = useState<TabKey>(tabs.some(([key]) => key === requested) ? (requested as TabKey) : 'profile');
    const [uploading, setUploading] = useState(false);
    const [renewing, setRenewing] = useState<DocumentRow | null>(null);
    const [moving, setMoving] = useState(false);
    const [addingSalary, setAddingSalary] = useState(false);
    const [addingReview, setAddingReview] = useState(false);
    const [deleting, setDeleting] = useState<DocumentRow | null>(null);
    const [showOld, setShowOld] = useState(false);

    const pageUrl = usePage().url;
    // Inertia redirects after an upload/renew drop the query string: put the active tab back.
    useEffect(() => {
        const url = new URL(window.location.href);
        const current = url.searchParams.get('tab');
        if (tab === 'profile' ? current === null : current === tab) return;
        if (tab === 'profile') url.searchParams.delete('tab'); else url.searchParams.set('tab', tab);
        window.history.replaceState(window.history.state, '', url.toString());
    }, [pageUrl]);

    const openTab = (value: TabKey) => {
        setTab(value);
        const url = new URL(window.location.href);
        if (value === 'profile') url.searchParams.delete('tab'); else url.searchParams.set('tab', value);
        window.history.replaceState(window.history.state, '', url.toString());
    };

    const { identity, placement, salary, education_nda: nda, contact, leave, banking } = employee;
    const find = (list: Opt[], id: number | null) => (id ? list.find(item => item.id === id) ?? null : null);
    const m = options.masters;
    const displayName = (arabic && identity.name_ar ? identity.name_ar : identity.name) || identity.employee_no;
    const otherName = arabic ? identity.name : identity.name_ar;
    const establishment = find(options.establishments, placement.establishment_id);
    const date = (value: string | null) => (value ? <DateText value={formatDate(value)} /> : null);
    const yesNo = (value: boolean) => (value ? t('Yes') : t('No'));
    const lookup = <T extends { id: number }>(list: T[], id: number | null, pick: (item: T) => string) => { const item = id ? list.find(entry => entry.id === id) : null; return item ? pick(item) : null; };

    const currentDocs = documents.filter(doc => doc.is_current);
    const visibleDocs = showOld ? documents : currentDocs;
    const hasOld = documents.length > currentDocs.length;
    const takenTypeIds = currentDocs.map(doc => doc.document_type_id);
    const passportDocs = documents.filter(doc => doc.type_code === 'passport');
    const days = (doc: DocumentRow) => {
        if (doc.days_to_expiry === null || !doc.is_current) return null;
        return doc.days_to_expiry < 0 ? t('Expired {{days}} days ago', { days: Math.abs(doc.days_to_expiry) }) : t('{{days}} days left', { days: doc.days_to_expiry });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced'), url: route('hra.dashboard') }, { label: t('Employee Profiles'), url: route('hra.employees.index') }, { label: displayName }]}
            pageTitle=""
            pageActions={permissions.edit ? <Button size="sm" onClick={() => router.visit(route('hra.employees.edit', employee.id))}><Edit3 className="me-2 h-4 w-4" />{t('Edit employee')}</Button> : undefined}
        >
            <Head title={`${displayName} · ${t('Employee')}`} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <Card className="rounded-2xl border p-5 shadow-sm shadow-slate-200/40">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center">
                        <span className="flex h-20 w-20 shrink-0 items-center justify-center rounded-2xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300" aria-hidden><UserRound className="h-9 w-9" /></span>
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="truncate text-xl font-semibold">{displayName}</h1>
                                <StatusBadge status={employee.has_profile ? placement.status : null} />
                            </div>
                            {otherName && <p className="mt-0.5 text-sm text-muted-foreground">{otherName}</p>}
                            <div className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted-foreground">
                                <span className="inline-flex items-center gap-1.5"><BookUser className="h-4 w-4" /><bdi>{identity.employee_no}</bdi></span>
                                <span className="inline-flex items-center gap-1.5"><MapPin className="h-4 w-4" />{name(establishment) || t('No establishment')}</span>
                                <span className="inline-flex items-center gap-1.5"><CalendarDays className="h-4 w-4" />{placement.service_years !== null ? `${placement.service_years} ${t('years of service')}` : t('Joining date not set')}</span>
                                <span className="inline-flex items-center gap-1.5"><ShieldCheck className="h-4 w-4" />{employee.login_enabled ? t('Sign-in enabled') : t('Sign-in disabled')}</span>
                            </div>
                        </div>
                    </div>
                    {employee.email_is_placeholder && (
                        <p className="mt-4 flex items-center gap-2 rounded-xl border border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 px-4 py-3 text-sm text-amber-800 dark:text-amber-200"><Mail className="h-4 w-4 shrink-0" />{t('This employee has no real email yet. A placeholder address is used until HR enters one and enables sign-in.')}</p>
                    )}
                    {!employee.has_profile && (
                        <p className="mt-4 rounded-xl border border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 px-4 py-3 text-sm text-blue-800 dark:text-blue-200">{t('This employee has no HR profile yet. Edit the employee to complete it.')}</p>
                    )}
                </Card>

                <div className="flex gap-1 overflow-x-auto rounded-xl border bg-slate-50/50 dark:bg-white/5 p-1" role="tablist" aria-label={t('Employee sections')}>
                    {tabs.map(([key, label]) => (
                        <button key={key} role="tab" aria-selected={tab === key} onClick={() => openTab(key)}
                            className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${tab === key ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200 dark:ring-white/10' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{label}</button>
                    ))}
                    {permissions.view_audit && (
                        <Link href={route('hra.audit.index', { employee_id: employee.id })} className="ms-auto inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium text-muted-foreground hover:bg-background/70 hover:text-foreground"><History className="h-4 w-4" />{t('Audit')}</Link>
                    )}
                </div>

                {tab === 'profile' && (
                    <div className="space-y-4">
                        <Group title={t('Identity')}>
                            <Detail label={t('Employee no')}><Ltr>{identity.employee_no}</Ltr></Detail>
                            <Detail label={t('Name (English)')}>{identity.name}</Detail>
                            <Detail label={t('Name (Arabic)')}>{identity.name_ar}</Detail>
                            <Detail label={t('File no')}><Ltr>{identity.file_no}</Ltr></Detail>
                            <Detail label={t('Salary no')}><Ltr>{identity.salary_no}</Ltr></Detail>
                            <Detail label={t('Gender')}>{identity.gender ? t(identity.gender) : null}</Detail>
                            <Detail label={t('Date of birth')}>{date(identity.date_of_birth)}{identity.age !== null && <span className="text-muted-foreground"> ({identity.age} {t('years')})</span>}</Detail>
                            <Detail label={t('QID number')}><Ltr>{identity.qid_number}</Ltr></Detail>
                            <Detail label={t('Nationality')}>{name(find(m.nationality, identity.nationality_id))}</Detail>
                        </Group>
                        <Group title={t('Placement')}>
                            <Detail label={t('Establishment')}>{name(establishment)}</Detail>
                            <Detail label={t('Work location')}>{name(find(m.work_location, placement.work_location_id))}</Detail>
                            <Detail label={t('Job title')}>{name(find(m.job_title, placement.job_title_id))}</Detail>
                            <Detail label={t('Profession on ID card')}>{name(find(m.id_profession, placement.id_profession_id))}</Detail>
                            <Detail label={t('Grade')}>{name(find(m.grade, placement.grade_id))}</Detail>
                            <Detail label={t('Branch')}>{lookup(options.branches, placement.branch_id, b => b.branch_name)}</Detail>
                            <Detail label={t('Department')}>{lookup(options.departments, placement.department_id, d => d.department_name)}</Detail>
                            <Detail label={t('Designation')}>{lookup(options.designations, placement.designation_id, d => d.designation_name)}</Detail>
                            <Detail label={t('Direct superior')}>{placement.superior_name}</Detail>
                            <Detail label={t('Joining date')}>{date(placement.date_of_joining)}</Detail>
                            <Detail label={t('Status')}>{employee.has_profile ? statusLabel(placement.status) : null}</Detail>
                            <Detail label={t('Exit permission')}>{placement.exit_permission}</Detail>
                            <Detail label={t('Notes')} wide>{placement.notes}</Detail>
                        </Group>
                        <Group title={t('Salary')}>
                            <Detail label={t('Basic salary')}><Money value={salary.basic_salary} /></Detail>
                            <Detail label={t('Accommodation allowance')}><Money value={salary.accommodation_allowance} /></Detail>
                            <Detail label={t('Transport allowance')}><Money value={salary.transport_allowance} /></Detail>
                            <Detail label={t('Other allowance')}><Money value={salary.other_allowance} /></Detail>
                            <Detail label={t('Mobile allowance')}><Money value={salary.mobile_allowance} /></Detail>
                            <Detail label={t('Total salary')}><strong><Money value={salary.total_salary} /></strong></Detail>
                            <Detail label={t('Contract salary')}><Money value={salary.contract_salary} /></Detail>
                            <Detail label={t('Salary as per contract')}>{yesNo(salary.salary_as_per_contract)}</Detail>
                            <Detail label={t('Last contract date')}>{date(salary.last_contract_date)}</Detail>
                            <Detail label={t('Probation end date')}>{date(salary.probation_end_date)}</Detail>
                            <Detail label={t('Old salary')}><Money value={salary.old_salary} /></Detail>
                            <Detail label={t('Last increment date')}>{date(salary.last_increment_date)}</Detail>
                            <Detail label={t('Increment amount')}><Money value={salary.increment_amount} /></Detail>
                            <Detail label={t('Increment %')}>{salary.increment_percentage !== null ? <span dir="ltr">{salary.increment_percentage}%</span> : null}</Detail>
                        </Group>
                        <LoanBalanceCard employeeId={employee.id} />
                        <Group title={t('Education and NDA')}>
                            <Detail label={t('Education')}>{nda.education}</Detail>
                            <Detail label={t('NDA signed')}>{yesNo(nda.nda_signed)}</Detail>
                            <Detail label={t('NDA date')}>{date(nda.nda_date)}</Detail>
                        </Group>
                        <Group title={t('Contact')}>
                            <Detail label={t('Email')}>{employee.email_is_placeholder ? null : <Ltr>{contact.email}</Ltr>}</Detail>
                            <Detail label={t('Mobile')}><Ltr>{contact.mobile_no}</Ltr></Detail>
                            <Detail label={t('Emergency contact name')}>{contact.emergency_contact_name}</Detail>
                            <Detail label={t('Emergency contact relationship')}>{contact.emergency_contact_relationship}</Detail>
                            <Detail label={t('Emergency contact number')}><Ltr>{contact.emergency_contact_number}</Ltr></Detail>
                        </Group>
                        <Group title={t('Leave settings')}>
                            <Detail label={t('Last vacation date')}>{date(leave.last_vacation_date)}</Detail>
                            <Detail label={t('Last re-joining date')}>{date(leave.last_rejoin_date)}</Detail>
                            <Detail label={t('Annual leave days')}>{leave.annual_leave_days}</Detail>
                            <Detail label={t('Air ticket destination')}>{leave.air_ticket_destination}</Detail>
                            <Detail label={t('Air ticket as per contract')}>{yesNo(leave.air_ticket_as_per_contract)}</Detail>
                        </Group>
                        <Group title={t('Banking')}>
                            <Detail label={t('IBAN')}><Ltr>{banking.iban}</Ltr></Detail>
                            <Detail label={t('Bank name')}>{banking.bank_name}</Detail>
                            <Detail label={t('Account holder name')}>{banking.account_holder_name}</Detail>
                            <Detail label={t('Account number')}><Ltr>{banking.account_number}</Ltr></Detail>
                            <Detail label={t('Bank identifier code')}><Ltr>{banking.bank_identifier_code}</Ltr></Detail>
                            <Detail label={t('Bank branch')}>{banking.bank_branch}</Detail>
                        </Group>
                    </div>
                )}

                {tab === 'salary' && showSalary && (
                    <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                        <div className="flex items-center justify-between gap-2 border-b px-5 py-4">
                            <h3 className="font-semibold">{t('Salary history')}</h3>
                            {permissions.edit && <Button size="sm" onClick={() => setAddingSalary(true)}><Plus className="me-2 h-4 w-4" />{t('Add salary record')}</Button>}
                        </div>
                        {salary_history.length === 0 ? <Empty icon={ScrollText} title={t('No salary records yet')} /> : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[760px] text-sm">
                                    <thead className="bg-slate-50/70 dark:bg-white/5 text-xs uppercase tracking-wider text-muted-foreground">
                                        <tr>{[t('Effective date'), t('Basic salary'), t('Allowances'), t('Previous total'), t('New total'), t('Increment'), t('Reason')].map(h => <th key={h} className="px-4 py-3 text-start font-semibold">{h}</th>)}</tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {salary_history.map(row => {
                                            const allowances = [row.accommodation_allowance, row.transport_allowance, row.other_allowance, row.mobile_allowance];
                                            const allowanceTotal = allowances.every(v => typeof v === 'number' || v === null) ? allowances.reduce<number>((s, v) => s + (Number(v) || 0), 0) : '****';
                                            return (
                                                <tr key={row.id}>
                                                    <td className="px-4 py-3 whitespace-nowrap"><DateText value={formatDate(row.effective_date)} /></td>
                                                    <td className="px-4 py-3"><Money value={row.basic_salary} /></td>
                                                    <td className="px-4 py-3"><Money value={allowanceTotal} /></td>
                                                    <td className="px-4 py-3"><Money value={row.previous_total} /></td>
                                                    <td className="px-4 py-3 font-semibold"><Money value={row.new_total} /></td>
                                                    <td className="px-4 py-3"><Money value={row.increment_amount} /></td>
                                                    <td className="px-4 py-3">{row.reason || '-'}</td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </Card>
                )}

                {tab === 'reviews' && (
                    <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                        <div className="flex items-center justify-between gap-2 border-b px-5 py-4">
                            <h3 className="font-semibold">{t('Performance reviews')}</h3>
                            {permissions.edit && <Button size="sm" onClick={() => setAddingReview(true)}><Plus className="me-2 h-4 w-4" />{t('Add review')}</Button>}
                        </div>
                        {performance_reviews.length === 0 ? <Empty icon={ScrollText} title={t('No reviews yet')} /> : (
                            <div className="divide-y">
                                {performance_reviews.map(review => (
                                    <div key={review.id} className="grid gap-2 p-5 sm:grid-cols-[160px_minmax(0,1fr)_auto] sm:items-start">
                                        <div><p className="font-medium"><DateText value={formatDate(review.review_date)} /></p>{review.period_label && <p className="text-xs text-muted-foreground">{review.period_label}</p>}</div>
                                        <p className="text-sm text-muted-foreground">{review.comments || '-'}</p>
                                        <div className="flex flex-wrap gap-2">{review.rating && <Pill tone="blue">{review.rating}</Pill>}{review.score !== null && <Pill tone="emerald"><span dir="ltr">{review.score}/100</span></Pill>}</div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </Card>
                )}

                {tab === 'documents' && (
                    <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-4">
                            <h3 className="font-semibold">{t('Documents')}</h3>
                            <div className="flex flex-wrap items-center gap-2">
                                {hasOld && <Button size="sm" variant="outline" onClick={() => setShowOld(v => !v)}><History className="me-2 h-4 w-4" />{showOld ? t('Hide old versions') : t('Show old versions')}</Button>}
                                {permissions.manage_documents && <Button size="sm" onClick={() => setUploading(true)}><Plus className="me-2 h-4 w-4" />{t('Upload document')}</Button>}
                            </div>
                        </div>
                        {visibleDocs.length === 0 ? <Empty icon={FileText} title={t('No documents yet')} description={t('Upload the QID, passport and other documents of this employee.')} /> : (
                            <div className="divide-y">
                                {visibleDocs.map(doc => (
                                    <div key={doc.id} className={`grid gap-3 p-5 md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1fr)_auto] md:items-center ${doc.is_current ? '' : 'bg-muted/30'}`}>
                                        <div className="flex min-w-0 items-center gap-3">
                                            <span className="shrink-0 rounded-lg bg-primary/10 p-2 text-primary"><FileText className="h-4 w-4" /></span>
                                            <div className="min-w-0">
                                                <p className="truncate font-semibold">{name({ name_en: doc.type_name_en, name_ar: doc.type_name_ar })}</p>
                                                <p className="truncate text-xs text-muted-foreground"><bdi>{doc.number || '-'}</bdi> · {t('Version')} {doc.version}{doc.is_current ? '' : ` · ${t('Old version')}`}</p>
                                            </div>
                                        </div>
                                        <div className="text-sm">
                                            <p><span className="text-muted-foreground">{t('Issued')}: </span>{date(doc.issue_date) ?? '-'}</p>
                                            <p><span className="text-muted-foreground">{t('Expires')}: </span>{date(doc.expiry_date) ?? t('No expiry')}</p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            {doc.is_current ? <DocumentStatusBadge status={doc.status} /> : <Pill tone="slate">{t('Replaced')}</Pill>}
                                            {days(doc) && <span className="text-xs text-muted-foreground">{days(doc)}</span>}
                                        </div>
                                        <div className="flex items-center justify-end gap-1">
                                            {doc.has_file && (doc.can_download ?? permissions.sensitive) && <Button asChild variant="ghost" size="icon" className="h-8 w-8" title={t('Download')}><a href={route('hra.documents.download', doc.id)} aria-label={t('Download')}><Download className="h-4 w-4" /></a></Button>}
                                            {permissions.manage_documents && doc.is_current && <Button variant="ghost" size="icon" className="h-8 w-8" title={t('Renew')} aria-label={t('Renew')} onClick={() => setRenewing(doc)}><RefreshCw className="h-4 w-4" /></Button>}
                                            {permissions.manage_documents && documents.filter(d => d.document_type_id === doc.document_type_id).length === 1 && <Button variant="ghost" size="icon" className="h-8 w-8 hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete')} onClick={() => setDeleting(doc)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </Card>
                )}

                {tab === 'passport' && (
                    <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-4">
                            <div>
                                <h3 className="font-semibold">{t('Passport custody')}</h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {t('Current holder')}: {passport.current
                                        ? <strong>{holderLabel(passport.current.holder)}</strong>
                                        : <span>{t('Never recorded')}</span>}
                                    {passport.current && <span> · <DateText value={formatDate(passport.current.moved_at)} /></span>}
                                </p>
                            </div>
                            {permissions.manage_passport && <Button size="sm" onClick={() => setMoving(true)}><Plus className="me-2 h-4 w-4" />{t('Record movement')}</Button>}
                        </div>
                        {passport.movements.length === 0 ? <Empty icon={BookUser} title={t('No passport movements yet')} /> : (
                            <div className="divide-y">
                                {passport.movements.map(move => (
                                    <div key={move.id} className="grid gap-2 p-5 sm:grid-cols-[170px_minmax(0,1fr)_minmax(0,1fr)] sm:items-center">
                                        <p className="text-sm tabular-nums"><DateText value={move.moved_at} /></p>
                                        <div className="flex flex-wrap items-center gap-2"><Pill tone={move.action === 'in' ? 'emerald' : 'amber'}>{move.action === 'in' ? t('Returned to the HR safe') : t('Taken out')}</Pill><span className="text-sm">{holderLabel(move.holder)}</span></div>
                                        <p className="text-sm text-muted-foreground">{[move.reason, move.handled_by_name ? `${t('Handled by')} ${move.handled_by_name}` : null, move.notes].filter(Boolean).join(' · ') || '-'}</p>
                                    </div>
                                ))}
                            </div>
                        )}
                    </Card>
                )}
            </div>

            {uploading && <DocumentDialog open onClose={() => setUploading(false)} employeeId={employee.id} types={options.document_types} takenTypeIds={takenTypeIds} />}
            {renewing && <DocumentDialog key={renewing.id} open onClose={() => setRenewing(null)} employeeId={employee.id} types={options.document_types} renewing={renewing} takenTypeIds={takenTypeIds} />}
            {moving && <PassportDialog open onClose={() => setMoving(false)} employeeId={employee.id} holders={options.holders} passports={passportDocs} />}
            {addingSalary && <SalaryDialog open onClose={() => setAddingSalary(false)} employeeId={employee.id} />}
            {addingReview && <ReviewDialog open onClose={() => setAddingReview(false)} employeeId={employee.id} />}
            <ConfirmationDialog
                open={Boolean(deleting)}
                onOpenChange={() => setDeleting(null)}
                title={t('Delete document')}
                message={t('Are you sure you want to delete this document?')}
                confirmText={t('Delete')}
                variant="destructive"
                onConfirm={() => { if (deleting) router.delete(route('hra.documents.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) }); }}
            />
        </AuthenticatedLayout>
    );
}
