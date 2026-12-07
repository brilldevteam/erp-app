import { useState } from 'react';
import { Head, usePage, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { FileText, Calendar, Edit, Paperclip, MessageSquare, StickyNote, Save, X, Hash, Copy, ArrowLeft } from "lucide-react";
import { RichTextEditor } from '@/components/ui/rich-text-editor';
import { formatCurrency, formatDate, formatDateTime, getImagePath } from '@/utils/helpers';
import { sanitizeHtml } from '@/utils/sanitize-html';
import InputError from '@/components/ui/input-error';
import { useFormFields } from '@/hooks/useFormFields';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AttachmentsTab from './components/AttachmentsTab';
import CommentsTab from './components/CommentsTab';
import NotesTab from './components/NotesTab';
import DuplicateModal from './components/DuplicateModal';
import ContractTemplatePDFExport from './components/ContractTemplatePDFExport';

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
        case 'archived':
            return 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
        default:
            return 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400';
    }
};

const getContractStatusText = (status: any, t: (key: string) => string) => {
    const statusValue = status?.toString().toLowerCase();
    switch (statusValue) {
        case 'pending':
            return t('Pending');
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
            return t('Draft');
    }
};

interface ContractTemplate {
    id: number;
    subject: string;
    template_number: string;
    contract_type: {
        id: number;
        name: string;
    };
    value: number;
    start_date: string;
    end_date: string;
    description: string;
    status: string;
    created_at: string;
    comments: any[];
    notes: any[];
    attachments: any[];
}

interface Props {
    template: ContractTemplate;
    contractTypes: Record<number, string>;
    auth: any;
}

export default function Show({ template, contractTypes,  auth }: Props) {
    const { t } = useTranslation();

    useFlashMessages();

    const [activeTab, setActiveTab] = useState('details');
    const [deleteConfig, setDeleteConfig] = useState<{ type: string, id: number, route: string, message: string } | null>(null);
    const [showDuplicateModal, setShowDuplicateModal] = useState(false);
    const [isEditingDescription, setIsEditingDescription] = useState(false);

    const { data, setData, patch, processing, errors } = useForm({
        subject: template.subject,
        value: template.value || '',
        type_id: template.contract_type?.id || '',
        start_date: template.start_date || '',
        end_date: template.end_date || '',
        description: template.description || '',
        status: template.status || 'draft'
    });

    const customFields = useFormFields('getCustomFields', { ...template, module: 'ContractTemplate', sub_module: 'Contract Template', id: template.id }, () => { }, {}, 'view', t);

    const handleDeleteConfirm = () => {
        if (deleteConfig) {
            router.delete(route(deleteConfig.route, deleteConfig.id), {
                onSuccess: () => router.reload()
            });
            setDeleteConfig(null);
        }
    };

    const handleSaveDescription = () => {
        patch(route('contract-templates.update', template.id), {
            onSuccess: () => {
                setIsEditingDescription(false);
                router.reload();
            }
        });
    };

    const handleCancelEdit = () => {
        setData({
            subject: template.subject,
            value: template.value || '',
            type_id: template.contract_type?.id || '',
            start_date: template.start_date || '',
            end_date: template.end_date || '',
            description: template.description || '',
            status: template.status || 'draft'
        });
        setIsEditingDescription(false);
    };

    const canViewAttachments = auth.user?.permissions?.includes('manage-any-contract-template-attachments') || auth.user?.permissions?.includes('manage-own-contract-template-attachments');
    const canViewComments = auth.user?.permissions?.includes('manage-any-contract-template-comments') || auth.user?.permissions?.includes('manage-own-contract-template-comments');
    const canViewNotes = auth.user?.permissions?.includes('manage-any-contract-template-notes') || auth.user?.permissions?.includes('manage-own-contract-template-notes');

    const durationDays = template.start_date && template.end_date
        ? Math.ceil((new Date(template.end_date).getTime() - new Date(template.start_date).getTime()) / (1000 * 60 * 60 * 24))
        : 0;

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Contract'), url: route('contract.index') },
                { label: t('Contract Templates'), url: route('contract-templates.index') },
                { label: template.template_number }
            ]}
            pageTitle={`${t('Template')} #${template.template_number}`}
            pageActions={
                <TooltipProvider>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => router.visit(route('contract-templates.index'))}
                        >
                            <ArrowLeft className="h-4 w-4 mr-2" />
                            {t('Back')}
                        </Button>
                        {auth.user?.permissions?.includes('preview-contract-templates') && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => router.get(route('contract-templates.preview', template.id))}
                                    >
                                        <FileText className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Preview')}</p></TooltipContent>
                            </Tooltip>
                        )}

                        <ContractTemplatePDFExport template={template} />

                        {auth.user?.permissions?.includes('duplicate-contract-templates') && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setShowDuplicateModal(true)}
                                    >
                                        <Copy className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Duplicate')}</p></TooltipContent>
                            </Tooltip>
                        )}
                    </div>
                </TooltipProvider>
            }
        >
            <Head title={`${t('Template')} #${template.template_number}`} />

            <div className="space-y-6">
                {/* Header Card with Key Details */}
                <Card className="shadow-lg border-0 bg-white dark:bg-card">
                    <CardContent className="p-4 md:p-5">
                        <div className="space-y-4">
                            {/* Title and Status */}
                            <div className="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                                <div className="flex-1 min-w-0">
                                    <h1 className="text-lg md:text-xl font-bold text-slate-900 dark:text-slate-100">{template.subject}</h1>
                                </div>
                                {auth.user?.permissions?.includes('change-status-contract-templates') ? (
                                    <Select
                                        value={template.status}
                                        onValueChange={(value) => router.patch(route('contract-templates.update-status', template.id), { status: value })}
                                    >
                                        <SelectTrigger className={`h-8 px-3 rounded-full text-sm font-semibold w-fit flex-shrink-0 border-0 ${getContractStatusColor(template.status)}`}>
                                            <SelectValue>{getContractStatusText(template.status, t)}</SelectValue>
                                        </SelectTrigger>
                                        <SelectContent className="bg-white dark:bg-popover border border-slate-200 dark:border-border shadow-md">
                                            <SelectItem value="draft" className="cursor-pointer">
                                                <div className="flex items-center gap-2">
                                                    <div className="w-2 h-2 rounded-full bg-yellow-600" />
                                                    {t('Draft')}
                                                </div>
                                            </SelectItem>
                                            <SelectItem value="active" className="cursor-pointer">
                                                <div className="flex items-center gap-2">
                                                    <div className="w-2 h-2 rounded-full bg-green-600" />
                                                    {t('Active')}
                                                </div>
                                            </SelectItem>
                                            <SelectItem value="archived" className="cursor-pointer">
                                                <div className="flex items-center gap-2">
                                                    <div className="w-2 h-2 rounded-full bg-gray-600 " />
                                                    {t('Archived')}
                                                </div>
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                ) : (
                                    <span className={`h-8 px-3 text-sm rounded-full font-semibold flex items-center gap-2 w-fit flex-shrink-0 pointer-events-none ${getContractStatusColor(template.status)}`}>
                                        {getContractStatusText(template.status, t)}
                                    </span>
                                )}
                            </div>

                            {/* Stats Grid */}
                            {(template.value || template.start_date || template.end_date || durationDays > 0) && (
                                <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
                                    <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-blue-100 dark:border-blue-900/50 shadow-sm hover:shadow-md transition-shadow">
                                        <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1">{t('Template Value')}</p>
                                        <p className="text-base md:text-lg font-bold text-blue-600 dark:text-blue-400">{template.value ? formatCurrency(template.value) : '-'}</p>
                                    </div>
                                    <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-emerald-100 dark:border-emerald-900/50 shadow-sm hover:shadow-md transition-shadow">
                                        <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1">{t('Start Date')}</p>
                                        <p className="text-base md:text-lg font-bold text-emerald-600 dark:text-emerald-400">{template.start_date ? formatDate(template.start_date) : '-'}</p>
                                    </div>
                                    <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-amber-100 dark:border-amber-900/50 shadow-sm hover:shadow-md transition-shadow">
                                        <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1">{t('End Date')}</p>
                                        <p className="text-base md:text-lg font-bold text-amber-600 dark:text-amber-400">{template.end_date ? formatDate(template.end_date) : '-'}</p>
                                    </div>
                                    <div className="bg-white dark:bg-muted/30 rounded-lg p-3 border border-purple-100 dark:border-purple-900/50 shadow-sm hover:shadow-md transition-shadow">
                                        <p className="text-xs text-slate-600 dark:text-slate-400 font-medium mb-1">{t('Duration')}</p>
                                        <p className="text-base md:text-lg font-bold text-purple-600 dark:text-purple-400">{durationDays > 0 ? `${durationDays} ${t('days')}` : '-'}</p>
                                    </div>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Main Content Grid */}
                <div className="grid grid-cols-1 xl:grid-cols-4 gap-6">
                    {/* Left Sidebar */}
                    <div className="xl:col-span-1 space-y-6">
                        {/* Template Info */}
                        <Card className="shadow-md border-0">
                            <CardHeader className="pb-4 border-b bg-white dark:bg-card">
                                <CardTitle className="text-sm font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                    {t('Template Details')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <div className="divide-y divide-slate-100 dark:divide-white/10">


                                    <div className="flex items-center gap-4 p-4">
                                        <div className="w-10 h-10 rounded-lg bg-purple-100 dark:bg-purple-900/30 flex items-center justify-center flex-shrink-0">
                                            <Hash className="h-5 w-5 text-purple-600 dark:text-purple-400" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-xs text-slate-500 dark:text-slate-400 font-semibold uppercase">{t('Template Number')}</p>
                                            <p className="text-sm font-semibold text-slate-900 dark:text-white truncate mt-1">{template.template_number || t('Not Generated')}</p>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-4 p-4">
                                        <div className="w-10 h-10 rounded-lg bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center flex-shrink-0">
                                            <FileText className="h-5 w-5 text-amber-600 dark:text-amber-400" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-xs text-slate-500 dark:text-slate-400 font-semibold uppercase">{t('Template Type')}</p>
                                            <p className="text-sm font-semibold text-slate-900 dark:text-white mt-1">{template.contract_type?.name || t('Not Set')}</p>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-4 p-4">
                                        <div className="w-10 h-10 rounded-lg bg-green-100 dark:bg-green-900/30 flex items-center justify-center flex-shrink-0">
                                            <Calendar className="h-5 w-5 text-green-600 dark:text-green-400" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="text-xs text-slate-500 dark:text-slate-400 font-semibold uppercase">{t('Created')}</p>
                                            <p className="text-sm font-medium text-slate-900 dark:text-white mt-1">{template.created_at ? formatDateTime(template.created_at) : '-'}</p>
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
                    </div>

                    {/* Right Content */}
                    <div className="xl:col-span-3">
                        <Tabs value={activeTab} onValueChange={setActiveTab} className="w-full">
                            <TabsList className="grid w-full grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-2 bg-transparent p-0 h-auto mb-6">
                                <TabsTrigger value="details" className="flex items-center justify-center gap-2 px-4 py-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 data-[state=active]:bg-blue-600 data-[state=active]:text-white data-[state=active]:border-blue-600 transition-all dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700">
                                    <FileText className="h-4 w-4" />
                                    <span className="hidden sm:inline text-xs">{t('Details')}</span>
                                </TabsTrigger>
                                {canViewAttachments && (
                                    <TabsTrigger value="attachments" className="flex items-center justify-center gap-2 px-4 py-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 data-[state=active]:bg-blue-600 data-[state=active]:text-white data-[state=active]:border-blue-600 transition-all dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700">
                                        <Paperclip className="h-4 w-4" />
                                        <span className="hidden sm:inline text-xs">{t('Attachments')} ({template.attachments?.length || 0})</span>
                                    </TabsTrigger>
                                )}
                                {canViewComments && (
                                    <TabsTrigger value="comments" className="flex items-center justify-center gap-2 px-4 py-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 data-[state=active]:bg-blue-600 data-[state=active]:text-white data-[state=active]:border-blue-600 transition-all dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700">
                                        <MessageSquare className="h-4 w-4" />
                                        <span className="hidden sm:inline text-xs">{t('Comments')} ({template.comments?.length || 0})</span>
                                    </TabsTrigger>
                                )}
                                {canViewNotes && (
                                    <TabsTrigger value="notes" className="flex items-center justify-center gap-2 px-4 py-3 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 data-[state=active]:bg-blue-600 data-[state=active]:text-white data-[state=active]:border-blue-600 transition-all dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700">
                                        <StickyNote className="h-4 w-4" />
                                        <span className="hidden sm:inline text-xs">{t('Notes')} ({template.notes?.length || 0})</span>
                                    </TabsTrigger>
                                )}
                            </TabsList>

                            <TabsContent value="details" className="space-y-6">
                                {/* Description */}
                                <Card className="shadow-sm">
                                    <CardHeader className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3">
                                        <CardTitle className="text-base">{t('Description')}</CardTitle>
                                        {auth.user?.permissions?.includes('edit-contract-templates') && (
                                            <div className="flex flex-wrap gap-2">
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
                                                key={`editor-${template.id}-${isEditingDescription}`}
                                                content={data.description}
                                                onChange={(value) => setData('description', value)}
                                                placeholder={t('Enter description...')}
                                            />
                                        ) : (
                                            <div className="bg-gray-50 dark:bg-muted/30 rounded-lg p-4 md:p-5 min-h-[120px] flex items-center justify-center">
                                                {template.description ? (
                                                    <div className="text-sm text-gray-700 dark:text-gray-300 prose prose-sm dark:prose-invert max-w-none w-full" dangerouslySetInnerHTML={{ __html: sanitizeHtml(template.description) }} />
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
                                    <AttachmentsTab template={template} setDeleteConfig={setDeleteConfig} />
                                </TabsContent>
                            )}

                            {canViewComments && (
                                <TabsContent value="comments">
                                    <CommentsTab template={template} setDeleteConfig={setDeleteConfig} />
                                </TabsContent>
                            )}

                            {canViewNotes && (
                                <TabsContent value="notes">
                                    <NotesTab template={template} setDeleteConfig={setDeleteConfig} />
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

            <DuplicateModal
                template={template}
                contractTypes={contractTypes}
                actionType="duplicate"
                open={showDuplicateModal}
                onClose={() => setShowDuplicateModal(false)}
            />
        </AuthenticatedLayout>
    );
}
