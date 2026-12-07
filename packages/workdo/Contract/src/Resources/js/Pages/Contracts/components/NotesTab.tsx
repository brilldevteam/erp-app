import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Textarea } from "@/components/ui/textarea";
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar";
import { StickyNote, Edit, Trash2, Send } from 'lucide-react';

import { SearchInput } from '@/components/ui/search-input';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { formatDateTime, getImagePath } from '@/utils/helpers';

interface NotesTabProps {
    contract: any;
    setDeleteConfig: (config: any) => void;
}

export default function NotesTab({ contract, setDeleteConfig }: NotesTabProps) {
    const { t } = useTranslation();
    const pageProps = usePage<any>().props;
    const { auth } = pageProps;
    const [noteDialogOpen, setNoteDialogOpen] = useState(false);
    const [editNoteId, setEditNoteId] = useState<number | null>(null);
    const [noteText, setNoteText] = useState('');
    const [createNoteText, setCreateNoteText] = useState('');
    const [noteSearch, setNoteSearch] = useState('');
    const [noteSearchInput, setNoteSearchInput] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);

    const handleNoteSubmit = () => {
        if (!noteText.trim() || isSubmitting) return;
        setIsSubmitting(true);
        if (editNoteId) {
            router.put(route('contract-notes.update', editNoteId), { note: noteText }, {
                onFinish: () => setIsSubmitting(false),
                onSuccess: () => {
                    setNoteDialogOpen(false);
                    setNoteText('');
                    setEditNoteId(null);
                    router.reload();
                }
            });
        } else {
            router.post(route('contract-notes.store', contract.id), { note: noteText }, {
                onFinish: () => setIsSubmitting(false),
                onSuccess: () => {
                    setNoteDialogOpen(false);
                    setNoteText('');
                    router.reload();
                }
            });
        }
    };

    const handleCreateNoteSubmit = () => {
        if (!createNoteText.trim() || isSubmitting) return;
        setIsSubmitting(true);
        router.post(route('contract-notes.store', contract.id), { note: createNoteText }, {
            onFinish: () => setIsSubmitting(false),
            onSuccess: () => {
                setCreateNoteText('');
                router.reload();
            }
        });
    };

    const openEditNote = (note: any) => {
        setEditNoteId(note.id);
        setNoteText(note.note);
        setNoteDialogOpen(true);
    };

    return (
        <>
            <Card>
                <CardHeader className="settings-card-header">
                    <CardTitle className="text-base order-1 rtl:order-2">{t('Notes')}</CardTitle>
                    <div className="order-2 rtl:order-1 flex-shrink-0">
                        <SearchInput
                            value={noteSearchInput}
                            onChange={(value) => setNoteSearchInput(value)}
                            onSearch={() => setNoteSearch(noteSearchInput)}
                            onClear={() => {
                                setNoteSearch('');
                                setNoteSearchInput('');
                            }}
                            placeholder={t('Search notes...')}
                            className="w-48 sm:w-64"
                        />
                    </div>
                </CardHeader>
                <CardContent className="p-4">
                    {auth.user?.permissions?.includes('create-contract-notes') && (
                        <div className="bg-green-50 dark:bg-green-950/30 border border-green-200 dark:border-green-800 rounded-lg p-4 mb-4">
                            <div className="flex items-start gap-3">
                                <Avatar className="h-8 w-8">
                                    <AvatarImage src={auth.user?.avatar ? getImagePath(auth.user.avatar, pageProps) : auth.user?.profile_photo_url} alt={auth.user?.name} />
                                    <AvatarFallback className="text-xs bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-300">
                                        {auth.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="flex-1">
                                    <p className="text-sm font-medium mb-2 text-green-900 dark:text-green-300">{auth.user?.name}</p>
                                    <div className="relative">
                                        <Textarea
                                            value={createNoteText}
                                            onChange={(e) => setCreateNoteText(e.target.value)}
                                            placeholder={t('Write your note...')}
                                            rows={4}
                                            className="resize-none bg-white dark:bg-gray-900 border-green-200 dark:border-green-800 focus:border-green-300 dark:focus:border-green-600 pr-12"
                                        />
                                        <button
                                            type="button"
                                            onClick={handleCreateNoteSubmit}
                                            disabled={!createNoteText.trim() || isSubmitting}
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
                        const filteredNotes = contract.notes ? contract.notes.filter((note: any) =>
                            note.note.toLowerCase().includes(noteSearch.toLowerCase()) ||
                            note.user?.name.toLowerCase().includes(noteSearch.toLowerCase())
                        ) : [];

                        return filteredNotes.length > 0 ? (
                            <div className="space-y-4">
                                {filteredNotes.map((note: any) => (
                                        <div key={note.id} className="border border-gray-200 dark:border-gray-700 rounded-lg p-4 hover:shadow-md transition-shadow group">
                                            <div className="flex items-start gap-3">
                                                <Avatar className="h-8 w-8">
                                                    <AvatarImage src={note.user?.avatar ? getImagePath(note.user.avatar, pageProps) : note.user?.profile_photo_url} alt={note.user?.name} />
                                                    <AvatarFallback className="text-xs bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-300">
                                                        {note.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                                    </AvatarFallback>
                                                </Avatar>
                                                <div className="flex-1">
                                                    <div className="flex items-center gap-2 mb-1">
                                                        <span className="text-sm font-medium">{note.user?.name}</span>
                                                        <span className="text-xs text-gray-500 dark:text-gray-400">{formatDateTime(note.created_at)}</span>
                                                        {(note.user_id === auth.user?.id || note.created_by === auth.user?.id) && (
                                                            <TooltipProvider>
                                                                <div className="flex gap-1">
                                                                    {auth.user?.permissions?.includes('edit-contract-notes') && (
                                                                        <Tooltip >
                                                                            <TooltipTrigger asChild>
                                                                                <Button variant="ghost" size="sm" onClick={() => openEditNote(note)} className="h-6 w-6 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300">
                                                                                    <Edit className="h-3 w-3" />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent>
                                                                                <p>{t('Edit')}</p>
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                    )}
                                                                    {auth.user?.permissions?.includes('delete-contract-notes') && (
                                                                        <Tooltip >
                                                                            <TooltipTrigger asChild>
                                                                                <Button variant="ghost" size="sm" onClick={() => setDeleteConfig({
                                                                                    type: 'note',
                                                                                    id: note.id,
                                                                                    route: 'contract-notes.destroy',
                                                                                    message: t('Are you sure you want to delete this note?')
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
                                                        <p className="text-sm text-gray-700 dark:text-gray-300">{note.note}</p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                ))}
                            </div>
                        ) : (
                            <div className="text-center py-12">
                                <StickyNote className="h-12 w-12 text-gray-300 dark:text-gray-600 mx-auto mb-3" />
                                <p className="text-gray-500 dark:text-gray-400 text-sm">{noteSearch ? t('No notes found') : t('No notes yet')}</p>
                                <p className="text-gray-400 dark:text-gray-500 text-xs mt-1">{noteSearch ? t('Try adjusting your search') : t('Be the first to add a note')}</p>
                            </div>
                        );
                    })()}
                </CardContent>
            </Card>

            {editNoteId && (
                <Dialog open={noteDialogOpen} onOpenChange={setNoteDialogOpen}>
                    <DialogContent className="sm:max-w-lg">
                        <DialogHeader className="pb-4">
                            <DialogTitle className="flex items-center gap-2">
                                <StickyNote className="h-4 w-4" />
                                {t('Edit Note')}
                            </DialogTitle>
                        </DialogHeader>
                        <div className="space-y-4">
                            <div className="flex gap-3">
                                <Avatar className="h-8 w-8 flex-shrink-0">
                                    <AvatarImage src={auth.user?.avatar ? getImagePath(auth.user.avatar, pageProps) : auth.user?.profile_photo_url} alt={auth.user?.name} />
                                    <AvatarFallback className="text-xs bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-300">
                                        {auth.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="flex-1">
                                    <p className="text-sm font-medium text-gray-900 dark:text-gray-100 mb-2">{auth.user?.name}</p>
                                    <div className="relative">
                                        <Textarea
                                            value={noteText}
                                            onChange={(e) => setNoteText(e.target.value)}
                                            placeholder={t('Write your note...')}
                                            rows={4}
                                            className="resize-none border-gray-200 dark:border-gray-700 focus:border-green-300 dark:focus:border-green-600 focus:ring-green-200 dark:focus:ring-green-900 pr-12"
                                        />
                                        <button
                                            type="button"
                                            onClick={handleNoteSubmit}
                                            disabled={!noteText.trim() || isSubmitting}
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
