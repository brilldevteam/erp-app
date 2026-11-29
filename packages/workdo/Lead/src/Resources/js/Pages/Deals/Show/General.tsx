import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Deal } from '../types';
import { formatDate, formatDateTime, formatCurrency, getImagePath } from '@/utils/helpers';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { RichTextEditor } from '@/components/ui/rich-text-editor';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { InputError } from '@/components/ui/input-error';
import { Textarea } from '@/components/ui/textarea';
import { useForm, usePage } from '@inertiajs/react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Loader2, Plus, Mail, Phone, GitBranch, Layers, CheckSquare, Globe, Package, DollarSign, User } from 'lucide-react';
import { useFormFields } from '@/hooks/useFormFields';

interface GeneralProps {
    deal: Deal;
    onStatusChange: (status: string) => void;
}

export default function General({ deal, onStatusChange }: GeneralProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    const [isChangingStatus, setIsChangingStatus] = useState(false);
    const [emailModalOpen, setEmailModalOpen] = useState(false);
    const [discussionModalOpen, setDiscussionModalOpen] = useState(false);
    const [emailEditorKey, setEmailEditorKey] = useState(0);

    const { data: emailForm, setData: setEmailData, post: postEmail, processing: emailProcessing, errors: emailErrors, reset: resetEmail } = useForm({
        to: '',
        subject: '',
        description: '',
    });

    const { data: notesForm, setData: setNotesData, put: putNotes, processing: notesProcessing } = useForm({
        notes: deal.notes || '',
    });

    const { data: discussionForm, setData: setDiscussionData, post: postDiscussion, processing: discussionProcessing, errors: discussionErrors, reset: resetDiscussion } = useForm({
        message: '',
    });

    const customFields = useFormFields('getCustomFields', { ...deal, module: 'Lead', sub_module: 'Deal', id: deal.id }, () => {}, {}, 'view', t);

    const emailSubjectAI = useFormFields('aiField', emailForm, (field, value) => {
        setEmailData(field as any, value);
    }, {}, 'create', 'subject', 'Subject', 'lead', 'deal_email');

    const emailDescriptionAI = useFormFields('aiField', emailForm, (field, value) => {
        setEmailData(field as any, value);
        setEmailEditorKey(prev => prev + 1);
    }, {}, 'create', 'description', 'Description', 'lead', 'deal_email');

    const handleEmailSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        postEmail(route('lead.deals.store-email', deal.id), {
            onSuccess: () => {
                resetEmail();
                setEmailModalOpen(false);
            }
        });
    };

    const handleDiscussionSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        postDiscussion(route('lead.deals.store-discussion', deal.id), {
            onSuccess: () => {
                resetDiscussion();
                setDiscussionModalOpen(false);
            }
        });
    };

    const sourcesCount = Array.isArray(deal.sources) ? deal.sources.length : (deal.sources ? String(deal.sources).split(',').filter(Boolean).length : 0);
    const productsCount = Array.isArray(deal.products) ? deal.products.length : (deal.products ? String(deal.products).split(',').filter(Boolean).length : 0);

    return (
        <div className="space-y-8">
            {/* Stats Cards */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div className="bg-white dark:bg-card rounded-xl border border-gray-200 dark:border-white/10 shadow-sm p-4 flex items-center gap-3">
                    <div className="h-10 w-10 rounded-lg bg-blue-50 dark:bg-blue-950/40 flex items-center justify-center flex-shrink-0">
                        <Mail className="h-5 w-5 text-blue-500" />
                    </div>
                    <div>
                        <p className="text-2xl font-bold text-gray-900 dark:text-slate-100">{deal.emails?.length ?? 0}</p>
                        <p className="text-xs text-gray-500 dark:text-slate-400">{t('Emails')}</p>
                    </div>
                </div>
                <div className="bg-white dark:bg-card rounded-xl border border-gray-200 dark:border-white/10 shadow-sm p-4 flex items-center gap-3">
                    <div className="h-10 w-10 rounded-lg bg-green-50 dark:bg-green-950/40 flex items-center justify-center flex-shrink-0">
                        <Globe className="h-5 w-5 text-green-500" />
                    </div>
                    <div>
                        <p className="text-2xl font-bold text-gray-900 dark:text-slate-100">{sourcesCount}</p>
                        <p className="text-xs text-gray-500 dark:text-slate-400">{t('Sources')}</p>
                    </div>
                </div>
                <div className="bg-white dark:bg-card rounded-xl border border-gray-200 dark:border-white/10 shadow-sm p-4 flex items-center gap-3">
                    <div className="h-10 w-10 rounded-lg bg-orange-50 dark:bg-orange-950/40 flex items-center justify-center flex-shrink-0">
                        <Package className="h-5 w-5 text-orange-500" />
                    </div>
                    <div>
                        <p className="text-2xl font-bold text-gray-900 dark:text-slate-100">{productsCount}</p>
                        <p className="text-xs text-gray-500 dark:text-slate-400">{t('Products')}</p>
                    </div>
                </div>
                <div className="bg-white dark:bg-card rounded-xl border border-gray-200 dark:border-white/10 shadow-sm p-4 flex items-center gap-3">
                    <div className="h-10 w-10 rounded-lg bg-violet-50 dark:bg-violet-950/40 flex items-center justify-center flex-shrink-0">
                        <CheckSquare className="h-5 w-5 text-violet-500" />
                    </div>
                    <div>
                        <p className="text-2xl font-bold text-gray-900 dark:text-slate-100">{deal.tasks?.length ?? 0}</p>
                        <p className="text-xs text-gray-500 dark:text-slate-400">{t('Tasks')}</p>
                    </div>
                </div>
            </div>

            {/* Header + Details — Combined Card */}
            <div className="bg-white dark:bg-card rounded-xl border border-gray-200 dark:border-white/10 shadow-sm overflow-hidden">

                {/* Header */}
                <div className="bg-gradient-to-r from-blue-50 to-indigo-50 px-6 py-5 border-b border-blue-100 dark:border-blue-800/60">
                    <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <div className="flex items-center gap-3">
                                <h1 className="text-lg font-bold text-gray-900 dark:text-slate-100">{deal.name}</h1>
                                <span className={`px-3 py-1 rounded-full text-xs font-medium ${
                                    deal.status === 'Won' ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' :
                                    deal.status === 'Loss' ? 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300' :
                                    'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300'
                                }`}>
                                    {deal.status}
                                </span>
                            </div>
                        </div>
                        {auth?.user?.permissions?.includes('edit-deals') && (
                        <Select
                            value={deal.status}
                            onValueChange={(value) => {
                                setIsChangingStatus(true);
                                onStatusChange(value);
                                setTimeout(() => setIsChangingStatus(false), 1000);
                            }}
                            disabled={isChangingStatus}
                        >
                            <SelectTrigger className="w-36 bg-white dark:bg-card shadow-sm">
                                {isChangingStatus ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    <SelectValue />
                                )}
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="Won">{t('Won')}</SelectItem>
                                <SelectItem value="Loss">{t('Loss')}</SelectItem>
                                <SelectItem value="Active">{t('Active')}</SelectItem>
                            </SelectContent>
                        </Select>
                        )}
                    </div>
                </div>

                {/* Details Grid */}
                <div className="px-6 py-5">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-5">
                        <div className="flex items-start gap-3">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-green-50 dark:bg-green-950/40 flex items-center justify-center flex-shrink-0">
                                <DollarSign className="h-4 w-4 text-green-500" />
                            </div>
                            <div>
                                <p className="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{t('Price')}</p>
                                <p className="text-sm font-medium text-gray-800 dark:text-slate-100">{deal.price ? formatCurrency(deal.price) : '-'}</p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-blue-50 dark:bg-blue-950/40 flex items-center justify-center flex-shrink-0">
                                <Phone className="h-4 w-4 text-blue-500" />
                            </div>
                            <div>
                                <p className="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{t('Phone')}</p>
                                <p className="text-sm font-medium text-gray-800 dark:text-slate-100">{deal.phone || '-'}</p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-violet-50 dark:bg-violet-950/40 flex items-center justify-center flex-shrink-0">
                                <User className="h-4 w-4 text-violet-500" />
                            </div>
                            <div>
                                <p className="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{t('Creator')}</p>
                                <p className="text-sm font-medium text-gray-800 dark:text-slate-100">{deal.creator?.name || '-'}</p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 flex items-center justify-center flex-shrink-0">
                                <GitBranch className="h-4 w-4 text-indigo-500" />
                            </div>
                            <div>
                                <p className="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{t('Pipeline')}</p>
                                <p className="text-sm font-medium text-gray-800 dark:text-slate-100">{deal.pipeline?.name || '-'}</p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-blue-50 dark:bg-blue-950/40 flex items-center justify-center flex-shrink-0">
                                <Layers className="h-4 w-4 text-blue-500" />
                            </div>
                            <div>
                                <p className="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{t('Stage')}</p>
                                <p className="text-sm font-medium text-gray-800 dark:text-slate-100">{deal.stage?.name || '-'}</p>
                            </div>
                        </div>

                        {customFields.map((field, index) => (
                            <div key={index} className="flex items-start gap-3">
                                <div className="mt-0.5 h-8 w-8 rounded-lg bg-gray-50 dark:bg-white/5 flex items-center justify-center flex-shrink-0">
                                    <span className="text-xs font-bold text-gray-400">#</span>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{field.label}</p>
                                    <div className="text-sm font-medium text-gray-800 dark:text-slate-100">{field.component}</div>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            {/* Notes Section */}
            <div className="bg-white dark:bg-card p-6 rounded-xl border border-gray-200 dark:border-white/10 shadow-sm">
                <h3 className="text-lg font-semibold text-gray-900 dark:text-slate-100 mb-4">{t('Notes')}</h3>
                <div className="bg-gray-50 dark:bg-white/5 p-4 rounded-lg">
                    <RichTextEditor
                        content={notesForm.notes}
                        onChange={(content) => setNotesData('notes', content)}
                        placeholder={t('Add notes...')}
                        className="min-h-[300px]"
                    />
                </div>
                <div className="flex justify-end mt-4">
                    <Button
                        type="button"
                        disabled={notesProcessing}
                        onClick={() => putNotes(route('lead.deals.update', deal.id))}
                    >
                        {notesProcessing ? t('Saving...') : t('Save')}
                    </Button>
                </div>
            </div>

            {/* Emails and Discussions Section */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {/* Emails */}
                <div className="bg-white dark:bg-card p-6 rounded-xl border border-gray-200 dark:border-white/10 shadow-sm">
                    <div className="flex justify-between items-center mb-4">
                        <h3 className="text-lg font-semibold text-gray-900 dark:text-slate-100">{t('Emails')}</h3>
                        <TooltipProvider>
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => setEmailModalOpen(true)}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Send Email')}</p>
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </div>
                    <div className="space-y-3 max-h-[400px] overflow-y-auto">
                        {deal.emails && deal.emails.length > 0 ? (
                            deal.emails.map((email: any, index: number) => {
                                const stripHtmlAndDecode = (html: string) => {
                                    if (!html) return '';
                                    return html
                                        .replace(/<[^>]*>/g, '')
                                        .replace(/&amp;/g, '&')
                                        .replace(/&lt;/g, '<')
                                        .replace(/&gt;/g, '>')
                                        .replace(/&quot;/g, '"')
                                        .replace(/&#39;/g, "'")
                                        .replace(/&nbsp;/g, ' ');
                                };
                                const cleanText = stripHtmlAndDecode(email.description);
                                return (
                                    <div key={index} className="bg-white dark:bg-card border border-gray-200 dark:border-white/10 rounded-lg p-4 shadow-sm">
                                        <div className="flex items-center justify-between mb-3">
                                            <div className="flex items-center gap-2">
                                                <div className="bg-gray-100 dark:bg-white/5 p-1 rounded-full">
                                                    <svg className="h-3 w-3 text-gray-600 dark:text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                                    </svg>
                                                </div>
                                                <div>
                                                    <p className="font-medium text-sm text-gray-900 dark:text-slate-100">{email.to}</p>
                                                    <p className="text-xs text-gray-500 dark:text-slate-400">{formatDateTime(email.created_at)}</p>
                                                </div>
                                            </div>
                                        </div>
                                        <div className="bg-white dark:bg-card rounded-lg p-3 border border-gray-100 dark:border-white/10">
                                            <h4 className="font-semibold text-gray-800 dark:text-slate-100 mb-2 text-sm">{email.subject}</h4>
                                            <div className="text-xs text-gray-700 dark:text-slate-300 leading-relaxed whitespace-pre-wrap">
                                                {cleanText}
                                            </div>
                                        </div>
                                    </div>
                                );
                            })
                        ) : (
                            <p className="text-gray-500 dark:text-slate-400 text-sm text-center py-4">{t('No emails found')}</p>
                        )}
                    </div>
                </div>

                {/* Discussions */}
                <div className="bg-white dark:bg-card p-6 rounded-xl border border-gray-200 dark:border-white/10 shadow-sm">
                    <div className="flex justify-between items-center mb-4">
                        <h3 className="text-lg font-semibold text-gray-900 dark:text-slate-100">{t('Discussions')}</h3>
                        <TooltipProvider>
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => setDiscussionModalOpen(true)}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Add Message')}</p>
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </div>
                    <div className="space-y-3 max-h-[400px] overflow-y-auto">
                        {deal.discussions && deal.discussions.length > 0 ? (
                            deal.discussions.map((discussion: any, index: number) => (
                                <div key={index} className="bg-gray-50 dark:bg-white/5 rounded-lg p-3 border border-gray-100 dark:border-white/10">
                                    <div className="flex items-center gap-2 mb-2">
                                        <Avatar className="h-7 w-7">
                                            {discussion.creator?.avatar ? (
                                                <img
                                                    src={getImagePath(discussion.creator.avatar)}
                                                    alt={discussion.creator.name}
                                                    className="h-full w-full object-cover rounded-full"
                                                />
                                            ) : (
                                                <AvatarFallback className="text-xs bg-primary/10">
                                                    {discussion.creator?.name?.charAt(0).toUpperCase()}
                                                </AvatarFallback>
                                            )}
                                        </Avatar>
                                        <span className="text-xs font-medium text-gray-700 dark:text-slate-300">{discussion.creator?.name}</span>
                                        <span className="text-xs text-gray-400 ml-auto">{formatDateTime(discussion.created_at)}</span>
                                    </div>
                                    <p className="text-sm leading-relaxed whitespace-pre-wrap">{discussion.comment}</p>
                                </div>
                            ))
                        ) : (
                            <p className="text-gray-500 dark:text-slate-400 text-sm text-center py-4">{t('No discussions found')}</p>
                        )}
                    </div>
                </div>
            </div>

            {/* Email Modal */}
            <Dialog open={emailModalOpen} onOpenChange={(open) => { setEmailModalOpen(open); if (!open) resetEmail(); }}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{t('Send Email')}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleEmailSubmit} className="space-y-4">
                        <div>
                            <Label htmlFor="to" required>{t('To')}</Label>
                            <Input
                                id="to"
                                type="email"
                                value={emailForm.to}
                                onChange={(e) => setEmailData('to', e.target.value)}
                                placeholder={t('Enter email address')}
                            />
                            <InputError message={emailErrors.to} />
                        </div>
                        <div className="flex gap-2 items-end">
                            <div className="flex-1">
                                <Label htmlFor="subject" required>{t('Subject')}</Label>
                                <Input
                                    id="subject"
                                    type="text"
                                    value={emailForm.subject}
                                    onChange={(e) => setEmailData('subject', e.target.value)}
                                    placeholder={t('Enter subject')}
                                />
                                <InputError message={emailErrors.subject} />
                            </div>
                            {emailSubjectAI.map(field => <div key={field.id}>{field.component}</div>)}
                        </div>
                        <div>
                            <div className="flex items-center justify-between mb-2">
                                <Label htmlFor="description" required>{t('Description')}</Label>
                                <div className="flex gap-2">
                                    {emailDescriptionAI.map(field => <div key={field.id}>{field.component}</div>)}
                                </div>
                            </div>
                            <RichTextEditor
                                key={`email-editor-${emailEditorKey}`}
                                content={emailForm.description}
                                onChange={(content) => setEmailData('description', content)}
                                placeholder={t('Enter email content')}
                                className="mt-1"
                            />
                            <InputError message={emailErrors.description} />
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => { setEmailModalOpen(false); resetEmail(); }}>{t('Cancel')}</Button>
                            <Button type="submit" disabled={emailProcessing}>
                                {emailProcessing ? t('Sending...') : t('Send Email')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Discussion Modal */}
            <Dialog open={discussionModalOpen} onOpenChange={(open) => { setDiscussionModalOpen(open); if (!open) resetDiscussion(); }}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Add Message')}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleDiscussionSubmit} className="space-y-4">
                        <div>
                            <Label htmlFor="message" required>{t('Message')}</Label>
                            <Textarea
                                id="message"
                                value={discussionForm.message}
                                onChange={(e) => setDiscussionData('message', e.target.value)}
                                placeholder={t('Enter your message')}
                                rows={3}
                            />
                            <InputError message={discussionErrors.message} />
                        </div>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => { setDiscussionModalOpen(false); resetDiscussion(); }}>{t('Cancel')}</Button>
                            <Button type="submit" disabled={discussionProcessing}>
                                {discussionProcessing ? t('Saving...') : t('Save')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
