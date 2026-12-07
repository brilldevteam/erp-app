import { useState } from 'react';
import { Head, usePage, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { usePageButtons } from '@/hooks/usePageButtons';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

import { FileText, Calendar, User, DollarSign, Edit, Paperclip, MessageSquare, StickyNote, RefreshCw, PenTool, Save, X, Clock, Hash, AlertCircle, User as UserIcon, ArrowLeft } from "lucide-react";
import InputError from '@/components/ui/input-error';
import { RichTextEditor } from '@/components/ui/rich-text-editor';
import { Contract, ContractShowProps } from './types';
import { formatCurrency, formatDate, formatDateTime, getImagePath } from '@/utils/helpers';
import { sanitizeHtml } from '@/utils/sanitize-html';
import { useFormFields } from '@/hooks/useFormFields';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AttachmentsTab from './components/AttachmentsTab';
import CommentsTab from './components/CommentsTab';
import NotesTab from './components/NotesTab';
import RenewalsTab from './components/RenewalsTab';
import SignatureModal from './components/SignatureModal';
import ContractPDFExport from './components/ContractPDFExport';

const getContractStatusColor = (status: any) => {
    const statusValue = status?.toString().toLowerCase();
    switch (statusValue) {
        case 'pending':
        case 'draft':
            return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400';
        case 'accepted':
        case 'active':
            return 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400';
        case 'declined':
            return 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400';
        case 'closed':
            return 'bg-slate-100 text-slate-800 dark:bg-slate-700 dark:text-slate-300';
        case 'archived':
            return 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
        default:
            return 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400';
    }
};

const getContractStatusDot = (status: any) => {
    const statusValue = status?.toString().toLowerCase();
    switch (statusValue) {
        case 'pending':
        case 'draft':
            return 'bg-yellow-500';
        case 'accepted':
        case 'active':
            return 'bg-green-500';
        case 'declined':
            return 'bg-red-500';
        case 'closed':
            return 'bg-gray-500';
        default:
            return 'bg-blue-500';
    }
};

const getContractStatusText = (status: any, t: (key: string) => string) => {
    const statusValue = status?.toString().toLowerCase();
    switch (statusValue) {
        case 'accepted':
            return t('Accepted');
        case 'declined':
            return t('Declined');
        case 'closed':
            return t('Closed');
        case 'draft':
            return t('Draft');
        case 'active':
            return t('Active');
        case 'archived':
            return t('Archived');
        default:
            return t('Pending');
    }
};

const StatCard = ({ icon: Icon, label, value, colorClass }: { icon: any, label: string, value: string | React.ReactNode, colorClass: string }) => (
    <Card className="border shadow-sm hover:shadow-md transition-shadow">
        <CardContent className="p-3 md:p-4 flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
            <div className={`w-10 h-10 sm:w-12 sm:h-12 rounded-xl flex items-center justify-center flex-shrink-0 ${colorClass}`}>
                <Icon className="h-5 w-5 sm:h-6 sm:w-6" />
            </div>
            <div className="min-w-0 flex-1">
                <p className="text-xs text-muted-foreground font-medium">{label}</p>
                <p className="text-sm sm:text-base font-bold truncate">{value}</p>
            </div>
        </CardContent>
    </Card>
);

export default function Show() {
    const { t } = useTranslation();
    const { contract, auth } = usePage<ContractShowProps>().props;

    useFlashMessages();

    const [activeTab, setActiveTab] = useState('details');
    const [deleteConfig, setDeleteConfig] = useState<{ type: string, id: number, route: string, message: string } | null>(null);
    const [showSignatureModal, setShowSignatureModal] = useState(false);
    const [isEditingDescription, setIsEditingDescription] = useState(false);

    const { data, setData, put, processing, errors, transform } = useForm({
        subject: contract.subject,
        scopeOfWork: contract.scope_of_work || '',
        user_id: contract.user?.id || '',
        value: contract.value || '',
        type_id: contract.contract_type?.id || '',
        start_date: contract.start_date || '',
        end_date: contract.end_date || '',
        description: contract.description || '',
        status: contract.status || 'pending'
    });

    const spreadsheetButtons = usePageButtons('spreadsheetBtn', { module: 'Contracts', id: contract?.id });
    const businessProcessMappingButtons = usePageButtons('businessProcessMappingBtn', { module: 'Contract', submodule: 'Contracts', id: contract.id });

    const customFields = useFormFields('getCustomFields', { ...contract, module: 'Contract', sub_module: 'Contract', id: contract.id }, () => { }, {}, 'view', t);

    const handleDeleteConfirm = () => {
        if (deleteConfig) {
            router.delete(route(deleteConfig.route, deleteConfig.id), {
                onSuccess: () => router.reload()
            });
            setDeleteConfig(null);
        }
    };

    const handleSaveDescription = () => {
        transform(({ scopeOfWork, ...rest }) => ({ ...rest, scope_of_work: scopeOfWork }) as any);
        put(route('contract.update', contract.id), {
            onSuccess: () => {
                setIsEditingDescription(false);
                router.reload();
            }
        });
    };

    const handleCancelEdit = () => {
        setData({
            subject: contract.subject,
            scopeOfWork: contract.scope_of_work || '',
            user_id: contract.user?.id || '',
            value: contract.value || '',
            type_id: contract.contract_type?.id || '',
            start_date: contract.start_date || '',
            end_date: contract.end_date || '',
            description: contract.description || '',
            status: contract.status || 'pending'
        });
        setIsEditingDescription(false);
    };

    const canViewAttachments = auth.user?.permissions?.includes('manage-any-contract-attachments') || auth.user?.permissions?.includes('manage-own-contract-attachments');
    const canViewComments = auth.user?.permissions?.includes('manage-any-contract-comments') || auth.user?.permissions?.includes('manage-own-contract-comments');
    const canViewNotes = auth.user?.permissions?.includes('manage-any-contract-notes') || auth.user?.permissions?.includes('manage-own-contract-notes');
    const canViewRenewals = auth.user?.permissions?.includes('manage-any-contract-renewals') || auth.user?.permissions?.includes('manage-own-contract-renewals');

    const tabCount = 1 + (canViewAttachments ? 1 : 0) + (canViewComments ? 1 : 0) + (canViewNotes ? 1 : 0) + (canViewRenewals ? 1 : 0);

    const tabListClass =
        tabCount === 1 ? 'grid w-full grid-cols-1' :
        tabCount === 2 ? 'grid w-full grid-cols-2' :
        tabCount === 3 ? 'grid w-full grid-cols-3' :
        tabCount === 4 ? 'grid w-full grid-cols-4' :
        'grid w-full grid-cols-5';

    const durationDays = contract.start_date && contract.end_date
        ? Math.ceil((new Date(contract.end_date).getTime() - new Date(contract.start_date).getTime()) / (1000 * 60 * 60 * 24))
        : 0;

    const daysRemaining = contract.end_date
        ? Math.ceil((new Date(contract.end_date).getTime() - new Date().getTime()) / (1000 * 60 * 60 * 24))
        : 0;

    const isOverdue = daysRemaining < 0 && contract.status !== 'closed';

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Contract'), url: route('contract.index') },
                { label: contract.contract_number }
            ]}
            pageTitle={`${t('Contract')} #${contract.contract_number}`}
            pageActions={
                <TooltipProvider>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => router.visit(route('contract.index'))}
                        >
                            <ArrowLeft className="h-4 w-4 mr-2" />
                            {t('Back')}
                        </Button>
                        {spreadsheetButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {businessProcessMappingButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}

                        {auth.user?.permissions?.includes('preview-contracts') && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => router.get(route('contract.preview', contract.id))}
                                    >
                                        <FileText className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Preview')}</p></TooltipContent>
                            </Tooltip>
                        )}

                        <ContractPDFExport contract={contract} />

                        {!contract.signatures?.some(sig => sig.user?.id === auth.user?.id) && auth.user?.permissions?.includes('signatures-contracts') && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setShowSignatureModal(true)}
                                    >
                                        <PenTool className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Signature Contract')}</p></TooltipContent>
                            </Tooltip>
                        )}
                    </div>
                </TooltipProvider>
            }
        >
            <Head title={`${t('Contract')} #${contract.contract_number}`} />

            <div className="space-y-6">
                {/* Header Card with Key Details */}
                <Card className="shadow-lg border-0 bg-white dark:bg-card">
                    <CardContent className="p-4 md:p-5">
                        <div className="space-y-4">
                            {/* Title and Status */}
                            <div className="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                                <div className="flex-1 min-w-0">
                                    <h1 className="text-lg md:text-xl font-bold text-slate-900 dark:text-slate-100 truncate">{contract.subject}</h1>
                                </div>
                                <span className={`h-8 px-3 text-xs font-semibold inline-flex items-center gap-2 w-fit flex-shrink-0 rounded-full ${getContractStatusColor(contract.status)}`}>
                                    {getContractStatusText(contract.status, t)}
                                </span>
                            </div>

                            {/* Stats Grid */}
                            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-7 gap-3">
                                <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-blue-100 dark:border-blue-900/50 shadow-sm hover:shadow-md transition-shadow">
                                    <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1 truncate">{t('Contract Value')}</p>
                                    <p className="text-sm md:text-base font-bold text-blue-600 dark:text-blue-400 truncate">{contract.value ? formatCurrency(contract.value) : '-'}</p>
                                </div>
                                <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-green-100 dark:border-green-900/50 shadow-sm hover:shadow-md transition-shadow">
                                    <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1 truncate">{t('Amount Paid')}</p>
                                    <p className="text-sm md:text-base font-bold text-green-600 dark:text-green-400 truncate">{formatCurrency(contract.amount_paid ?? 0)}</p>
                                </div>
                                <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-orange-100 dark:border-orange-900/50 shadow-sm hover:shadow-md transition-shadow">
                                    <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1 truncate">{t('Remaining Balance')}</p>
                                    <p className="text-sm md:text-base font-bold text-orange-600 dark:text-orange-400 truncate">{formatCurrency(contract.remaining_balance ?? ((contract.value ?? 0) - (contract.amount_paid ?? 0)))}</p>
                                </div>
                                <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-emerald-100 dark:border-emerald-900/50 shadow-sm hover:shadow-md transition-shadow">
                                    <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1 truncate">{t('Start Date')}</p>
                                    <p className="text-sm md:text-base font-bold text-emerald-600 dark:text-emerald-400 truncate">{contract.start_date ? formatDate(contract.start_date) : '-'}</p>
                                </div>
                                <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-amber-100 dark:border-amber-900/50 shadow-sm hover:shadow-md transition-shadow">
                                    <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1 truncate">{t('End Date')}</p>
                                    <p className="text-sm md:text-base font-bold text-amber-600 dark:text-amber-400 truncate">{contract.end_date ? formatDate(contract.end_date) : '-'}</p>
                                </div>
                                <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-purple-100 dark:border-purple-900/50 shadow-sm hover:shadow-md transition-shadow">
                                    <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1 truncate">{t('Duration')}</p>
                                    <p className="text-sm md:text-base font-bold text-purple-600 dark:text-purple-400 truncate">{durationDays > 0 ? `${durationDays} ${t('Days')}` : '-'}</p>
                                </div>
                                <div className={`bg-white dark:bg-muted/30 rounded-lg p-3 border shadow-sm hover:shadow-md transition-shadow ${isOverdue ? 'border-red-100 dark:border-red-900/50' : 'border-green-100 dark:border-green-900/50'}`}>
                                    <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1 truncate">{isOverdue ? t('Overdue By') : t('Days Remaining')}</p>
                                    <p className={`text-sm md:text-base font-bold truncate ${isOverdue ? 'text-red-600 dark:text-red-400' : daysRemaining > durationDays ? 'text-yellow-600 dark:text-yellow-400' : 'text-green-600 dark:text-green-400'}`}>
                                        {contract.end_date ? (daysRemaining > durationDays ? t('Not Started Yet') : daysRemaining > 0 ? `${daysRemaining} ${t('Days')}` : `${Math.abs(daysRemaining)} ${t('Days')}`) : '-'}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Main Content Grid */}
                <div className="grid grid-cols-1 xl:grid-cols-4 gap-6">
                    {/* Left Sidebar */}
                    <div className="xl:col-span-1 space-y-6">
                        {/* Contract Info - Reorganized */}
                        <Card className="shadow-md border-0">
                            <CardHeader className="pb-4 border-b bg-white dark:bg-card">
                                <CardTitle className="text-sm font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                    {t('Contract Details')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <div className="divide-y divide-slate-100 dark:divide-white/10">
                                    <div className="flex items-center gap-4 p-4">
                                        <div className="h-10 w-10 rounded-lg overflow-hidden bg-gray-100 dark:bg-muted border flex items-center justify-center flex-shrink-0">
                                            {contract.user?.avatar ? (
                                                <img
                                                    src={getImagePath(contract.user.avatar)}
                                                    alt="Avatar"
                                                    className="w-full h-full object-cover"
                                                />
                                            ) : (
                                                <UserIcon className="w-5 h-5 text-gray-400 dark:text-gray-500" />
                                            )}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-xs text-slate-500 dark:text-slate-400 font-semibold uppercase">{t('Client')}</p>
                                            <p className="text-sm font-semibold capitalize text-slate-900 dark:text-slate-100 truncate mt-1">{contract.user?.name || '-'}</p>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-4 p-4">
                                        <div className="w-10 h-10 rounded-lg bg-purple-100 dark:bg-purple-900/30 flex items-center justify-center flex-shrink-0">
                                            <Hash className="h-5 w-5 text-purple-600 dark:text-purple-400" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-xs text-slate-500 dark:text-slate-400 font-semibold uppercase">{t('Contract Number')}</p>
                                            <p className="text-sm font-semibold text-slate-900 dark:text-slate-100 truncate mt-1">{contract.contract_number || '-'}</p>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-4 p-4">
                                        <div className="w-10 h-10 rounded-lg bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center flex-shrink-0">
                                            <FileText className="h-5 w-5 text-amber-600 dark:text-amber-400" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-xs text-slate-500 dark:text-slate-400 font-semibold uppercase">{t('Contract Type')}</p>
                                            <p className="text-sm font-semibold text-slate-900 capitalize dark:text-slate-100 mt-1">{contract.contract_type?.name || '-'}</p>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-4 p-4">
                                        <div className="w-10 h-10 rounded-lg bg-green-100 dark:bg-green-900/30 flex items-center justify-center flex-shrink-0">
                                            <Calendar className="h-5 w-5 text-green-600 dark:text-green-400" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-xs text-slate-500 dark:text-slate-400 font-semibold uppercase">{t('Created')}</p>
                                            <p className="text-sm font-medium text-slate-900 dark:text-slate-100 mt-1">{contract.created_at ? formatDateTime(contract.created_at) : '-'}</p>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Custom Fields Sidebar */}
                        {customFields && customFields.length > 0 && (
                            <Card className="shadow-sm border">
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-sm font-semibold uppercase tracking-wider text-gray-500">
                                        {t('Custom Fields')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {customFields.map((field, index) => (
                                        <div key={index}>
                                            <p className="text-xs text-muted-foreground mb-1">{field.label}</p>
                                            <div className="text-sm font-medium">{field.component}</div>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        {/* Signatures */}
                        {contract.signatures && contract.signatures.length > 0 && (
                            <Card className="shadow-md border-0">
                                <CardHeader className="pb-4 border-b bg-white dark:bg-card">
                                    <CardTitle className="text-sm font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 flex items-center gap-2">
                                        <PenTool className="h-4 w-4" />
                                        {t('Signatures')}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="p-4 space-y-4">
                                    {contract.signatures.map((signature, index) => (
                                        <div key={signature.id} className="border border-gray-200 dark:border-gray-700 rounded-lg p-4 bg-white dark:bg-gray-800 hover:shadow-md transition-shadow">
                                            <div className="flex items-center gap-3 mb-3">
                                                <div className="h-10 w-10 rounded-lg overflow-hidden bg-gray-100 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 flex items-center justify-center flex-shrink-0">
                                                    {signature.user?.avatar ? (
                                                        <img
                                                            src={getImagePath(signature.user.avatar)}
                                                            alt="Avatar"
                                                            className="w-full h-full object-cover"
                                                        />
                                                    ) : (
                                                        <UserIcon className="w-5 h-5 text-gray-400 dark:text-gray-400" />
                                                    )}
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <p className="font-semibold text-sm truncate">{signature.user?.name}</p>
                                                    <p className="text-xs text-muted-foreground">{formatDateTime(signature.signed_at)}</p>
                                                </div>
                                            </div>
                                            <div className="bg-white rounded-lg border border-dashed border-gray-300 dark:border-gray-600 p-2">
                                                <img
                                                    src={signature.signature_data}
                                                    alt="Signature"
                                                    className="max-h-12 w-full object-contain"
                                                />
                                            </div>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    {/* Right Content */}
                    <div className="xl:col-span-3">
                        <Tabs value={activeTab} onValueChange={setActiveTab} className="w-full">
                            <TabsList className="grid w-full grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-2 bg-transparent p-0 h-auto mb-6">
                                <TabsTrigger value="details" className="flex items-center justify-center gap-2 px-4 py-3 rounded-lg border border-slate-200 dark:border-border bg-white dark:bg-muted/30 hover:bg-slate-50 dark:hover:bg-muted/60 data-[state=active]:bg-blue-600 data-[state=active]:text-white data-[state=active]:border-blue-600 transition-all">
                                    <FileText className="h-4 w-4" />
                                    <span className="hidden sm:inline">{t('Details')}</span>
                                </TabsTrigger>
                                {canViewAttachments && (
                                    <TabsTrigger value="attachments" className="flex items-center justify-center gap-2 px-4 py-3 rounded-lg border border-slate-200 dark:border-border bg-white dark:bg-muted/30 hover:bg-slate-50 dark:hover:bg-muted/60 data-[state=active]:bg-blue-600 data-[state=active]:text-white data-[state=active]:border-blue-600 transition-all">
                                        <Paperclip className="h-4 w-4" />
                                        <span className="hidden sm:inline text-xs">{t('Attachments')} ({contract.attachments?.length || 0})</span>
                                    </TabsTrigger>
                                )}
                                {canViewComments && (
                                    <TabsTrigger value="comments" className="flex items-center justify-center gap-2 px-4 py-3 rounded-lg border border-slate-200 dark:border-border bg-white dark:bg-muted/30 hover:bg-slate-50 dark:hover:bg-muted/60 data-[state=active]:bg-blue-600 data-[state=active]:text-white data-[state=active]:border-blue-600 transition-all">
                                        <MessageSquare className="h-4 w-4" />
                                        <span className="hidden sm:inline text-xs">{t('Comments')} ({contract.comments?.length || 0})</span>
                                    </TabsTrigger>
                                )}
                                {canViewNotes && (
                                    <TabsTrigger value="notes" className="flex items-center justify-center gap-2 px-4 py-3 rounded-lg border border-slate-200 dark:border-border bg-white dark:bg-muted/30 hover:bg-slate-50 dark:hover:bg-muted/60 data-[state=active]:bg-blue-600 data-[state=active]:text-white data-[state=active]:border-blue-600 transition-all">
                                        <StickyNote className="h-4 w-4" />
                                        <span className="hidden sm:inline text-xs">{t('Notes')} ({contract.notes?.length || 0})</span>
                                    </TabsTrigger>
                                )}
                                {canViewRenewals && (
                                    <TabsTrigger value="renewals" className="flex items-center justify-center gap-2 px-4 py-3 rounded-lg border border-slate-200 dark:border-border bg-white dark:bg-muted/30 hover:bg-slate-50 dark:hover:bg-muted/60 data-[state=active]:bg-blue-600 data-[state=active]:text-white data-[state=active]:border-blue-600 transition-all">
                                        <RefreshCw className="h-4 w-4" />
                                        <span className="hidden sm:inline text-xs">{t('Renewals')} ({contract.renewals?.length || 0})</span>
                                    </TabsTrigger>
                                )}
                            </TabsList>

                            <TabsContent value="details" className="space-y-6">
                                {/* Scope of Work */}
                                <Card className="shadow-sm">
                                    <CardHeader className="pb-3">
                                        <CardTitle className="text-base">{t('Scope of Work')}</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <div className="bg-gray-50 dark:bg-muted/30 rounded-lg p-4 md:p-5 text-sm text-gray-700 dark:text-gray-300 whitespace-pre-wrap break-words">
                                            {contract.scope_of_work || t('Not Set')}
                                        </div>
                                    </CardContent>
                                </Card>

                                {/* Description */}
                                <Card className="shadow-sm">
                                    <CardHeader className="flex flex-row items-center justify-between pb-3">
                                        <CardTitle className="text-base">{t('Description')}</CardTitle>
                                        {auth.user?.permissions?.includes('edit-contracts') && (
                                            <div className="flex gap-2">
                                                {isEditingDescription ? (
                                                    <>
                                                        <Button size="sm" onClick={handleSaveDescription} disabled={processing}>
                                                            <Save className="h-4 w-4 mr-1" />{t('Save')}
                                                        </Button>
                                                        <Button size="sm" variant="outline" onClick={handleCancelEdit}>
                                                            <X className="h-4 w-4 mr-1" />{t('Cancel')}
                                                        </Button>
                                                    </>
                                                ) : (
                                                    <Button size="sm" variant="outline" onClick={() => setIsEditingDescription(true)}>
                                                        <Edit className="h-4 w-4 mr-1" />{t('Edit')}
                                                    </Button>
                                                )}
                                            </div>
                                        )}
                                    </CardHeader>
                                    <CardContent>
                                        <InputError message={Object.values(errors)[0] as string} />
                                        {isEditingDescription ? (
                                            <RichTextEditor
                                                key={`editor-${contract.id}-${isEditingDescription}`}
                                                content={data.description}
                                                onChange={(value) => setData('description', value)}
                                                placeholder={t('Enter description...')}
                                            />
                                        ) : (
                                            <div className="bg-gray-50 dark:bg-muted/30 rounded-lg p-4 md:p-5 min-h-[120px] flex items-center justify-center">
                                                {contract.description ? (
                                                    <div className="text-sm text-gray-700 dark:text-gray-300 prose prose-sm dark:prose-invert max-w-none w-full" dangerouslySetInnerHTML={{ __html: sanitizeHtml(contract.description) }} />
                                                ) : (
                                                    <div className="flex flex-col items-center justify-center py-8 text-center">
                                                        <FileText className="h-8 w-8 md:h-10 md:w-10 text-gray-300 dark:text-gray-600 mb-2" />
                                                        <p className="text-sm text-gray-500 dark:text-gray-400">{t('No description provided')}</p>
                                                    </div>
                                                )}
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            </TabsContent>

                            {canViewAttachments && (
                                <TabsContent value="attachments">
                                    <AttachmentsTab contract={contract} setDeleteConfig={setDeleteConfig} />
                                </TabsContent>
                            )}

                            {canViewComments && (
                                <TabsContent value="comments">
                                    <CommentsTab contract={contract} setDeleteConfig={setDeleteConfig} />
                                </TabsContent>
                            )}

                            {canViewNotes && (
                                <TabsContent value="notes">
                                    <NotesTab contract={contract} setDeleteConfig={setDeleteConfig} />
                                </TabsContent>
                            )}

                            {canViewRenewals && (
                                <TabsContent value="renewals">
                                    <RenewalsTab contract={contract} setDeleteConfig={setDeleteConfig} />
                                </TabsContent>
                            )}
                        </Tabs>
                    </div>
                </div>
            </div>

            <ConfirmationDialog
                open={!!deleteConfig}
                onOpenChange={() => setDeleteConfig(null)}
                title={t(`Delete ${deleteConfig?.type || ''}`)}
                message={deleteConfig?.message || ''}
                confirmText={t('Delete')}
                onConfirm={handleDeleteConfirm}
                variant="destructive"
            />

            <SignatureModal
                open={showSignatureModal}
                onOpenChange={setShowSignatureModal}
                contractId={contract.id}
            />
        </AuthenticatedLayout>
    );
}
