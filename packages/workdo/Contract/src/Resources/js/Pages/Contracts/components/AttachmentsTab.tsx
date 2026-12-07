import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar";

import MediaPicker from '@/components/MediaPicker';
import { Upload, Download, Trash2, Eye, Paperclip, File, Image } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { getImagePath, downloadFile, formatDate } from '@/utils/helpers';

interface AttachmentsTabProps {
    contract: any;
    setDeleteConfig: (config: any) => void;
}

export default function AttachmentsTab({ contract, setDeleteConfig }: AttachmentsTabProps) {
    const { t } = useTranslation();
    const pageProps = usePage<any>().props;
    const { auth } = pageProps;
    const [attachmentDialogOpen, setAttachmentDialogOpen] = useState(false);
    const [selectedMedia, setSelectedMedia] = useState<string[]>([]);
    const [isUploading, setIsUploading] = useState(false);

    const getFileIcon = (fileName: string) => {
        const extension = fileName.split('.').pop()?.toLowerCase();
        const imageTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
        const pdfTypes = ['pdf'];

        if (imageTypes.includes(extension || '')) return <Image className="h-4 w-4" />;
        if (pdfTypes.includes(extension || '')) return <File className="h-4 w-4" />;
        return <File className="h-4 w-4" />;
    };

    const isImageFile = (fileName: string) => {
        const extension = fileName.split('.').pop()?.toLowerCase();
        return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'].includes(extension || '');
    };



    const handleAttachmentUpload = () => {
        if (selectedMedia.length > 0) {
            setIsUploading(true);
            router.post(route('contract-attachments.store', contract.id), {
                media_paths: selectedMedia
            }, {
                onSuccess: () => {
                    setIsUploading(false);
                    setAttachmentDialogOpen(false);
                    setSelectedMedia([]);
                    router.reload();
                },
                onError: () => {
                    setIsUploading(false);
                }
            });
        }
    };

    return (
        <>
            <Card>
                <CardHeader className="settings-card-header">
                    <CardTitle className="text-base order-1 rtl:order-2">{t('Attachments')}</CardTitle>
                    <div className="flex items-center gap-2 order-2 rtl:order-1 flex-shrink-0">
                        {auth.user?.permissions?.includes('create-contract-attachments') && (
                            <TooltipProvider>
                                <Tooltip >
                                    <TooltipTrigger asChild>
                                        <Button size="sm" onClick={() => setAttachmentDialogOpen(true)} className="h-9">
                                            <Upload className="h-4 w-4 " />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Upload')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        )}
                    </div>
                </CardHeader>
                <CardContent className="p-0">
                    {contract.attachments && contract.attachments.length > 0 ? (
                        <>
                            <Table>
                                <TableHeader className="bg-gray-100 dark:bg-gray-800">
                                    <TableRow className="hover:bg-gray-100 dark:hover:bg-gray-800">
                                        <TableHead className="w-16">{t('Preview')}</TableHead>
                                        <TableHead>{t('File Name')}</TableHead>
                                        <TableHead>{t('Uploaded By')}</TableHead>
                                        <TableHead>{t('Date')}</TableHead>
                                        <TableHead className="w-20">{t('Actions')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                        {contract.attachments.map((attachment: any) => (
                                            <TableRow key={attachment.id}>
                                                <TableCell>
                                                    {auth.user?.permissions?.includes('view-contracts') ? (
                                                        isImageFile(attachment.file_path) ? (
                                                            <img
                                                                src={getImagePath(attachment.file_path, pageProps)}
                                                                alt={attachment.file_name}
                                                                className="w-10 h-10 object-cover rounded border"
                                                            />
                                                        ) : (
                                                            <div className="w-10 h-10 bg-gray-100 dark:bg-gray-700 rounded border border-gray-200 dark:border-gray-600 flex items-center justify-center">
                                                                {getFileIcon(attachment.file_path)}
                                                            </div>
                                                        )
                                                    ) : (
                                                        <div className="w-10 h-10 bg-gray-100 dark:bg-gray-700 rounded border border-gray-200 dark:border-gray-600 flex items-center justify-center">
                                                            {getFileIcon(attachment.file_path)}
                                                        </div>
                                                    )}
                                                </TableCell>
                                                <TableCell className="font-medium">{attachment.file_name}</TableCell>
                                                <TableCell>{attachment.uploader?.name || '-'}</TableCell>
                                                <TableCell>{formatDate(attachment.created_at)}</TableCell>
                                                <TableCell>
                                                    <TooltipProvider>
                                                        <div className="flex gap-1">
                                                            {auth.user?.permissions?.includes('view-contracts') && (
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button size="sm" variant="ghost" onClick={() => downloadFile(getImagePath(attachment.file_path, pageProps))} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                            <Download className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>
                                                                        <p>{t('Download')}</p>
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                            
                                                            {auth.user?.permissions?.includes('view-contracts') && (
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button size="sm" variant="ghost" onClick={() => window.open(getImagePath(attachment.file_path, pageProps), '_blank')} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                                                            <Eye className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>
                                                                        <p>{t('View')}</p>
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                            
                                                            {auth.user?.permissions?.includes('delete-contract-attachments') && (attachment.uploaded_by === auth.user?.id || attachment.created_by === auth.user?.id) && (
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button size="sm" variant="ghost" onClick={() => setDeleteConfig({
                                                                            type: 'attachment',
                                                                            id: attachment.id,
                                                                            route: 'contract-attachments.destroy',
                                                                            message: t('Are you sure you want to delete this attachment?')
                                                                        })} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                                                            <Trash2 className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>
                                                                        <p>{t('Delete')}</p>
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                        </div>
                                                    </TooltipProvider>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                </TableBody>
                            </Table>
                        </>
                    ) : (
                        <div className="text-center py-12">
                            <Paperclip className="h-12 w-12 text-gray-300 dark:text-gray-600 mx-auto mb-3" />
                            <p className="text-gray-500 dark:text-gray-400 text-sm">{t('No attachments found')}</p>
                        </div>
                    )}
                </CardContent>
            </Card>

            <Dialog open={attachmentDialogOpen} onOpenChange={setAttachmentDialogOpen}>
                <DialogContent>
                    <DialogHeader className="mb-4">
                        <DialogTitle>{t('Add Attachments')}</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4">
                        <MediaPicker
                            multiple
                            value={selectedMedia}
                            onChange={(media) => setSelectedMedia(media as string[])}
                            showPreview={true}
                            placeholder={t('Select files to attach...')}
                        />
                    </div>
                    <DialogFooter className="mt-4">
                        <Button variant="outline" onClick={() => setAttachmentDialogOpen(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button onClick={handleAttachmentUpload} disabled={selectedMedia.length === 0 || isUploading}>
                            {isUploading ? t('Uploading...') : t('Upload')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}