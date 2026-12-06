import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Lead } from '../types';
import { formatDate, formatDateTime } from '@/utils/helpers';
import { RichTextEditor } from '@/components/ui/rich-text-editor';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { InputError } from '@/components/ui/input-error';
import { Textarea } from '@/components/ui/textarea';
import { useForm, usePage } from '@inertiajs/react';
import { Plus, Mail, Phone, Calendar, User, GitBranch, Layers, CheckSquare, Globe, Package } from 'lucide-react';
import { useFormFields } from '@/hooks/useFormFields';
import { getImagePath } from '@/utils/helpers';

interface GeneralProps {
    lead: Lead;
}

export default function General({ lead }: GeneralProps) {
    const { t } = useTranslation();
    const { productItems, sourceItems } = usePage<any>().props;
    const productItemsList: { id: number; name: string }[] = productItems || [];
    const sourceItemsList: { id: number; name: string }[] = sourceItems || [];
    const [emailModalOpen, setEmailModalOpen] = useState(false);
    const [discussionModalOpen, setDiscussionModalOpen] = useState(false);
    const [emailEditorKey, setEmailEditorKey] = useState(0);

    const { data: emailForm, setData: setEmailData, post: postEmail, processing: emailProcessing, errors: emailErrors, reset: resetEmail } = useForm({
        to: '',
        subject: '',
        description: '',
    });

    const { data: notesForm, setData: setNotesData, put: putNotes, processing: notesProcessing, errors: notesErrors } = useForm({
        name: lead.name,
        email: lead.email,
        subject: lead.subject,
        user_id: lead.user_id,
        phone: lead.phone || '',
        date: lead.date || '',
        pipeline_id: lead.pipeline_id,
        stage_id: lead.stage_id,
        notes: lead.notes || '',
    });

    const { data: discussionForm, setData: setDiscussionData, post: postDiscussion, processing: discussionProcessing, errors: discussionErrors, reset: resetDiscussion } = useForm({
        message: '',
    });

    const customFields = useFormFields('getCustomFields', { ...lead, module: 'Lead', sub_module: 'Lead', id: lead.id }, () => {}, {}, 'view', t);

    const emailSubjectAI = useFormFields('aiField', emailForm, (field, value) => {
        setEmailData(field as any, value);
    }, {}, 'create', 'subject', 'Subject', 'lead', 'lead_email');

    const emailDescriptionAI = useFormFields('aiField', emailForm, (field, value) => {
        setEmailData(field as any, value);
        setEmailEditorKey(prev => prev + 1);
    }, {}, 'create', 'description', 'Description', 'lead', 'lead_email');

    const handleEmailSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        postEmail(route('lead.leads.store-email', lead.id), {
            onSuccess: () => {
                resetEmail();
                setEmailModalOpen(false);
            }
        });
    };

    const handleDiscussionSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        postDiscussion(route('lead.leads.store-discussion', lead.id), {
            onSuccess: () => {
                resetDiscussion();
                setDiscussionModalOpen(false);
            }
        });
    };

    return (
        <div className="space-y-6 sm:space-y-8">
            {/* Stats Cards */}
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
                <div className="bg-white dark:bg-slate-800 rounded-xl border border-gray-200 dark:border-slate-700 shadow-sm p-3 sm:p-4 flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <div className="h-9 w-9 sm:h-10 sm:w-10 rounded-lg bg-blue-50 dark:bg-blue-900/30 flex items-center justify-center flex-shrink-0">
                        <Mail className="h-4 w-4 sm:h-5 sm:w-5 text-blue-500" />
                    </div>
                    <div className="min-w-0 flex-1">
                        <p className="text-xl sm:text-2xl font-bold text-gray-900 dark:text-gray-100 truncate">{lead.emails?.length ?? 0}</p>
                        <p className="text-xs text-gray-500 dark:text-gray-400 truncate">{t('Emails')}</p>
                    </div>
                </div>
                <div className="bg-white dark:bg-slate-800 rounded-xl border border-gray-200 dark:border-slate-700 shadow-sm p-3 sm:p-4 flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <div className="h-9 w-9 sm:h-10 sm:w-10 rounded-lg bg-green-50 dark:bg-green-900/30 flex items-center justify-center flex-shrink-0">
                        <Globe className="h-4 w-4 sm:h-5 sm:w-5 text-green-500" />
                    </div>
                    <div className="min-w-0 flex-1">
                        <p className="text-xl sm:text-2xl font-bold text-gray-900 dark:text-gray-100 truncate">{sourceItemsList.length}</p>
                        <p className="text-xs text-gray-500 dark:text-gray-400 truncate">{t('Sources')}</p>
                    </div>
                </div>
                <div className="bg-white dark:bg-slate-800 rounded-xl border border-gray-200 dark:border-slate-700 shadow-sm p-3 sm:p-4 flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <div className="h-9 w-9 sm:h-10 sm:w-10 rounded-lg bg-orange-50 dark:bg-orange-900/30 flex items-center justify-center flex-shrink-0">
                        <Package className="h-4 w-4 sm:h-5 sm:w-5 text-orange-500" />
                    </div>
                    <div className="min-w-0 flex-1">
                        <p className="text-xl sm:text-2xl font-bold text-gray-900 dark:text-gray-100 truncate">{productItemsList.length}</p>
                        <p className="text-xs text-gray-500 dark:text-gray-400 truncate">{t('Products')}</p>
                    </div>
                </div>
                <div className="bg-white dark:bg-slate-800 rounded-xl border border-gray-200 dark:border-slate-700 shadow-sm p-3 sm:p-4 flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <div className="h-9 w-9 sm:h-10 sm:w-10 rounded-lg bg-violet-50 dark:bg-violet-900/30 flex items-center justify-center flex-shrink-0">
                        <CheckSquare className="h-4 w-4 sm:h-5 sm:w-5 text-violet-500" />
                    </div>
                    <div className="min-w-0 flex-1">
                        <p className="text-xl sm:text-2xl font-bold text-gray-900 dark:text-gray-100 truncate">{lead.tasks?.length ?? 0}</p>
                        <p className="text-xs text-gray-500 dark:text-gray-400 truncate">{t('Tasks')}</p>
                    </div>
                </div>
            </div>
            
            {/* Header + Details — Combined Card */}
            <div className="bg-white dark:bg-slate-800 rounded-xl border border-gray-200 dark:border-slate-700 shadow-sm overflow-hidden">

                {/* Header */}
                <div className="bg-gradient-to-r from-blue-50 dark:from-slate-700 to-indigo-50 dark:to-slate-600 px-4 sm:px-6 py-4 sm:py-5 border-b border-blue-100 dark:border-slate-600">
                    <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div className="min-w-0">
                            <h1 className="text-base sm:text-lg font-bold text-gray-900 dark:text-gray-100 break-words">{lead.name}</h1>
                            {lead.subject && (
                                <p className="text-sm text-gray-500 dark:text-gray-400 mt-1 break-words">{lead.subject}</p>
                            )}
                        </div>
                    </div>
                </div>

                {/* Details Grid */}
                <div className="px-4 sm:px-6 py-4 sm:py-5">
                    <div className="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-x-6 xl:gap-x-8 gap-y-4 sm:gap-y-5">
                        <div className="flex items-start gap-3 min-w-0">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-blue-50 dark:bg-blue-900/30 flex items-center justify-center flex-shrink-0">
                                <Mail className="h-4 w-4 text-blue-500" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">{t('Email')}</p>
                                <p className="text-sm font-medium text-gray-800 dark:text-gray-200 break-all">{lead.email || '-'}</p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3 min-w-0">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-green-50 dark:bg-green-900/30 flex items-center justify-center flex-shrink-0">
                                <Phone className="h-4 w-4 text-green-500" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">{t('Phone')}</p>
                                <p className="text-sm font-medium text-gray-800 dark:text-gray-200 break-words">{lead.phone || '-'}</p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3 min-w-0">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-orange-50 dark:bg-orange-900/30 flex items-center justify-center flex-shrink-0">
                                <Calendar className="h-4 w-4 text-orange-500" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">{t('Follow Up Date')}</p>
                                <p className={`text-sm font-medium break-words ${
                                    lead.date && new Date(lead.date) < new Date() ? 'text-red-500' : 'text-gray-800 dark:text-gray-200'
                                }`}>
                                    {lead.date ? formatDate(lead.date) : '-'}
                                </p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3 min-w-0">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center flex-shrink-0">
                                <GitBranch className="h-4 w-4 text-indigo-500" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">{t('Pipeline')}</p>
                                <p className="text-sm font-medium text-gray-800 dark:text-gray-200 break-words">{lead.pipeline?.name || '-'}</p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3 min-w-0">
                            <div className="mt-0.5 h-8 w-8 rounded-lg bg-blue-50 dark:bg-blue-900/30 flex items-center justify-center flex-shrink-0">
                                <Layers className="h-4 w-4 text-blue-500" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">{t('Stage')}</p>
                                <p className="text-sm font-medium text-gray-800 dark:text-gray-200 break-words">{lead.stage?.name || '-'}</p>
                            </div>
                        </div>

                        {customFields.map((field, index) => (
                            <div key={index} className="flex items-start gap-3 min-w-0">
                                <div className="mt-0.5 h-8 w-8 rounded-lg bg-gray-50 dark:bg-gray-700 flex items-center justify-center flex-shrink-0">
                                    <span className="text-xs font-bold text-gray-400 dark:text-gray-500">#</span>
                                </div>
                                <div className="min-w-0 flex-1">
                                    <p className="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5 truncate">{field.label}</p>
                                    <div className="text-sm font-medium text-gray-800 dark:text-gray-200 break-words">{field.component}</div>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            {/* Description Section */}
            {lead.description && (
                <div className="bg-white dark:bg-slate-800 p-4 sm:p-6 rounded-xl border border-gray-200 dark:border-slate-700 shadow-sm overflow-hidden">
                    <h3 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">{t('Description')}</h3>
                    <div
                        className="prose prose-sm dark:prose-invert max-w-none text-gray-700 dark:text-gray-300 break-words"
                        dangerouslySetInnerHTML={{ __html: lead.description }}
                    />
                </div>
            )}

            {/* Notes Section */}
            <div className="bg-white dark:bg-slate-800 p-4 sm:p-6 rounded-xl border border-gray-200 dark:border-slate-700 shadow-sm overflow-hidden">
                <h3 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">{t('Requirement')}</h3>
                <div className="bg-gray-50 dark:bg-slate-700 p-3 sm:p-4 rounded-lg overflow-hidden">
                    <RichTextEditor
                        content={notesForm.notes}
                        onChange={(content) => setNotesData('notes', content)}
                        placeholder={t('Add notes...')}
                        className="min-h-[250px] sm:min-h-[300px]"
                    />
                </div>
                <div className="flex justify-end mt-4">
                    <Button
                        type="button"
                        disabled={notesProcessing}
                        onClick={() => putNotes(route('lead.leads.update', lead.id), { preserveState: false })}
                    >
                        {notesProcessing ? t('Saving...') : t('Save')}
                    </Button>
                </div>
            </div>

            {/* Emails and Discussions Section */}
            <div className="grid grid-cols-1 xl:grid-cols-2 gap-6">
                {/* Emails */}
                <div className="bg-white dark:bg-slate-800 p-4 sm:p-6 rounded-xl border border-gray-200 dark:border-slate-700 shadow-sm flex flex-col min-w-0">
                    <div className="flex justify-between items-center mb-4 gap-2">
                        <h3 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-gray-100 truncate">{t('Emails')}</h3>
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
                    <div className="space-y-3 max-h-[400px] overflow-y-auto min-w-0">
                        {lead.emails && lead.emails.length > 0 ? (
                            lead.emails.map((email: any, index: number) => {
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
                                    <div key={index} className="bg-white dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-lg p-3 sm:p-4 shadow-sm min-w-0">
                                        <div className="flex items-center justify-between mb-3 gap-2">
                                            <div className="flex items-center gap-2 min-w-0 flex-1">
                                                <div className="bg-gray-100 dark:bg-slate-600 p-1 rounded-full flex-shrink-0">
                                                    <svg className="h-3 w-3 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                                    </svg>
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <p className="font-medium text-sm text-gray-900 dark:text-gray-100 truncate">{email.to}</p>
                                                    <p className="text-xs text-gray-500 dark:text-gray-400 truncate">{formatDateTime(email.created_at)}</p>
                                                </div>
                                            </div>
                                        </div>
                                        <div className="bg-white dark:bg-slate-700 rounded-lg p-3 border border-gray-100 dark:border-slate-600 overflow-hidden">
                                            <h4 className="font-semibold text-gray-800 dark:text-gray-200 mb-2 text-sm break-words">{email.subject}</h4>
                                            <div className="text-xs text-gray-700 dark:text-gray-300 leading-relaxed whitespace-pre-wrap break-words">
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
                <div className="bg-white dark:bg-slate-800 p-4 sm:p-6 rounded-xl border border-gray-200 dark:border-slate-700 shadow-sm flex flex-col min-w-0">
                    <div className="flex justify-between items-center mb-4 gap-2">
                        <h3 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-gray-100 truncate">{t('Discussions')}</h3>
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
                    <div className="space-y-3 max-h-[400px] overflow-y-auto min-w-0">
                        {lead.discussions && lead.discussions.length > 0 ? (
                            lead.discussions.map((discussion: any, index: number) => (
                                <div key={index} className="bg-gray-50 dark:bg-slate-700 rounded-lg p-3 border border-gray-100 dark:border-slate-600 min-w-0">
                                    <div className="flex items-center gap-2 mb-2 flex-wrap sm:flex-nowrap">
                                        <div className="h-8 w-8 rounded-md border-2 border-background overflow-hidden flex-shrink-0">
                                            {discussion.creator?.avatar ? (
                                                <img src={getImagePath(discussion.creator.avatar)} alt={discussion.creator?.name} className="h-full w-full object-cover" />
                                            ) : (
                                                <div className="h-full w-full bg-primary/10 flex items-center justify-center text-xs font-medium">
                                                    {discussion.creator?.name?.charAt(0)?.toUpperCase() || '-'}
                                                </div>
                                            )}
                                        </div>
                                        <div className="flex-1 min-w-0">
                                            <p className="font-medium text-sm text-gray-900 dark:text-gray-100 truncate">{discussion.creator?.name || t('-')}</p>
                                            <p className="text-xs text-gray-400 dark:text-gray-500 truncate">{discussion.creator?.email || '-'}</p>
                                        </div>
                                        <span className="text-xs text-gray-400 dark:text-gray-500 flex-shrink-0 sm:ms-2">{formatDateTime(discussion.created_at)}</span>
                                    </div>
                                    <p className="text-sm leading-relaxed whitespace-pre-wrap break-words text-gray-700 dark:text-gray-300">{discussion.comment}</p>
                                </div>
                            ))
                        ) : (
                            <p className="text-gray-500 dark:text-gray-400 text-sm text-center py-4">{t('No discussions found')}</p>
                        )}
                    </div>
                </div>
            </div>

            {/* Email Modal */}
            <Dialog open={emailModalOpen} onOpenChange={(open) => { setEmailModalOpen(open); if (!open) resetEmail(); }}>
                <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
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
                        <div className="flex flex-col sm:flex-row gap-2 sm:items-end">
                            <div className="flex-1 min-w-0">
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
                            {emailSubjectAI.length > 0 && (
                                <div className="flex items-center gap-1 flex-shrink-0">
                                    {emailSubjectAI.map(field => <div key={field.id}>{field.component}</div>)}
                                </div>
                            )}
                        </div>
                        <div>
                            <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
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
                        <div className="flex flex-wrap justify-end gap-2">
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
                <DialogContent className="max-w-md max-h-[90vh] overflow-y-auto">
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
                        <div className="flex flex-wrap justify-end gap-2">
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
