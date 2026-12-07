import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Textarea } from "@/components/ui/textarea";
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar";
import { StickyNote, Edit, Trash2 } from 'lucide-react';
import { SearchInput } from '@/components/ui/search-input';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { formatDateTime, getImagePath } from '@/utils/helpers';

interface NotesTabProps {
    template: any;
    setDeleteConfig?: (config: any) => void;
}

export default function NotesTab({ template, setDeleteConfig }: NotesTabProps) {
    const { t } = useTranslation();
    const pageProps = usePage<any>().props;
    const { auth } = pageProps;
    const [sending, setSending] = useState(false);
    const [noteDialogOpen, setNoteDialogOpen] = useState(false);
    const [editNoteId, setEditNoteId] = useState<number | null>(null);
    const [noteText, setNoteText] = useState('');
    const [createNoteText, setCreateNoteText] = useState('');
    const [noteSearch, setNoteSearch] = useState('');
    const [noteSearchInput, setNoteSearchInput] = useState('');

    const handleNoteSubmit = () => {
        if (editNoteId) {
            router.put(route('contract-template-notes.update', editNoteId), { note: noteText }, {
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onSuccess: () => {
                    setNoteDialogOpen(false);
                    setNoteText('');
                    setEditNoteId(null);
                    router.reload();
                }
            });
        } else {
            router.post(route('contract-template-notes.store', template.id), { note: noteText }, {
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
                onSuccess: () => {
                    setNoteDialogOpen(false);
                    setNoteText('');
                    router.reload();
                }
            });
        }
    };

    const handleCreateNoteSubmit = () => {
        router.post(route('contract-template-notes.store', template.id), { note: createNoteText }, {
            onStart: () => setSending(true),
            onFinish: () => setSending(false),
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
                <CardHeader className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 sm:gap-3">
                    <CardTitle>{t('Notes')}</CardTitle>
                    <SearchInput
                        value={noteSearchInput}
                        onChange={(value) => setNoteSearchInput(value)}
                        onSearch={() => setNoteSearch(noteSearchInput)}
                        onClear={() => {
                            setNoteSearch('');
                            setNoteSearchInput('');
                        }}
                        placeholder={t('Search notes...')}
                        className="w-full sm:w-64"
                    />
                </CardHeader>
                <CardContent className="p-3 sm:p-4">
                    {auth.user?.permissions?.includes('create-contract-template-notes') && (
                        <div className="bg-green-50 dark:bg-green-950/30 border border-green-200 dark:border-green-900 rounded-lg p-4 mb-4">
                            <div className="flex items-start gap-3">
                                <Avatar className="h-8 w-8">
                                    <AvatarImage src={auth.user?.avatar ? getImagePath(auth.user.avatar, pageProps) : auth.user?.profile_photo_url} alt={auth.user?.name} />
                                    <AvatarFallback className="text-xs bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300">
                                        {auth.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="flex-1">
                                    <p className="text-sm font-medium mb-2 text-green-900 dark:text-green-100">{auth.user?.name}</p>
                                    <Textarea
                                        value={createNoteText}
                                        onChange={(e) => setCreateNoteText(e.target.value)}
                                        placeholder={t('Write your note...')}
                                        rows={4} maxLength={1000}
                                        className="resize-none mb-3 bg-white dark:bg-gray-800 border-green-200 dark:border-green-700 focus:border-green-300 dark:focus:border-green-500"
                                    />
                                    <div className="flex justify-start sm:justify-end">
                                        <Button onClick={handleCreateNoteSubmit} disabled={sending || !createNoteText.trim()} size="sm">
                                            {t('Send')}
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    )}

                    {(() => {
                        const filteredNotes = template.notes ? template.notes.filter((note: any) =>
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
                                                    <AvatarFallback className="text-xs bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300">
                                                        {note.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                                    </AvatarFallback>
                                                </Avatar>
                                                <div className="flex-1">
                                                    <div className="flex items-center gap-2 mb-1">
                                                        <span className="text-sm font-medium text-gray-900 dark:text-gray-100">{note.user?.name}</span>
                                                        <span className="text-xs text-gray-500 dark:text-gray-400">{formatDateTime(note.created_at)}</span>
                                                        {(note.user_id === auth.user?.id || note.created_by === auth.user?.id) && (
                                                            <TooltipProvider>
                                                                <div className="flex gap-1">
                                                                    {auth.user?.permissions?.includes('edit-contract-template-notes') && (
                                                                        <Tooltip delayDuration={0}>
                                                                            <TooltipTrigger asChild>
                                                                                <Button variant="ghost" size="sm" onClick={() => openEditNote(note)} className="h-6 w-6 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                                    <Edit className="h-3 w-3" />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent>
                                                                                <p>{t('Edit')}</p>
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                    )}
                                                                    {auth.user?.permissions?.includes('delete-contract-template-notes') && setDeleteConfig && (
                                                                        <Tooltip delayDuration={0}>
                                                                            <TooltipTrigger asChild>
                                                                                <Button variant="ghost" size="sm" onClick={() => setDeleteConfig({
                                                                                    type: 'note',
                                                                                    id: note.id,
                                                                                    route: 'contract-template-notes.destroy',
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
                                    <AvatarFallback className="text-xs bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300">
                                        {auth.user?.name?.charAt(0)?.toUpperCase() || 'U'}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="flex-1">
                                    <p className="text-sm font-medium text-gray-900 dark:text-gray-100 mb-2">{auth.user?.name}</p>
                                    <Textarea
                                        value={noteText}
                                        onChange={(e) => setNoteText(e.target.value)}
                                        placeholder={t('Write your note...')}
                                        rows={4} maxLength={1000}
                                        className="resize-none border-gray-200 dark:border-gray-700 focus:border-green-300 dark:focus:border-green-500 focus:ring-green-200"
                                    />
                                </div>
                            </div>
                        </div>
                        <DialogFooter className="mt-6">
                            <Button variant="outline" onClick={() => {
                                setNoteDialogOpen(false);
                                setNoteText('');
                                setEditNoteId(null);
                            }}>
                                {t('Cancel')}
                            </Button>
                            <Button onClick={handleNoteSubmit} disabled={sending || !noteText.trim()}>
                                {t('Update')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}