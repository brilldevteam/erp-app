import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, FileText as FileTextIcon, Download, Check, X, ArrowLeft } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import Create from './Create';
import EditDocument from './Edit';
import NoRecordsFound from '@/components/no-records-found';
import { Document, DocumentsIndexProps, DocumentModalState } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';
import { usePageButtons } from '@/hooks/usePageButtons';

export default function Index() {
    const { t } = useTranslation();
    const { documents, auth } = usePage<DocumentsIndexProps>().props;

    const [selectedFolder, setSelectedFolder] = useState<string | null>(null);
    const [modalState, setModalState] = useState<DocumentModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    useFlashMessages();
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Document', settingKey: 'GoogleDrive Document' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Document', settingKey: 'OneDrive Document' });
    const dropboxButtons = usePageButtons('dropboxBtn', { module: 'Document', settingKey: 'Dropbox Document' });
    const boxButtons = usePageButtons('boxBtn', { module: 'Document', settingKey: 'Box Document' });

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'hrm.documents.destroy',
        defaultMessage: t('Are you sure you want to delete this document?')
    });

    const updateStatus = (documentId: number, newStatus: string) => {
        router.put(route('hrm.documents.update-status', documentId), { status: newStatus }, {
            preserveScroll: true,
            onSuccess: () => {
                // Status updated successfully
            }
        });
    };

    const openModal = (mode: 'add' | 'edit', data: Document | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const groupedDocuments = documents?.data?.reduce((acc: any, doc: Document) => {
        const categoryType = doc.document_category?.document_type || 'Uncategorized';
        if (!acc[categoryType]) {
            acc[categoryType] = [];
        }
        acc[categoryType].push(doc);
        return acc;
    }, {}) || {};

    const displayDocuments = selectedFolder
        ? (groupedDocuments[selectedFolder] || [])
        : (documents?.data || []);

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('HRM'), url: route('hrm.index') },
                { label: t('Documents') }
            ]}
            pageTitle={t('Manage Documents')}
            pageActions={
                <TooltipProvider>
                    <div className="flex items-center gap-2">
                        {googleDriveButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {oneDriveButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {dropboxButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {boxButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {selectedFolder && (
                            <Button
                                variant="outline"
                                onClick={() => setSelectedFolder(null)}
                            >
                                <ArrowLeft className="h-4 w-4" />
                                {t('Back')}
                            </Button>
                        )}
                        {auth.user?.permissions?.includes('create-hrm-documents') && (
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
                        )}
                    </div>
                </TooltipProvider>
            }
        >
            <Head title={t('Documents')} />

            <Card className="shadow-sm">
                <CardContent className="p-8">
                    {!selectedFolder ? (
                        Object.keys(groupedDocuments).length > 0 ? (
                            <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4">
                                {Object.entries(groupedDocuments).map(([folderName, folderDocs]: [string, any]) => {
                                    const firstDocInFolder = folderDocs[0];
                                    const categoryId = firstDocInFolder?.document_category?.id;
                                    const docsCount = folderDocs.length;

                                    return (
                                        <button
                                            key={folderName}
                                            onClick={() => categoryId && router.get(route('hrm.documents.folder-browser', categoryId))}
                                            className="flex flex-col items-center justify-center gap-3 text-center p-4 rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 hover:shadow-lg hover:border-emerald-300 dark:hover:border-emerald-500 transition-all group cursor-pointer h-40"
                                        >
                                            <div className="flex items-center justify-center text-emerald-500 group-hover:scale-110 transition-transform">
                                                <svg className="w-16 h-16 stroke-current" fill="none" viewBox="0 0 24 24" strokeWidth="1.2">
                                                    <path strokeLinecap="round" strokeLinejoin="round" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" />
                                                </svg>
                                            </div>
                                            <div className="flex flex-col items-center gap-0.5">
                                                <h3 className="font-medium text-gray-800 dark:text-white text-xs leading-tight line-clamp-2">{folderName}</h3>
                                                <p className="text-xs text-gray-500 dark:text-gray-400">{docsCount} {docsCount === 1 ? 'document' : 'documents'}</p>
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                        ) : (
                            <NoRecordsFound
                                icon={FileTextIcon}
                                title={t('No Documents found')}
                                description={t('Get started by creating your first Document.')}
                                createPermission="create-hrm-documents"
                                onCreateClick={() => openModal('add')}
                                createButtonText={t('Create Document')}
                                className="h-auto"
                            />
                        )
                    ) : (
                        <div>
                            <div className="mb-8 flex items-center gap-3">
                                <h2 className="text-xl font-semibold text-gray-900 dark:text-white">{selectedFolder}</h2>
                            </div>

                            {displayDocuments.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-6">
                                    {displayDocuments.map((doc: Document) => (
                                        <div key={doc.id} className="bg-white dark:bg-slate-900 border border-gray-200 dark:border-slate-700 rounded-xl overflow-hidden flex flex-col hover:shadow-lg transition-shadow duration-200">
                                            {doc.document && (
                                                <div className="w-full h-48 bg-gradient-to-br from-gray-50 to-gray-100 dark:from-slate-800 dark:to-slate-700 overflow-hidden flex items-center justify-center border-b border-gray-200 dark:border-slate-700">
                                                </div>
                                            )}

                                            <div className="p-5 flex flex-col gap-4 flex-1">
                                                <div>
                                                    <h3 className="font-semibold text-gray-900 dark:text-white text-base line-clamp-2 mb-1">{doc.title}</h3>
                                                    <p className="text-sm text-gray-500 dark:text-gray-400">{doc.effective_date ? formatDate(doc.effective_date) : '-'}</p>
                                                </div>

                                                <div className="space-y-2.5 text-sm">
                                                    {doc.document_category?.document_type && (
                                                        <div><span className="text-gray-600 dark:text-gray-300 font-medium">{t('Category')}:</span> <span className="text-gray-700 dark:text-gray-200">{doc.document_category.document_type}</span></div>
                                                    )}
                                                    {doc.uploaded_by?.name && (
                                                        <div><span className="text-gray-600 dark:text-gray-300 font-medium">{t('Uploaded By')}:</span> <span className="text-gray-700 dark:text-gray-200">{doc.uploaded_by.name}</span></div>
                                                    )}
                                                    {doc.approved_by?.name && (
                                                        <div><span className="text-gray-600 dark:text-gray-300 font-medium">{t('Reviewed By')}:</span> <span className="text-gray-700 dark:text-gray-200">{doc.approved_by.name}</span></div>
                                                    )}
                                                    {doc.status && (
                                                        <div><span className="text-gray-600 dark:text-gray-300 font-medium">{t('Status')}:</span>
                                                            <span className={`ml-2 px-2.5 py-1 rounded-full text-xs font-semibold inline-block ${doc.status === 'pending' ? 'bg-yellow-100 dark:bg-yellow-900 text-yellow-700 dark:text-yellow-200' :
                                                                    doc.status === 'approve' ? 'bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-200' :
                                                                        doc.status === 'reject' ? 'bg-red-100 dark:bg-red-900 text-red-700 dark:text-red-200' :
                                                                            'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200'
                                                                }`}>
                                                                {doc.status === 'pending' ? 'Pending' : doc.status === 'approve' ? 'Approved' : doc.status === 'reject' ? 'Rejected' : doc.status}
                                                            </span>
                                                        </div>
                                                    )}
                                                </div>

                                                {doc.description && (
                                                    <p className="text-sm text-gray-600 dark:text-gray-300 italic line-clamp-2 pt-2 border-t border-gray-200 dark:border-slate-700">"{doc.description}"</p>
                                                )}

                                                <div className="flex gap-3 pt-2 mt-auto border-t border-gray-200 dark:border-slate-700">
                                                    {doc.document && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" asChild className="h-9 w-9 p-0 text-purple-600 hover:text-purple-700 hover:bg-purple-50 rounded">
                                                                    <a href={getImagePath(doc.document)} target="_blank" rel="noopener noreferrer">
                                                                        <FileTextIcon className="h-5 w-5" />
                                                                    </a>
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Document')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('manage-hrm-documents-status') && doc.status === 'pending' && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => updateStatus(doc.id, 'approve')} className="h-9 w-9 p-0 text-green-600 hover:text-green-700 hover:bg-green-50 rounded">
                                                                    <Check className="h-5 w-5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Approve')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('manage-hrm-documents-status') && doc.status === 'pending' && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => updateStatus(doc.id, 'reject')} className="h-9 w-9 p-0 text-red-600 hover:text-red-700 hover:bg-red-50 rounded">
                                                                    <X className="h-5 w-5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Reject')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('edit-hrm-documents') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openModal('edit', doc)} className="h-9 w-9 p-0 text-blue-600 hover:text-blue-700 hover:bg-blue-50 rounded">
                                                                    <EditIcon className="h-5 w-5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('delete-hrm-documents') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(doc.id)} className="h-9 w-9 p-0 text-red-600 hover:text-red-700 hover:bg-red-50 rounded">
                                                                    <Trash2 className="h-5 w-5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {doc.document && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" asChild className="h-9 w-9 p-0 text-green-600 hover:text-green-700 hover:bg-green-50 rounded">
                                                                    <a href={getImagePath(doc.document)} download>
                                                                        <Download className="h-5 w-5" />
                                                                    </a>
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Download')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={FileTextIcon}
                                    title={t('No Documents found in this category')}
                                    description={t('Get started by creating your first Document.')}
                                    createPermission="create-hrm-documents"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create Document')}
                                />
                            )}
                        </div>
                    )}
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditDocument
                        document={modalState.data}
                        onSuccess={closeModal}
                    />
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
