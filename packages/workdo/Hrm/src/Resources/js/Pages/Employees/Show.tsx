import { Head, Link, usePage } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import PayslipsTab from "./PayslipsTab";
import AttendanceTab from "./AttendanceTab";
import { Eye, FileText, Briefcase, FolderOpen,File, FileSpreadsheet, ChevronRight, Calendar,Award, ArrowRightLeft, AlertTriangle, Zap, CalendarDays,Image, Download, User, Wallet, ArrowLeft } from 'lucide-react';
import { formatDate, getImagePath, formatCurrency, downloadFile } from '@/utils/helpers';
import { useFormFields } from '@/hooks/useFormFields';
import { usePageButtons } from '@/hooks/usePageButtons';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";

export default function Show() {
    const { employee, documents, attendanceStats, payslips, leaves, attendances } = usePage<any>().props;
    const { t } = useTranslation();
    const [activeTab, setActiveTab] = useState('details');

    const customFields = useFormFields('getCustomFields', { module: 'Hrm', sub_module: 'Employee', id: employee.id }, () => { }, {}, 'view', t);
    const businessProcessMappingButtons = usePageButtons('businessProcessMappingBtn', { module: 'Hrm', submodule: 'Employee', id: employee.id });

    const getGenderText = (gender: string) => {
        const genders: any = { "0": "Male", "1": "Female", "2": "Other" };
        return genders[gender] || gender || "Male";
    };

    const getEmploymentTypeText = (type: string) => {
        const types: any = { "0": "Full Time", "1": "Part Time", "2": "Temporary", "3": "Contract" };
        return types[type] || type;
    };

    const getAwardsUrl = () => {
        return route('hrm.awards.index', {
            employee_id: employee.user_id
        });
    };

    const getWarningsUrl = () => {
        return route('hrm.warnings.index', {
            employee_id: employee.user_id
        });
    };

    const getTransfersUrl = () => {
        return route('hrm.employee-transfers.index', {
            employee_id: employee.user_id
        });
    };

    const getPromotionsUrl = () => {
        return route('hrm.promotions.index', {
            employee_id: employee.user_id
        });
    };

    const getComplaintsUrl = () => {
        return route('hrm.complaints.index', {
            employee_id: employee.user_id
        });
    };

    const quickActions = {
        employeeHistory: [
            { label: t('Awards'), icon: Award, href: getAwardsUrl() },
            { label: t('Warnings'), icon: AlertTriangle, href: getWarningsUrl() },
            { label: t('Transfers'), icon: ArrowRightLeft, href: getTransfersUrl() },
            { label: t('Promotions'), icon: Briefcase, href: getPromotionsUrl() },
            { label: t('Complaints'), icon: AlertTriangle, href: getComplaintsUrl() },
        ]
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Hrm'), url: route('hrm.index') },
                { label: t('Employees'), url: route('hrm.employees.index') },
                { label: employee.user?.name }
            ]}
            pageTitle={t('Employee Details')}
            pageActions={
                <TooltipProvider>
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            onClick={() => window.history.back()}
                        >
                            <ArrowLeft className="h-4 w-4" />
                            {t('Back')}
                        </Button>
                        {businessProcessMappingButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                    </div>
                </TooltipProvider>
            }
        >
            <Head title={t('Employee Details')} />

            <div className="grid grid-cols-1 lg:grid-cols-4 gap-6">
                {/* Main Content */}
                <div className="lg:col-span-3 space-y-6">
                    {/* Profile Header Card */}
                    <Card className="shadow-sm dark:bg-zinc-900 dark:border-zinc-700" >
                        <CardContent className="p-6">
                            <div className="flex flex-col sm:flex-row items-center sm:items-start gap-5">
                                <img
                                    src={employee.user?.avatar ? getImagePath(employee.user.avatar) : '/default-avatar.png'}
                                    alt={employee.user?.name || 'Employee'}
                                    className="w-24 h-24 rounded-xl object-cover border border-gray-200 flex-shrink-0"
                                    onError={(e) => { e.currentTarget.src = '/default-avatar.png'; }}
                                />
                                <div className="flex-1 text-center sm:text-left">
                                    <h1 className="text-xl font-bold text-gray-900">{employee.user?.name}</h1>
                                    <p className="text-sm text-gray-500 mt-1">{employee.user?.email}</p>
                                    <div className="flex flex-wrap items-center justify-center sm:justify-start gap-2 mt-3">
                                        <Badge variant="outline">{employee.employee_id || '-'}</Badge>
                                        <Badge variant="outline">{employee.department?.department_name || '-'}</Badge>
                                        <Badge variant="outline">{employee.designation?.designation_name || '-'}</Badge>
                                        <Badge variant="outline">{employee.branch?.branch_name || '-'}</Badge>
                                        <Badge variant="outline">{t(getEmploymentTypeText(employee.employment_type))}</Badge>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Tabs Section */}
                    <Card className="shadow-sm dark:bg-zinc-900 dark:border-zinc-700">
                        <div className="border-b border-gray-200 dark:border-zinc-700 overflow-x-auto">
                            <nav className="flex rtl:flex-row-reverse min-w-max">
                                <button
                                    onClick={() => setActiveTab('details')}
                                    className={`flex items-center gap-2 px-3 sm:px-5 py-2.5 text-xs sm:text-sm font-medium border-b-2 -mb-px transition-all whitespace-nowrap ${
                                        activeTab === 'details'
                                            ? 'border-primary text-primary'
                                            : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-100 hover:border-gray-300 dark:hover:border-zinc-600'
                                    }`}
                                >
                                    <User className="h-4 w-4 flex-shrink-0" />
                                    <span className="hidden sm:inline">{t('Employee Details')}</span>
                                    <span className="sm:hidden">{t('Details')}</span>
                                </button>
                                <button
                                    onClick={() => setActiveTab('banking')}
                                    className={`flex items-center gap-2 px-3 sm:px-5 py-2.5 text-xs sm:text-sm font-medium border-b-2 -mb-px transition-all whitespace-nowrap ${
                                        activeTab === 'banking'
                                            ? 'border-primary text-primary'
                                            : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-100 hover:border-gray-300 dark:hover:border-zinc-600'
                                    }`}
                                >
                                    <Wallet className="h-4 w-4 flex-shrink-0" />
                                    <span className="hidden sm:inline">{t('Banking Information')}</span>
                                    <span className="sm:hidden">{t('Banking')}</span>
                                </button>
                                <button
                                    onClick={() => setActiveTab('payslip')}
                                    className={`flex items-center gap-2 px-3 sm:px-5 py-2.5 text-xs sm:text-sm font-medium border-b-2 -mb-px transition-all whitespace-nowrap ${
                                        activeTab === 'payslip'
                                            ? 'border-primary text-primary'
                                            : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-100 hover:border-gray-300 dark:hover:border-zinc-600'
                                    }`}
                                >
                                    <FileText className="h-4 w-4 flex-shrink-0" />
                                    {t('Payslip')}
                                </button>
                                <button
                                    onClick={() => setActiveTab('attendance')}
                                    className={`flex items-center gap-2 px-3 sm:px-5 py-2.5 text-xs sm:text-sm font-medium border-b-2 -mb-px transition-all whitespace-nowrap ${
                                        activeTab === 'attendance'
                                            ? 'border-primary text-primary'
                                            : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-100 hover:border-gray-300 dark:hover:border-zinc-600'
                                    }`}
                                >
                                    <Calendar className="h-4 w-4 flex-shrink-0" />
                                    {t('Attendance')}
                                </button>
                                <button
                                    onClick={() => setActiveTab('documents')}
                                    className={`flex items-center gap-2 px-3 sm:px-5 py-2.5 text-xs sm:text-sm font-medium border-b-2 -mb-px transition-all whitespace-nowrap ${
                                        activeTab === 'documents'
                                            ? 'border-primary text-primary'
                                            : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-100 hover:border-gray-300 dark:hover:border-zinc-600'
                                    }`}
                                >
                                    <FolderOpen className="h-4 w-4 flex-shrink-0" />
                                    {t('Documents')}
                                </button>
                            </nav>
                        </div>

                        <div className="p-6">
                            {activeTab === 'details' && (
                                <>
                                    <div>
                                        <h3 className="text-sm font-semibold text-gray-800 uppercase tracking-wide mb-4">{t('Employment Details')}</h3>
                                        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Employee ID')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.employee_id || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Employment Type')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{t(getEmploymentTypeText(employee.employment_type))}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Date of Joining')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.date_of_joining ? formatDate(employee.date_of_joining) : '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Date of Birth')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.date_of_birth ? formatDate(employee.date_of_birth) : '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Gender')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{t(getGenderText(employee.gender))}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Shift')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.shift_name || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Hours Per Day')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.hours_per_day || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Days Per Week')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.days_per_week || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Rate Per Hour')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1 mb-3">{employee.rate_per_hour ? formatCurrency(employee.rate_per_hour) : '-'}</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div className="pt-3 border-t border-gray-200 dark:border-zinc-700">
                                        <h3 className="text-sm font-semibold text-gray-800 uppercase tracking-wide mb-4">{t('Contact Information')}</h3>
                                        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Address Line 1')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.address_line_1 || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Address Line 2')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.address_line_2 || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('City')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.city || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('State')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.state || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Country')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.country || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Postal Code')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.postal_code || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Emergency Contact Name')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.emergency_contact_name || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Contact Relationship')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.emergency_contact_relationship || '-'}</p>
                                            </div>
                                            <div>
                                                <p className="text-xs text-gray-500 font-medium">{t('Contact Number')}</p>
                                                <p className="text-sm font-semibold text-gray-900 mt-1">{employee.emergency_contact_number || '-'}</p>
                                            </div>
                                        </div>
                                    </div>
                                </>
                            )}
                            {activeTab === 'banking' && (
                                <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                                    <div>
                                        <p className="text-xs text-gray-500 font-medium">{t('Bank Name')}</p>
                                        <p className="text-sm font-semibold text-gray-900 mt-1">{employee.bank_name || '-'}</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-gray-500 font-medium">{t('Account Holder Name')}</p>
                                        <p className="text-sm font-semibold text-gray-900 mt-1">{employee.account_holder_name || '-'}</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-gray-500 font-medium">{t('Account Number')}</p>
                                        <p className="text-sm font-semibold text-gray-900 mt-1">{employee.account_number || '-'}</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-gray-500 font-medium">{t('Bank Identifier Code')}</p>
                                        <p className="text-sm font-semibold text-gray-900 mt-1">{employee.bank_identifier_code || '-'}</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-gray-500 font-medium">{t('Bank Branch')}</p>
                                        <p className="text-sm font-semibold text-gray-900 mt-1">{employee.bank_branch || '-'}</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-gray-500 font-medium">{t('Tax Payer ID')}</p>
                                        <p className="text-sm font-semibold text-gray-900 mt-1">{employee.tax_payer_id ? employee.tax_payer_id : '-'}</p>
                                    </div>
                                </div>
                            )}
                            {activeTab === 'payslip' && (
                                <PayslipsTab payslips={payslips} />
                            )}
                            {activeTab === 'attendance' && (
                                <AttendanceTab attendances={attendances} leaves={leaves} employee={employee} />
                            )}
                            {activeTab === 'documents' && (
                                <>
                                    {documents && documents.length > 0 ? (
                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            {documents.map((doc: any, index: number) => {
                                                const filePath = doc.file_path || doc.document;
                                                const fileName = doc.document_name || doc.title || 'Document';
                                                const ext = filePath?.split('.').pop()?.toLowerCase() || '';
                                                const isImageFile = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'].includes(ext);
                                                const imageUrl = filePath ? getImagePath(filePath) : '';

                                                const getDocFileIcon = () => {
                                                    if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'].includes(ext)) {
                                                        return <Image className="h-5 w-5 text-blue-500" />;
                                                    } else if (['pdf'].includes(ext)) {
                                                        return <FileText className="h-5 w-5 text-red-500" />;
                                                    } else if (['xls', 'xlsx', 'csv'].includes(ext)) {
                                                        return <FileSpreadsheet className="h-5 w-5 text-emerald-500" />;
                                                    } else if (['doc', 'docx'].includes(ext)) {
                                                        return <FileText className="h-5 w-5 text-blue-500" />;
                                                    } else {
                                                        return <File className="h-5 w-5 text-gray-500" />;
                                                    }
                                                };

                                                return (
                                                    <div key={doc.id || index} className="flex items-center gap-3 p-3 bg-gray-50 dark:bg-zinc-800 rounded-lg border border-gray-200 dark:border-zinc-700 hover:bg-gray-100 dark:hover:bg-zinc-700 transition-colors group">
                                                        <div className="flex-shrink-0">
                                                            {isImageFile && imageUrl ? (
                                                                <img
                                                                    src={imageUrl}
                                                                    alt={fileName}
                                                                    className="w-10 h-10 object-cover rounded border"
                                                                />
                                                            ) : (
                                                                <div className="w-10 h-10 bg-white dark:bg-zinc-700 rounded border border-gray-200 dark:border-zinc-600 flex items-center justify-center">
                                                                    {getDocFileIcon()}
                                                                </div>
                                                            )}
                                                        </div>
                                                        <div className="flex-1 min-w-0">
                                                            <p className="text-sm font-medium text-gray-900 truncate" title={fileName}>
                                                                {fileName}
                                                            </p>
                                                            <p className="text-xs text-gray-500">
                                                                {ext.toUpperCase()} file
                                                            </p>
                                                        </div>
                                                        <div className="flex items-center gap-1">
                                                            {filePath && (
                                                                <>
                                                                    <TooltipProvider>
                                                                        <Tooltip delayDuration={0}>
                                                                            <TooltipTrigger asChild>
                                                                                <Button
                                                                                    size="sm"
                                                                                    variant="ghost"
                                                                                    onClick={() => window.open(imageUrl, '_blank')}
                                                                                    className="h-8 w-8 p-0 text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300"
                                                                                >
                                                                                    <Eye className="h-4 w-4" />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                                        </Tooltip>
                                                                    </TooltipProvider>
                                                                    <TooltipProvider>
                                                                        <Tooltip delayDuration={0}>
                                                                            <TooltipTrigger asChild>
                                                                                <Button
                                                                                    size="sm"
                                                                                    variant="ghost"
                                                                                    onClick={() => downloadFile(imageUrl)}
                                                                                    className="h-8 w-8 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300"
                                                                                >
                                                                                    <Download className="h-4 w-4" />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent><p>{t('Download')}</p></TooltipContent>
                                                                        </Tooltip>
                                                                    </TooltipProvider>
                                                                </>
                                                            )}
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    ) : (
                                        <div className="flex flex-col items-center justify-center py-12 text-center">
                                            <FileText className="h-10 w-10 text-gray-300 mb-3" />
                                            <h4 className="font-medium text-gray-700">{t('No Documents Found')}</h4>
                                            <p className="text-sm text-gray-500 mt-1">{t('No documents have been uploaded for this employee yet.')}</p>
                                        </div>
                                    )}
                                </>
                            )}
                        </div>
                    </Card>
                </div>

                {/* Right Sidebar */}
                <div className="lg:col-span-1 space-y-6">
                    <Card className="shadow-sm dark:bg-zinc-900 dark:border-zinc-700">
                        <CardContent className="p-4">
                            <div className="flex items-center gap-2 mb-4">
                                <Zap className="w-5 h-5 text-gray-600 dark:text-gray-400" />
                                <h3 className="text-sm font-bold text-gray-900 dark:text-gray-100">{t('Quick Actions')}</h3>
                            </div>

                            {/* Employee History Section */}
                            <div>
                                <h4 className="text-xs font-semibold text-gray-600 uppercase tracking-wide mb-2">{t('Employee History')}</h4>
                                <div className="space-y-1">
                                    {quickActions.employeeHistory.map((action, index) => (
                                        <Link
                                            key={index}
                                            href={action.href}
                                            className="flex items-center justify-between px-2 py-2 rounded-md hover:bg-indigo-50 dark:hover:bg-indigo-950 transition-colors group"
                                        >
                                            <div className="flex items-center gap-2">
                                                <action.icon className="w-4 h-4 text-gray-500 dark:text-gray-400 group-hover:text-indigo-600 dark:group-hover:text-indigo-400" />
                                                <span className="text-sm text-gray-700 dark:text-gray-300 group-hover:text-gray-900 dark:group-hover:text-gray-100 font-medium">{action.label}</span>
                                            </div>
                                            <ChevronRight className="w-4 h-4 text-gray-300 dark:text-gray-600 group-hover:text-indigo-500 dark:group-hover:text-indigo-400" />
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* This Month Stats */}
                    <Card className="shadow-sm dark:bg-zinc-900 dark:border-zinc-700">
                        <CardContent className="p-0">
                            <div className="px-4 py-3 border-b border-gray-100 dark:border-zinc-700 flex items-center gap-2">
                                <CalendarDays className="w-4 h-4 text-gray-600 dark:text-gray-400" />
                                <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-100 uppercase tracking-wide">{t('This Month')} — {attendanceStats?.month || ''}</h3>
                            </div>
                                    {attendanceStats && attendanceStats.total_records > 0 ? (
                                        <div className="p-4 space-y-3">
                                            <div className="flex items-center justify-between">
                                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Working Days')}</span>
                                                <span className="text-sm font-semibold text-gray-900 dark:text-gray-100">{attendanceStats.working_days ?? 0}</span>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Present')}</span>
                                                    <span className="text-sm font-semibold text-emerald-600 dark:text-emerald-400">{attendanceStats.present ?? 0}</span>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Absent')}</span>
                                                <span className="text-sm font-semibold text-red-600 dark:text-red-400">{attendanceStats.absent ?? 0}</span>
                                            </div>               
                                            <div className="flex items-center justify-between">
                                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Late Arrivals')}</span>
                                                <span className="text-sm font-semibold text-amber-600 dark:text-amber-400">{attendanceStats.late_arrivals ?? 0}</span>
                                            </div>
                                            {attendanceStats.early_exits > 0 && (
                                                <div className="flex items-center justify-between">
                                                    <span className="text-sm text-gray-600 dark:text-gray-400">{t('Early Exits')}</span>
                                                    <span className="text-sm font-semibold text-yellow-600 dark:text-yellow-400">{attendanceStats.early_exits}</span>
                                                </div>
                                            )}
                                            <div className="flex items-center justify-between">
                                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Overtime')}</span>
                                                <span className="text-sm font-semibold text-gray-900 dark:text-gray-100">{attendanceStats.overtime ?? 0} hrs</span>
                                            </div>

                                            {attendanceStats.half_days > 0 && (
                                                <div className="flex items-center justify-between">
                                                    <span className="text-sm text-gray-600 dark:text-gray-400">{t('Half Days')}</span>
                                                    <span className="text-sm font-semibold text-orange-600 dark:text-orange-400">{attendanceStats.half_days} ({(attendanceStats.half_days * 0.5)} {t('Days')})</span>
                                                </div>
                                            )}
                                            {(attendanceStats.paid_leave - (attendanceStats.half_days * 0.5)) > 0 && (
                                                <div className="flex items-center justify-between">
                                                    <span className="text-sm text-gray-600 dark:text-gray-400">{t('On Leave')}</span>
                                                    <span className="text-sm font-semibold text-purple-600 dark:text-purple-400">{attendanceStats.paid_leave - (attendanceStats.half_days * 0.5)} {t('Day(s)')}</span>
                                                </div>
                                            )}
                                            {attendanceStats.paid_leave > 0 && (
                                                <div className="flex items-center justify-between border-t border-gray-100 dark:border-zinc-700 pt-2 mt-2">
                                                    <span className="text-sm text-gray-700 dark:text-gray-300 font-medium">{t('Paid Leave')} {t('Total')}</span>
                                                    <span className="text-sm font-bold text-purple-600 dark:text-purple-400">{attendanceStats.paid_leave} {t('Days')}</span>
                                                </div>
                                            )}
                                            {attendanceStats.unpaid_leave > 0 && (
                                                <div className="flex items-center justify-between">
                                                    <span className="text-sm text-gray-600 dark:text-gray-400">{t('Unpaid Leave')}</span>
                                                    <span className="text-sm font-semibold text-rose-600 dark:text-rose-400">{attendanceStats.unpaid_leave}</span>
                                                </div>
                                            )}

                                        </div>
                                    ) : (
                                        <div className="p-8 text-center">
                                            <p className="text-sm text-gray-500 dark:text-gray-400">{t('No attendance records this month')}</p>
                                        </div>
                                    )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
