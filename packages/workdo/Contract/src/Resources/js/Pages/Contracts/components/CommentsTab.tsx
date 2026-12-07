import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Textarea } from "@/components/ui/textarea";
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar";
import { MessageSquare, Edit, Trash2, Send } from 'lucide-react';

import { SearchInput } from '@/components/ui/search-input';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { formatDateTime, getImagePath } from '@/utils/helpers';

interface CommentsTabProps {
    contract: any;
    setDeleteConfig: (config: any) => void;
}

export default function CommentsTab({ contract, setDeleteConfig }: CommentsTabProps) {
    const { t } = useTranslation();
    const pageProps = usePage<any>().props;
    const { auth } = pageProps;
    const [commentDialogOpen, setCommentDialogOpen] = useState(false);
    const [editCommentId, setEditCommentId] = useState<number | null>(null);
    const [commentText, setCommentText] = useState('');
    const [createCommentText, setCreateCommentText] = useState('');
    const [commentSearch, setCommentSearch] = useState('');
    const [commentSearchInput, setCommentSearchInput] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);

    const handleCommentSubmit = () => {
        if (!commentText.trim() || isSubmitting) return;
        setIsSubmitting(true);
        if (editCommentId) {
            router.put(route('contract-comments.update', editCommentId), { comment: commentText }, {
                onFinish: () => setIsSubmitting(false),
                onSuccess: () => {
                    setCommentDialogOpen(false);
                    setCommentText('');
                    setEditCommentId(null);
                    router.reload();
                }
            });
        } else {
            router.post(route('contract-comments.store', contract.id), { comment: commentText }, {
                onFinish: () => setIsSubmitting(false),
                onSuccess: () => {
                    setCommentDialogOpen(false);
                    setCommentText('');
                    router.reload();
                }
            });
        }
    };

    const handleCreateCommentSubmit = () => {
        if (!createCommentText.trim() || isSubmitting) return;
        setIsSubmitting(true);
        router.post(route('contract-comments.store', contract.id), { comment: createCommentText }, {
            onFinish: () => setIsSubmitting(false),
            onSuccess: () => {
                setCreateCommentText('');
                router.reload();
            }
        });
    };

    const openEditComment = (comment: any) => {
        setEditCommentId(comment.id);
        setCommentText(comment.comment);
        setCommentDialogOpen(true);
    };

    return (
        <>
            <Card>
                <CardHeader className="settings-card-header">
                    <CardTitle className="text-base order-1 rtl:order-2">{t('Comments')}</CardTitle>
                    <div className="order-2 rtl:order-1 flex-shrink-0">
                        <SearchInput
                            value={commentSearchInput}
                            onChange={(value) => setCommentSearchInput(value)}
                            onSearch={() => setCommentSearch(commentSearchInput)}
                            onClear={() => {
                                setCommentSearch('');
                                setCommentSearchInput('');
                            }}
                            placeholder={t('Search comments...')}
                            className="w-48 sm:w-64"
                        />
                    </div>
                </CardHeader>
                <CardContent className="p-4">
                    {auth.user?.permissions?.includes('create-contract-comments') && (
                        <div className="bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800 rounded-lg p-4 mb-4">
                            <div className="flex items-start gap-3">
                                <Avatar className="h-8 w-8">
                                    <AvatarImage src={auth.user?.avatar ? getImagePath(auth.user.avatar, pageProps) : auth.user?.profile_photo_url} alt={auth.user?.name} />
                                    <AvatarFallback className="text-xs bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-300">
                                        {auth.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="flex-1">
                                    <p className="text-sm font-medium mb-2 text-blue-900 dark:text-blue-300">{auth.user?.name}</p>
                                    <div className="relative">
                                        <Textarea
                                            value={createCommentText}
                                            onChange={(e) => setCreateCommentText(e.target.value)}
                                            placeholder={t('Write your comment...')}
                                            rows={3}
                                            maxLength={1000}
                                            className="resize-none bg-white dark:bg-gray-900 border-blue-200 dark:border-blue-800 focus:border-blue-300 dark:focus:border-blue-600 pr-12"
                                        />
                                        <button
                                            type="button"
                                            onClick={handleCreateCommentSubmit}
                                            disabled={!createCommentText.trim() || isSubmitting}
                                            className="absolute bottom-3 right-3 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 disabled:text-gray-400 dark:disabled:text-gray-600 transition-colors"
                                            title={t('Send')}
                                        >
                                            <Send className="h-5 w-5" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    )}

                    {(() => {
                        const filteredComments = contract.comments ? contract.comments.filter((comment: any) =>
                            comment.comment.toLowerCase().includes(commentSearch.toLowerCase()) ||
                            comment.user?.name.toLowerCase().includes(commentSearch.toLowerCase())
                        ) : [];

                        return filteredComments.length > 0 ? (
                            <div className="space-y-4">
                                {filteredComments.map((comment: any) => (
                                        <div key={comment.id} className="border border-gray-200 dark:border-gray-700 rounded-lg p-4 hover:shadow-md transition-shadow group w-full">
                                            <div className="flex items-start gap-3">
                                                <Avatar className="h-8 w-8">
                                                    <AvatarImage src={comment.user?.avatar ? getImagePath(comment.user.avatar, pageProps) : comment.user?.profile_photo_url} alt={comment.user?.name} />
                                                    <AvatarFallback className="text-xs bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-300">
                                                        {comment.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                                    </AvatarFallback>
                                                </Avatar>
                                                <div>
                                                    <div className="flex items-center gap-2 mb-1">
                                                        <span className="text-sm font-medium">{comment.user?.name}</span>
                                                        <span className="text-xs text-gray-500 dark:text-gray-400">{formatDateTime(comment.created_at)}</span>
                                                        {(comment.user_id === auth.user?.id || comment.created_by === auth.user?.id) && (
                                                            <TooltipProvider>
                                                                <div className="flex gap-1">
                                                                    {auth.user?.permissions?.includes('edit-contract-comments') && (
                                                                        <Tooltip >
                                                                            <TooltipTrigger asChild>
                                                                                <Button variant="ghost" size="sm" onClick={() => openEditComment(comment)} className="h-6 w-6 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300">
                                                                                    <Edit className="h-3 w-3" />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent>
                                                                                <p>{t('Edit')}</p>
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                    )}
                                                                    {auth.user?.permissions?.includes('delete-contract-comments') && (
                                                                        <Tooltip >
                                                                            <TooltipTrigger asChild>
                                                                                <Button variant="ghost" size="sm" onClick={() => setDeleteConfig({
                                                                                    type: 'comment',
                                                                                    id: comment.id,
                                                                                    route: 'contract-comments.destroy',
                                                                                    message: t('Are you sure you want to delete this comment?')
                                                                                })} className="h-6 w-6 p-0 text-destructive hover:text-destructive">
                                                                                    <Trash2 className="h-3 w-3" />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent>
                                                                                <p>{t('Delete')}</p>
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                    )}
                                                                </div>
                                                            </TooltipProvider>
                                                        )}
                                                    </div>
                                                    <div className="mt-2 bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-3">
                                                        <p className="text-sm text-gray-700 dark:text-gray-300">{comment.comment}</p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                ))}
                            </div>
                        ) : (
                            <div className="text-center py-12">
                                <MessageSquare className="h-12 w-12 text-gray-300 dark:text-gray-600 mx-auto mb-3" />
                                <p className="text-gray-500 dark:text-gray-400 text-sm">{commentSearch ? t('No comments found') : t('No comments yet')}</p>
                                <p className="text-gray-400 dark:text-gray-500 text-xs mt-1">{commentSearch ? t('Try adjusting your search') : t('Be the first to add a comment')}</p>
                            </div>
                        );
                    })()}

                </CardContent>
            </Card>

            {editCommentId && (
                <Dialog open={commentDialogOpen} onOpenChange={setCommentDialogOpen}>
                    <DialogContent className="sm:max-w-lg">
                        <DialogHeader className="pb-4">
                            <DialogTitle className="flex items-center gap-2">
                                <MessageSquare className="h-4 w-4" />
                                {t('Edit Comment')}
                            </DialogTitle>
                        </DialogHeader>
                        <div className="space-y-4">
                            <div className="flex gap-3">
                                <Avatar className="h-8 w-8 flex-shrink-0">
                                    <AvatarImage src={auth.user?.avatar ? getImagePath(auth.user.avatar, pageProps) : auth.user?.profile_photo_url} alt={auth.user?.name} />
                                    <AvatarFallback className="text-xs bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-300">
                                        {auth.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="flex-1">
                                    <p className="text-sm font-medium text-gray-900 dark:text-gray-100 mb-2">{auth.user?.name}</p>
                                    <div className="relative">
                                        <Textarea
                                            value={commentText}
                                            onChange={(e) => setCommentText(e.target.value)}
                                            placeholder={t('Write your comment...')}
                                            rows={3}
                                            maxLength={1000}
                                            className="resize-none border-gray-200 dark:border-gray-700 focus:border-blue-300 dark:focus:border-blue-600 focus:ring-blue-200 dark:focus:ring-blue-900 pr-12"
                                        />
                                        <button
                                            type="button"
                                            onClick={handleCommentSubmit}
                                            disabled={!commentText.trim() || isSubmitting}
                                            className="absolute bottom-3 right-3 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 disabled:text-gray-400 dark:disabled:text-gray-600 transition-colors"
                                            title={t('Send')}
                                        >
                                            <Send className="h-5 w-5" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
