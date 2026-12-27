import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertCircle, Briefcase, Building2, CalendarDays, CheckCircle2, ChevronDown, Clock3, Eye, FileText, Landmark, Mail, MapPin, MoreHorizontal, Phone, Timer, UserRound, Users } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { formatDate, getImagePath, formatCurrency } from '@/utils/helpers';
import { useFormFields } from '@/hooks/useFormFields';
import AttendanceHistoryPanel from '../../Components/AttendanceHistoryPanel';
import { employeeAddressText, employeeCountryAddress } from './EmployeeAddressFields';
import { addressCountryCode } from '@/types/address';
import { legacyAddressFields } from '@/components/country-address-fields';

const tabs = [['overview', 'Overview'], ['employment', 'Employment'], ['contact', 'Contact'], ['banking', 'Bank details'], ['hours', 'Hours & rates'], ['documents', 'Documents'], ['attendance', 'Attendance']];
const typeNames: Record<string, string> = { '0': 'Full Time', '1': 'Part Time', '2': 'Temporary', '3': 'Contract' };
const genderNames: Record<string, string> = { '0': 'Male', '1': 'Female', '2': 'Other' };

function Metric({ label, value, icon: Icon, tone = 'text-foreground', note }: { label: string; value: string; icon: any; tone?: string; note?: string }) {
    return <Card><CardContent className="flex items-start justify-between p-5"><div className="min-w-0"><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{label}</p><p className={`mt-2 text-2xl font-semibold ${tone}`}>{value}</p>{note && <p className="mt-1 truncate text-xs text-muted-foreground">{note}</p>}</div><span className="shrink-0 rounded-xl bg-primary/10 p-2.5 text-primary"><Icon className="h-5 w-5" /></span></CardContent></Card>;
}

function Detail({ label, value, wide = false }: { label: string; value?: any; wide?: boolean }) {
    return <div className={wide ? 'sm:col-span-2' : ''}><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{label}</p><div className="mt-1 break-words text-sm">{value === null || value === undefined || value === '' ? <span className="text-muted-foreground">Not provided</span> : value}</div></div>;
}

function serviceLength(joined?: string) {
    if (!joined) return null;
    const plain = String(joined).match(/^(\d{4})-(\d{2})-(\d{2})$/);
    const start = plain ? new Date(Number(plain[1]), Number(plain[2]) - 1, Number(plain[3])) : new Date(joined);
    const now = new Date();
    if (Number.isNaN(start.getTime()) || start > now) return null;
    const months = (now.getFullYear() - start.getFullYear()) * 12 + now.getMonth() - start.getMonth() - (now.getDate() < start.getDate() ? 1 : 0);
    const years = Math.floor(months / 12);
    const rest = months % 12;
    if (months < 1) return 'Under a month';
    return [years ? `${years} yr${years > 1 ? 's' : ''}` : '', rest ? `${rest} mo` : ''].filter(Boolean).join(' ');
}

export default function Show() {
    const { employee, documents = [], attendanceHistory, attendanceFilters, attendanceSummary, auth } = usePage<any>().props;
    const { t, i18n } = useTranslation();
    const requestedTab = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
    const [tab, setTab] = useState(requestedTab && tabs.some(([value]) => value === requestedTab) ? requestedTab : 'overview');
    const customFields = useFormFields('getCustomFields', { module: 'Hrm', sub_module: 'Employee', id: employee.id }, () => {}, {}, 'view', t);
    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));

    const name = employee.user?.name || employee.employee_id;
    const type = typeNames[employee.employment_type] || employee.employment_type;
    const gender = genderNames[employee.gender] || employee.gender;
    const hasPhoto = employee.user?.avatar && !String(employee.user.avatar).endsWith('avatar.png');
    const summary = attendanceSummary || {};
    const total = Math.max(1, Number(summary.total_records || 0));
    const address = employeeAddressText(employee);
    const countryCode = addressCountryCode(employeeCountryAddress(employee));
    const legacyFields = legacyAddressFields(employeeCountryAddress(employee), countryCode);
    const missing = [
        !employee.shift && t('No shift assigned'),
        !employee.bank_name && !employee.account_number && t('Bank details are missing'),
        !employee.emergency_contact_name && t('No emergency contact'),
        !documents.length && t('No documents uploaded'),
    ].filter(Boolean) as string[];

    const openTab = (value: string) => {
        setTab(value);
        const url = new URL(window.location.href);
        if (value === 'overview') url.searchParams.delete('tab'); else url.searchParams.set('tab', value);
        window.history.replaceState(window.history.state, '', url.toString());
    };

    const documentList = documents.length ? <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{documents.map((doc: any, index: number) => {
        const file = doc.file_path || doc.document;
        return <div key={doc.id || index} className="flex items-center gap-3 rounded-xl border p-4"><span className="shrink-0 rounded-lg bg-primary/10 p-2 text-primary"><FileText className="h-4 w-4" /></span><div className="min-w-0 flex-1"><p className="truncate text-sm font-medium">{doc.document_name || doc.title || t('Document')}</p><p className="truncate text-xs text-muted-foreground">{file ? String(file).split('/').pop() : t('No file')}</p></div>{file && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" asChild><a href={getImagePath(file)} target="_blank" rel="noopener noreferrer" aria-label={t('View document')}><Eye className="h-4 w-4" /></a></Button>}</div>;
    })}</div> : <div className="p-10 text-center"><FileText className="mx-auto mb-3 h-9 w-9 text-muted-foreground" /><p className="font-medium">{t('No documents yet')}</p><p className="text-sm text-muted-foreground">{t('Documents uploaded for this employee will appear here.')}</p></div>;

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Employees'), url: route('hrm.employees.index') }, { label: name }]} pageTitle="">
            <Head title={`${name} · ${t('Employee')}`} />
            <div className="mx-auto max-w-[1500px] space-y-5 pb-8">
                <section className="rounded-2xl border bg-background p-5 shadow-sm sm:p-6">
                    <div className="flex flex-col gap-5 xl:flex-row xl:items-start xl:justify-between">
                        <div className="flex min-w-0 flex-1 items-start gap-3">
                            {hasPhoto
                                ? <img src={getImagePath(employee.user.avatar)} alt={name} className="h-12 w-12 shrink-0 rounded-xl object-cover" />
                                : <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-lg font-semibold text-primary">{String(name).charAt(0).toUpperCase()}</div>}
                            <div className="min-w-0 flex-1">
                                <div className="flex min-w-0 items-center gap-2"><h1 className="min-w-0 truncate text-xl font-semibold sm:text-2xl" title={name}>{name}</h1><Badge variant="outline" className="shrink-0">{employee.employee_id}</Badge></div>
                                <div className="mt-1 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">{type && <Badge variant="outline" className="shrink-0 border-transparent bg-emerald-100 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300">{t(type)}</Badge>}<p className="min-w-0 truncate text-sm text-muted-foreground">{employee.designation?.designation_name || t('No designation')} · {employee.user?.email || t('No email')}</p></div>
                            </div>
                        </div>
                        <div className="flex shrink-0 flex-wrap gap-2 xl:flex-nowrap">
                            {(can('view-set-salary') || can('manage-leave-applications')) && <DropdownMenu><DropdownMenuTrigger asChild><Button><Briefcase className="mr-2 h-4 w-4" />{t('HR actions')}<ChevronDown className="ml-2 h-4 w-4" /></Button></DropdownMenuTrigger><DropdownMenuContent align="end">
                                {can('view-set-salary') && <DropdownMenuItem onClick={() => router.visit(route('hrm.set-salary.show', employee.id))}>{t('Salary setup')}</DropdownMenuItem>}
                                {can('manage-leave-applications') && <DropdownMenuItem onClick={() => router.visit(route('hrm.leave-applications.index'))}>{t('Leave applications')}</DropdownMenuItem>}
                                <DropdownMenuItem onClick={() => openTab('attendance')}>{t('Attendance history')}</DropdownMenuItem>
                            </DropdownMenuContent></DropdownMenu>}
                            {can('edit-employees') && <Button variant="outline" onClick={() => router.visit(route('hrm.employees.edit', employee.id))}>{t('Edit')}</Button>}
                            <DropdownMenu><DropdownMenuTrigger asChild><Button variant="outline" size="icon"><MoreHorizontal className="h-4 w-4" /><span className="sr-only">{t('More actions')}</span></Button></DropdownMenuTrigger><DropdownMenuContent align="end"><DropdownMenuItem onClick={() => router.visit(route('hrm.employees.index'))}><Users className="mr-2 h-4 w-4" />{t('All employees')}</DropdownMenuItem><DropdownMenuItem onClick={() => openTab('documents')}><FileText className="mr-2 h-4 w-4" />{t('Documents')}</DropdownMenuItem></DropdownMenuContent></DropdownMenu>
                        </div>
                    </div>
                    <nav className="mt-6 flex gap-1 overflow-x-auto border-b" role="tablist" aria-label={t('Employee profile')}>
                        {tabs.map(([value, label]) => <button key={value} role="tab" aria-selected={tab === value} onClick={() => openTab(value)} className={`whitespace-nowrap border-b-2 px-4 py-3 text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${tab === value ? 'border-primary text-primary' : 'border-transparent text-muted-foreground hover:text-foreground'}`}>{t(label)}</button>)}
                    </nav>
                </section>

                {tab === 'overview' && <>
                    <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <Metric label={t('Time with company')} value={serviceLength(employee.date_of_joining) || '—'} icon={CalendarDays} note={employee.date_of_joining ? `${t('Joined')} ${formatDate(employee.date_of_joining)}` : t('Joining date not set')} />
                        <Metric label={t('Days present')} value={`${summary.present_count || 0}`} icon={CheckCircle2} tone="text-emerald-700 dark:text-emerald-300" note={attendanceFilters?.label} />
                        <Metric label={t('Hours worked')} value={`${Number(summary.net_hours || 0).toFixed(1)}`} icon={Timer} note={Number(summary.overtime_hours) > 0 ? `${Number(summary.overtime_hours).toFixed(1)} ${t('overtime hours')}` : attendanceFilters?.label} />
                        <Metric label={t('Documents')} value={`${documents.length}`} icon={FileText} tone={documents.length ? '' : 'text-amber-700 dark:text-amber-300'} />
                    </section>
                    <section className="grid gap-5 xl:grid-cols-[1.45fr_1fr]">
                        <Card><CardHeader><CardTitle>{t('Attendance breakdown')}</CardTitle><p className="text-sm text-muted-foreground">{attendanceFilters?.label || t('This month')} · {summary.total_records || 0} {t('records')}</p></CardHeader><CardContent className="space-y-4">
                            {[['Present', summary.present_count, 'bg-primary'], ['Half day', summary.half_day_count, 'bg-amber-500'], ['Absent', summary.absent_count, 'bg-rose-500']].map(([label, value, color]) => <div key={label as string}><div className="mb-1.5 flex justify-between text-sm"><span>{t(label as string)}</span><strong>{Number(value || 0)} {t('days')}</strong></div><div className="h-2 rounded-full bg-muted"><div className={`h-2 rounded-full ${color}`} style={{ width: `${Math.min(100, Number(value || 0) / total * 100)}%` }} /></div></div>)}
                            <div className="flex justify-between border-t pt-4 text-sm"><span className="text-muted-foreground">{t('Overtime')}</span><strong>{Number(summary.overtime_hours || 0).toFixed(1)} {t('hours')}</strong></div>
                        </CardContent></Card>
                        <Card><CardHeader><CardTitle>{t('Employment snapshot')}</CardTitle><p className="text-sm text-muted-foreground">{t('Where this employee sits in the company')}</p></CardHeader><CardContent className="space-y-4 text-sm">
                            <div className="flex gap-3"><Building2 className="h-4 w-4 text-muted-foreground" /><span>{employee.branch?.branch_name || t('No branch')}</span></div>
                            <div className="flex gap-3"><Users className="h-4 w-4 text-muted-foreground" /><span>{employee.department?.department_name || t('No department')}</span></div>
                            <div className="flex gap-3"><Briefcase className="h-4 w-4 text-muted-foreground" /><span>{employee.designation?.designation_name || t('No designation')}</span></div>
                            <div className="flex gap-3"><Clock3 className="h-4 w-4 text-muted-foreground" /><span>{employee.shift_name || t('No shift assigned')}</span></div>
                            <div className="flex justify-between border-t pt-4"><span className="text-muted-foreground">{t('Employment type')}</span><strong>{type ? t(type) : t('Not set')}</strong></div>
                        </CardContent></Card>
                    </section>
                    <section className="grid gap-5 lg:grid-cols-3">
                        <Card><CardHeader><CardTitle>{t('Attention')}</CardTitle></CardHeader><CardContent className="space-y-3">{missing.length ? missing.map(item => <div key={item} className="flex gap-3 rounded-xl border p-3"><AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-300" /><p className="text-sm font-medium">{item}</p></div>) : <p className="text-sm text-muted-foreground">{t('Profile is complete. Nothing needs attention.')}</p>}</CardContent></Card>
                        <Card><CardHeader><CardTitle>{t('Contact')}</CardTitle></CardHeader><CardContent className="space-y-4 text-sm">
                            <div className="flex gap-3"><Mail className="h-4 w-4 shrink-0 text-muted-foreground" /><span className="break-all">{employee.user?.email || t('Not provided')}</span></div>
                            <div className="flex gap-3"><MapPin className="h-4 w-4 shrink-0 text-muted-foreground" /><span>{address || t('No address')}</span></div>
                            <div className="border-t pt-4"><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Emergency contact')}</p><div className="mt-2 flex gap-3"><UserRound className="h-4 w-4 shrink-0 text-muted-foreground" /><span>{employee.emergency_contact_name || t('Not provided')}{employee.emergency_contact_relationship ? ` · ${employee.emergency_contact_relationship}` : ''}</span></div><div className="mt-2 flex gap-3"><Phone className="h-4 w-4 shrink-0 text-muted-foreground" /><span>{employee.emergency_contact_number || t('Not provided')}</span></div></div>
                        </CardContent></Card>
                        <Card><CardHeader><CardTitle>{t('Personal details')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                            <div className="flex justify-between"><span className="text-muted-foreground">{t('Date of birth')}</span><strong>{employee.date_of_birth ? formatDate(employee.date_of_birth) : t('Not set')}</strong></div>
                            <div className="flex justify-between"><span className="text-muted-foreground">{t('Gender')}</span><strong>{gender ? t(gender) : t('Not set')}</strong></div>
                            <div className="flex justify-between"><span className="text-muted-foreground">{t('Rate per hour')}</span><strong>{employee.rate_per_hour ? formatCurrency(employee.rate_per_hour) : t('Not set')}</strong></div>
                            <div className="flex justify-between"><span className="text-muted-foreground">{t('Bank')}</span><strong className="truncate pl-3">{employee.bank_name || t('Not set')}</strong></div>
                            {customFields.length > 0 && <div className="space-y-3 border-t pt-3">{customFields.map((field: any, index: number) => <div key={index} className="flex justify-between gap-3"><span className="text-muted-foreground">{field.label}</span><div className="text-right font-semibold">{field.component}</div></div>)}</div>}
                        </CardContent></Card>
                    </section>
                </>}

                {tab === 'employment' && <Card><CardHeader><CardTitle>{t('Employment')}</CardTitle><p className="text-sm text-muted-foreground">{t('Role, placement and working pattern')}</p></CardHeader><CardContent className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                    <Detail label={t('Employee ID')} value={employee.employee_id} /><Detail label={t('Employment type')} value={type ? t(type) : null} /><Detail label={t('Date of joining')} value={employee.date_of_joining ? formatDate(employee.date_of_joining) : null} />
                    <Detail label={t('Branch')} value={employee.branch?.branch_name} /><Detail label={t('Department')} value={employee.department?.department_name} /><Detail label={t('Designation')} value={employee.designation?.designation_name} />
                    <Detail label={t('Shift')} value={employee.shift_name} /><Detail label={t('Date of birth')} value={employee.date_of_birth ? formatDate(employee.date_of_birth) : null} /><Detail label={t('Gender')} value={gender ? t(gender) : null} />
                    <Detail label={t('Passport Number')} value={employee.passport_number} />
                    <Detail label={t('Nationality')} value={employee.nationality_code ? (new Intl.DisplayNames([i18n.resolvedLanguage || 'en'], { type: 'region' }).of(employee.nationality_code) || employee.nationality_code) : ''} />
                    {customFields.map((field: any, index: number) => <Detail key={index} label={field.label} value={field.component} />)}
                </CardContent></Card>}

                {tab === 'contact' && <section className="grid gap-5 xl:grid-cols-2">
                    <Card><CardHeader><CardTitle>{t('Address')}</CardTitle></CardHeader><CardContent className="grid gap-5 sm:grid-cols-2"><Detail label={t('Email')} value={employee.user?.email} wide /><Detail label={t('Country')} value={employee.country} />{countryCode === 'QA' ? <><Detail label={t('QID No.')} value={employee.qid_number} />{(employee.zone_number || employee.street_number || employee.building_number || !legacyFields.length) && <><Detail label={t('Zone Number')} value={employee.zone_number} /><Detail label={t('Street Number')} value={employee.street_number} /><Detail label={t('Building Number')} value={employee.building_number} /></>}</> : countryCode === 'SA' ? <><Detail label={t('National ID / Iqama No.')} value={employee.saudi_identity_number} /><Detail label={t('Building Number')} value={employee.building_number} /><Detail label={t('Street Name')} value={employee.street_name} /><Detail label={t('District')} value={employee.district} /><Detail label={t('City')} value={employee.city} /><Detail label={t('Postal Code')} value={employee.postal_code} /><Detail label={t('Secondary Number')} value={employee.secondary_number} /></> : null}{(countryCode !== 'QA' && countryCode !== 'SA') || legacyFields.length ? <>{(countryCode !== 'SA' || legacyFields.includes('address_line_1')) && <Detail label={t('Address line 1')} value={employee.address_line_1} />}<Detail label={t('Address line 2')} value={employee.address_line_2} />{countryCode !== 'SA' && <Detail label={t('City')} value={employee.city} />}<Detail label={t('State')} value={employee.state} />{countryCode !== 'SA' && <Detail label={t('Postal code')} value={employee.postal_code} />}</> : null}</CardContent></Card>
                    <Card><CardHeader><CardTitle>{t('Emergency contact')}</CardTitle></CardHeader><CardContent className="grid gap-5 sm:grid-cols-2"><Detail label={t('Name')} value={employee.emergency_contact_name} /><Detail label={t('Relationship')} value={employee.emergency_contact_relationship} /><Detail label={t('Phone number')} value={employee.emergency_contact_number} wide /></CardContent></Card>
                </section>}

                {tab === 'banking' && <Card><CardHeader><div className="flex items-center gap-3"><span className="rounded-xl bg-primary/10 p-2.5 text-primary"><Landmark className="h-5 w-5" /></span><div><CardTitle>{t('Bank details')}</CardTitle><p className="text-sm text-muted-foreground">{t('Where salary is paid')}</p></div></div></CardHeader><CardContent className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                    <Detail label={t('Bank name')} value={employee.bank_name} /><Detail label={t('Account holder')} value={employee.account_holder_name} /><Detail label={t('Account number')} value={employee.account_number} />
                    <Detail label={t('Bank identifier code')} value={employee.bank_identifier_code} /><Detail label={t('Bank branch')} value={employee.bank_branch} /><Detail label={t('Tax payer ID')} value={employee.tax_payer_id} />
                </CardContent></Card>}

                {tab === 'hours' && <section className="grid gap-4 sm:grid-cols-3">
                    <Metric label={t('Hours per day')} value={employee.hours_per_day ? `${employee.hours_per_day}` : '—'} icon={Clock3} />
                    <Metric label={t('Days per week')} value={employee.days_per_week ? `${employee.days_per_week}` : '—'} icon={CalendarDays} />
                    <Metric label={t('Rate per hour')} value={employee.rate_per_hour ? formatCurrency(employee.rate_per_hour) : '—'} icon={Timer} />
                </section>}

                {tab === 'documents' && <Card><CardHeader><CardTitle>{t('Documents')}</CardTitle><p className="text-sm text-muted-foreground">{t('Files uploaded for this employee')}</p></CardHeader><CardContent>{documentList}</CardContent></Card>}

                {tab === 'attendance' && <Card><CardHeader><CardTitle>{t('Attendance history')}</CardTitle><p className="text-sm text-muted-foreground">{t('Daily records, hours and corrections')}</p></CardHeader><CardContent><AttendanceHistoryPanel history={attendanceHistory} filters={attendanceFilters} summary={attendanceSummary} canReview={can('review-attendance-corrections')} /></CardContent></Card>}
            </div>
        </AuthenticatedLayout>
    );
}
