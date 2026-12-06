import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from "@/components/ui/button";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Dialog } from "@/components/ui/dialog";
import { 
    FileText, 
    Download, 
    Trash2, 
    Edit as EditIcon, 
    Check, 
    X, 
    Calendar,
    User,
    UserCheck,
    Plus,
    ArrowLeft,
    ChevronLeft
} from "lucide-react";
import Create from './Create';
import EditDocument from './Edit';
import { formatDate, getImagePath } from '@/utils/helpers';

export default function FolderBrowser() {
    const { t } = useTranslation();
    const { documents, documentCategory, auth } = usePage<any>().props;

    const [selectedDoc, setSelectedDoc] = useState<any>(null);
    const [detailsDoc, setDetailsDoc] = useState<any>(documents?.data?.[0] || null);
    const [modalState, setModalState] = useState({ isOpen: false, mode: '', data: null as any });
    const [statusFilter, setStatusFilter] = useState('all');

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'hrm.documents.destroy',
        defaultMessage: t('Are you sure you want to delete this document?'),
        onSuccess: () => {
            setSelectedDoc(null);
            setDetailsDoc(null);
        }
    });

    const updateStatus = (documentId: number, newStatus: string) => {
        router.put(route('hrm.documents.update-status', documentId), { status: newStatus }, {
            preserveScroll: true,
            onSuccess: () => {
                setDetailsDoc((prev: any) => ({
                    ...prev,
                    status: newStatus,
                    approved_by: prev.approved_by || { name: auth.user?.name || 'User' },
                    effective_date: new Date().toISOString().split('T')[0]
                }));
                setSelectedDoc(null);
            }
        });
    };

    const openModal = (mode: 'add' | 'edit', data: any = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    // Filter documents
    const docsList = documents?.data || [];
    const filteredDocs = docsList.filter((doc: any) => {
        return statusFilter === 'all' || doc.status === statusFilter;
    });

    const getStatusColor = (status: string) => {
        if (status === 'approve') return { bg: 'bg-green-100 dark:bg-green-900', text: 'text-green-700 dark:text-green-200', dot: 'bg-green-500' };
        if (status === 'reject') return { bg: 'bg-red-100 dark:bg-red-900', text: 'text-red-700 dark:text-red-200', dot: 'bg-red-500' };
        return { bg: 'bg-yellow-100 dark:bg-yellow-900', text: 'text-yellow-700 dark:text-yellow-200', dot: 'bg-yellow-500' };
    };

    const handleFilterChange = (filter: string) => {
        setStatusFilter(filter);
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Hrm'), url: route('hrm.index') },
                { label: t('Documents'), url: route('hrm.documents.index') },
                { label: documentCategory?.document_type }
            ]}
            pageTitle={`${documentCategory?.document_type}`}
            pageActions={
                !selectedDoc && (
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            onClick={() => router.get(route('hrm.documents.index'))}
                        >
                            <ArrowLeft className="h-4 w-4 rtl:rotate-180" />
                            {t('Back')}
                        </Button>
                        {auth.user?.permissions?.includes('create-hrm-documents') && (
                            <TooltipProvider>
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button size="sm" onClick={() => openModal('add')}>
                                            <Plus className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Create')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        )}
                    </div>
                )
            }
        >
            <Head title={t('Documents')} />

            {/* Main Container - Two Panels */}
            <div className="flex flex-col lg:flex-row gap-0 bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 overflow-hidden lg:h-[calc(100vh-200px)]">
                
                {/* LEFT PANEL */}
                <div className="flex-1 min-w-0 flex flex-col border-b lg:border-b-0 lg:border-r rtl:lg:border-r-0 rtl:lg:border-l border-gray-200 dark:border-slate-700 overflow-hidden">
                    
                    {selectedDoc ? (
                        <>
                            {/* Back Button + Title */}
                            <div className="p-4 border-b border-gray-200 dark:border-slate-700 flex items-center justify-between bg-gray-50 dark:bg-slate-800 gap-3">
                                <h3 className="text-sm font-bold text-gray-900 dark:text-white flex-1 min-w-0 truncate">{selectedDoc.title}</h3>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setSelectedDoc(null)}
                                    className="flex items-center gap-2 h-9 px-3 shrink-0"
                                >
                                    <ChevronLeft className="h-4 w-4 rtl:rotate-180" />
                                    {t('Back')}
                                </Button>
                            </div>

                            {/* Document Preview */}
                            {selectedDoc.document && (
                                <div className="flex-1 min-h-[350px] sm:min-h-[450px] lg:min-h-0 bg-gray-100 dark:bg-slate-800 flex items-center justify-center overflow-hidden">
                                    <iframe
                                        src={getImagePath(selectedDoc.document)}
                                        className="w-full h-full min-h-[350px] sm:min-h-[450px] lg:min-h-0"
                                        title="Document Preview"
                                        style={{ border: 'none' }}
                                    />
                                </div>
                            )}
                        </>
                    ) : (
                        <>
                            {/* Toolbar */}
                            <div className="p-4 border-b border-gray-200 dark:border-slate-700 space-y-4 bg-primary-50 dark:bg-slate-800">

                                {/* Filter Chips */}
                                <div className="flex flex-wrap items-center gap-2">
                                    {['all', 'pending', 'approve', 'reject'].map((status) => {
                                        let count = docsList.length;
                                        if (status === 'pending') {
                                            count = docsList.filter((doc: any) => doc.status === 'pending').length;
                                        } else if (status === 'approve') {
                                            count = docsList.filter((doc: any) => doc.status === 'approve').length;
                                        } else if (status === 'reject') {
                                            count = docsList.filter((doc: any) => doc.status === 'reject').length;
                                        }

                                        return (
                                            <button
                                                key={status}
                                                onClick={() => handleFilterChange(status)}
                                                className={`px-3 py-1 rounded-full text-xs font-medium transition-colors flex items-center gap-2 ${
                                                    statusFilter === status
                                                        ? 'bg-primary text-primary-foreground'
                                                        : 'bg-gray-100 dark:bg-slate-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-slate-600'
                                                }`}
                                            >
                                                {status === 'all'
                                                    ? 'All'
                                                    : status === 'pending'
                                                    ? 'Pending'
                                                    : status === 'approve'
                                                    ? 'Approved'
                                                    : 'Rejected'}
                                                <span className={`text-xs font-semibold px-1.5 py-0.5 rounded-full ${
                                                    statusFilter === status
                                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                                        : 'bg-gray-300 dark:bg-slate-600 text-gray-900 dark:text-white'
                                                }`}>
                                                    {count}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {/* Document Cards Grid */}
                            <div className="flex-1 overflow-y-auto p-4 min-h-0">
                                {filteredDocs.length > 0 ? (
                                    <div
                                        className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-4"
                                    >
                                        {filteredDocs.map((doc: any) => {
                                            const statusColor = getStatusColor(doc.status);
                                            const isActive = detailsDoc?.id === doc.id;

                                            return (
                                                <button
                                                    key={doc.id}
                                                    onClick={() => {
                                                        setSelectedDoc(doc);
                                                        setDetailsDoc(doc);
                                                    }}
                                                    className={`relative w-full p-4 rounded-lg border-2 transition-all text-left rtl:text-right group ${
                                                        isActive
                                                            ? 'border-green-400 dark:border-green-500 bg-green-50 dark:bg-green-900/20 hover:border-green-500 hover:shadow-lg'
                                                            : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:border-gray-300 dark:hover:border-slate-600 hover:shadow-lg'
                                                    }`}
                                                >
                                                    {/* Icon + Checkmark */}
                                                    <div className="flex items-start justify-between mb-4">
                                                        <div className={`w-12 h-12 rounded-lg flex items-center justify-center shrink-0 ${
                                                            doc.status === 'approve' ? 'bg-blue-100 text-blue-600' :
                                                            doc.status === 'reject' ? 'bg-amber-100 text-amber-600' :
                                                            'bg-gray-100 text-gray-600'
                                                        }`}>
                                                            <FileText className="h-6 w-6" strokeWidth={1.5} />
                                                        </div>
                                                        {doc.status === 'approve' && (
                                                            <div className="w-4 h-4 bg-green-500 rounded-full flex items-center justify-center shrink-0">
                                                                <Check className="h-2.5 w-2.5 text-white" strokeWidth={3} />
                                                            </div>
                                                        )}
                                                    </div>

                                                    {/* Content */}
                                                    <div>
                                                        <p className="text-gray-900 dark:text-white text-sm font-semibold leading-tight line-clamp-2 mb-1 break-words">
                                                            {doc.title}
                                                        </p>
                                                        <p className="text-gray-500 dark:text-gray-400 text-xs mb-3">
                                                            {formatDate(doc.effective_date || doc.created_at)}
                                                        </p>

                                                        {/* Status Pill */}
                                                        <div className="flex items-center gap-1.5">
                                                            <div className={`w-2.5 h-2.5 rounded-full shrink-0 ${statusColor.dot}`} />
                                                            <span
                                                                className={`text-xs font-medium ${statusColor.text}`}
                                                            >
                                                                {doc.status === 'pending'
                                                                    ? 'Pending'
                                                                    : doc.status === 'approve'
                                                                    ? 'Approved'
                                                                    : 'Rejected'}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </button>
                                            );
                                        })}
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full text-gray-500 dark:text-gray-400">
                                        <div className="text-center">
                                            <FileText className="h-12 w-12 mx-auto mb-2 opacity-30" />
                                            <p className="text-xs dark:text-gray-400">{t('No documents found')}</p>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </>
                    )}
                </div>

                {/* RIGHT PANEL - Document Details */}
                <div className="w-full lg:w-80 xl:w-96 bg-white dark:bg-slate-900 flex flex-col overflow-hidden border-t lg:border-t-0 lg:border-l rtl:lg:border-l-0 rtl:lg:border-r border-gray-200 dark:border-slate-700 shrink-0">
                    {detailsDoc ? (
                        <>
                            {/* Header with Actions */}
                            <div className="bg-gradient-to-r from-gray-50 to-gray-100 dark:from-slate-800 dark:to-slate-700 p-4 border-b border-gray-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-2">
                                <h3 className="text-xs font-medium text-gray-700 dark:text-gray-300 uppercase tracking-wide shrink-0">
                                    {t('Document Details')} 
                                </h3>
                                <div className="flex flex-wrap items-center justify-end gap-1.5">
                                    <TooltipProvider>
                                        {detailsDoc.document && (
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                    className="h-8 w-8 p-0 text-purple-600 hover:text-purple-700"
                                                >
                                                    <a
                                                        href={getImagePath(detailsDoc.document)}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                    >
                                                        <FileText className="h-4 w-4" />
                                                    </a>
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>{t('Open')}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    )} 
                                    {auth.user?.permissions?.includes('manage-hrm-documents-status') && detailsDoc.status === 'pending' && (
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => updateStatus(detailsDoc.id, 'approve')}
                                                    className="h-8 w-8 p-0 text-green-600 hover:text-green-700"
                                                >
                                                    <Check className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>{t('Approve')}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    )}

                                    {auth.user?.permissions?.includes('manage-hrm-documents-status') && detailsDoc.status === 'pending' && (
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => updateStatus(detailsDoc.id, 'reject')}
                                                    className="h-8 w-8 p-0 text-red-600 hover:text-red-700"
                                                >
                                                    <X className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>{t('Reject')}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    )}
                                    {detailsDoc.document && (
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                    className="h-8 w-8 p-0 text-green-600 hover:text-green-700"
                                                >
                                                    <a href={getImagePath(detailsDoc.document)} download>
                                                        <Download className="h-4 w-4" />
                                                    </a>
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>{t('Download')}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    )}

                                    {auth.user?.permissions?.includes('edit-hrm-documents') && (
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => openModal('edit', detailsDoc)}
                                                    className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700"
                                                >
                                                    <EditIcon className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>{t('Edit')}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    )}

                                    {auth.user?.permissions?.includes('delete-hrm-documents') && (
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => openDeleteDialog(detailsDoc.id)}
                                                    className="h-8 w-8 p-0 text-red-600 hover:text-red-700"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>{t('Delete')}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    )}
                                    </TooltipProvider>
                                </div>
                            </div>

                            {/* Content Area - Details */}
                            <div className="flex-1 overflow-y-auto p-4 space-y-4">
                                {/* Status Badge */}
                                {detailsDoc.status && (
                                    <div className="flex items-center gap-2 p-3 bg-gray-50 dark:bg-slate-800 rounded-lg border border-gray-200 dark:border-slate-700">
                                        <div
                                            className={`w-3 h-3 rounded-full ${
                                                getStatusColor(detailsDoc.status).dot
                                            }`}
                                        />
                                        <span
                                            className={`text-xs font-semibold ${
                                                getStatusColor(detailsDoc.status).bg
                                            } ${getStatusColor(detailsDoc.status).text} px-2 py-1 rounded-full`}
                                        >
                                            {detailsDoc.status === 'pending'
                                                ? 'Pending Review'
                                                : detailsDoc.status === 'approve'
                                                ? 'Approved'
                                                : 'Rejected'}
                                        </span>
                                    </div>
                                )}

                                {/* Document Category */}
                                {detailsDoc.document_category?.document_type && (
                                    <div className="p-3 bg-gray-50 dark:bg-slate-800 rounded-lg border border-gray-200 dark:border-slate-700">
                                        <p className="text-xs font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wide mb-2">Category</p>
                                        <span className="inline-block text-xs font-medium px-3 py-1.5 rounded-full bg-amber-100 text-amber-700">
                                            {detailsDoc.document_category.document_type}
                                        </span>
                                    </div>
                                )}

                                {/* Description */}
                                {detailsDoc.description && (
                                    <div className="p-3 bg-blue-50 dark:bg-blue-900/20 rounded-lg border border-blue-100 dark:border-blue-800">
                                        <p className="text-xs font-semibold text-gray-600 dark:text-gray-400 uppercase tracking-wide mb-2">Notes</p>
                                        <p className="text-xs text-gray-700 dark:text-gray-300 leading-relaxed italic break-words">
                                            "{detailsDoc.description}"
                                        </p>
                                    </div>
                                )}

                                {/* Divider */}
                                <div className="border-t border-gray-200 dark:border-slate-700 pt-3"></div>

                                {/* Metadata Grid */}
                                <div className="space-y-3">
                                    {/* Uploaded By */}
                                    {detailsDoc.uploaded_by && (
                                        <div>
                                            <p className="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Uploaded By</p>
                                            <div className="flex items-center gap-2">
                                                <div className="w-8 h-8 rounded-full overflow-hidden bg-blue-100 dark:bg-blue-900 flex items-center justify-center flex-shrink-0">
                                                    {detailsDoc.uploaded_by.avatar ? (
                                                        <img
                                                            src={getImagePath(detailsDoc.uploaded_by.avatar)}
                                                            alt={detailsDoc.uploaded_by.name}
                                                            className="w-full h-full object-cover"
                                                        />
                                                    ) : (
                                                        <User className="h-4 w-4 text-blue-600 dark:text-blue-400" />
                                                    )}
                                                </div>
                                                <div className="flex-1 min-w-0">
                                                    <p className="text-xs text-gray-900 dark:text-white font-medium truncate">{detailsDoc.uploaded_by.name}</p>
                                                    {detailsDoc.uploaded_by.email && (
                                                        <p className="text-xs text-gray-500 dark:text-gray-400 truncate">{detailsDoc.uploaded_by.email}</p>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    )}

                                    {/* Approved By */}
                                    <div>
                                        <p className="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Approved By</p>
                                        {detailsDoc.approved_by ? (
                                            <div className="flex items-center gap-2">
                                                <div className="w-8 h-8 rounded-full overflow-hidden bg-green-100 dark:bg-green-900 flex items-center justify-center flex-shrink-0">
                                                    {detailsDoc.approved_by.avatar ? (
                                                        <img
                                                            src={getImagePath(detailsDoc.approved_by.avatar)}
                                                            alt={detailsDoc.approved_by.name}
                                                            className="w-full h-full object-cover"
                                                        />
                                                    ) : (
                                                        <UserCheck className="h-4 w-4 text-green-600 dark:text-green-400" />
                                                    )}
                                                </div>
                                                <div className="flex-1 min-w-0">
                                                    <p className="text-xs text-gray-900 dark:text-white font-medium truncate">{detailsDoc.approved_by.name}</p>
                                                    {detailsDoc.approved_by.email && (
                                                        <p className="text-xs text-gray-500 dark:text-gray-400 truncate">{detailsDoc.approved_by.email}</p>
                                                    )}
                                                </div>
                                            </div>
                                        ) : (
                                            <p className="text-xs text-gray-500 dark:text-gray-400">Pending</p>
                                        )}
                                    </div>

                                    {/* Effective Date */}
                                    <div>
                                        <p className="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Effective Date</p>
                                        <div className="flex items-center gap-2">
                                            <Calendar className="h-3.5 w-3.5 text-gray-500 dark:text-gray-400" />
                                            <p className="text-xs text-gray-900 dark:text-white font-medium">
                                                {formatDate(detailsDoc.effective_date || detailsDoc.created_at)}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </>
                    ) : (
                        <div className="flex-1 flex flex-col items-center justify-center text-gray-400 dark:text-gray-500">
                            <FileText className="h-16 w-16 mb-3 opacity-20" />
                            <p className="text-sm font-medium dark:text-gray-400">{t('No document selected')}</p>
                            <p className="text-xs text-gray-400 dark:text-gray-500 mt-1">{t('Select a document from the list to view details')}</p>
                        </div>
                    )}
                </div>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditDocument document={modalState.data} onSuccess={closeModal} />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Document')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
