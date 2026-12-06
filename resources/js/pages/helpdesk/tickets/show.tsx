import { useState, useEffect, useRef } from 'react';
import { sanitizeHtml } from '@/utils/sanitize-html';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmationDialog } from "@/components/ui/confirmation-dialog";
import { ArrowLeft } from "lucide-react";
import ChatMessage from '../components/ChatMessage';
import ReplyForm from '../components/ReplyForm';
import { formatDate } from '@/utils/helpers';
import { ShowHelpdeskTicketProps, HelpdeskReply } from './types';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

const statusLabel = (status: string) => status.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());

export default function Show() {
    const { ticket, auth, supportAgents, canChangeStatus } = usePage<ShowHelpdeskTicketProps>().props;
    const { t } = useTranslation();
    const [replies, setReplies] = useState<HelpdeskReply[]>(ticket.replies || []);
    const messagesEndRef = useRef<HTMLDivElement>(null);
    const [deleteDialog, setDeleteDialog] = useState({ isOpen: false, replyId: null as number | null });
    const [statusUpdating, setStatusUpdating] = useState(false);

    useFlashMessages();

    const scrollToBottom = () => {
        messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    };

    useEffect(() => {
        scrollToBottom();
    }, [replies]);

    const handleReplyAdded = (newReply: HelpdeskReply) => {
        setReplies(prev => [...prev, newReply]);
    };

    const handleDeleteReply = (replyId: number) => {
        setDeleteDialog({ isOpen: true, replyId });
    };

    const confirmDeleteReply = async () => {
        if (!deleteDialog.replyId) return;

        try {
            const response = await fetch(route('helpdesk-replies.destroy', deleteDialog.replyId), {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
            });

            const data = await response.json();

            if (data.success) {
                setReplies(prev => prev.filter(reply => reply.id !== deleteDialog.replyId));
                setDeleteDialog({ isOpen: false, replyId: null });
                // Show success message
                router.reload({ only: [], onSuccess: () => {
                    // Flash message from controller will be displayed
                }});
            }
        } catch (error) {
            console.error('Error deleting reply:', error);
        }
    };

    const getStatusBadge = (status: string) => {
        const colors = {
            open: 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300',
            in_progress: 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300',
            waiting_customer: 'bg-cyan-100 dark:bg-cyan-950/40 text-cyan-800 dark:text-cyan-300',
            waiting_internal: 'bg-purple-100 dark:bg-purple-950/40 text-purple-800 dark:text-purple-300',
            resolved: 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300',
            closed: 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100'
        };
        return (
            <span className={`px-2 py-1 rounded-full text-sm ${colors[status as keyof typeof colors]}`}>
                {t(status.replace('_', ' ').charAt(0).toUpperCase() + status.replace('_', ' ').slice(1))}
            </span>
        );
    };

    const getPriorityBadge = (priority: string) => {
        const colors = {
            low: 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300',
            medium: 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300',
            high: 'bg-orange-100 dark:bg-orange-950/40 text-orange-800 dark:text-orange-300',
            urgent: 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300'
        };
        return (
            <span className={`px-2 py-1 rounded-full text-sm ${colors[priority as keyof typeof colors]}`}>
                {t(priority.charAt(0).toUpperCase() + priority.slice(1))}
            </span>
        );
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: 'Support Tickets', url: route('helpdesk-tickets.index')},
                {label: `${ticket.title}`}
            ]}
            pageTitle={`Ticket #${ticket.ticket_id}`}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('helpdesk-tickets.index'))}
                >
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`Ticket #${ticket.ticket_id} - ${ticket.title}`} />

            {/* Ticket Header */}
            <Card className="mb-6">
                <CardContent className="p-6">
                    <div className="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-6">
                        <div className="flex-1">
                            <div className="flex items-center gap-3 mb-4">
                                <h3 className="text-xl font-bold text-gray-900 dark:text-slate-100">#{ticket.ticket_id} - {ticket.title}</h3>
                                <div className="flex gap-2">
                                    {getStatusBadge(ticket.status)}
                                    {getPriorityBadge(ticket.priority)}
                                </div>
                            </div>
                            <div className="prose prose-sm max-w-none text-gray-700 dark:text-slate-300" dangerouslySetInnerHTML={{ __html: sanitizeHtml(ticket.description) }} />
                        </div>

                        <div className="lg:w-80 space-y-4">
                            <div className="grid grid-cols-2 gap-4">
                                <div className="space-y-4">
                                    <div>
                                        <label className="text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wide">{t('Category')}</label>
                                        <p className="text-sm font-medium text-gray-900 dark:text-slate-100 mt-1">{ticket.category?.name || '-'}</p>
                                    </div>
                                    <div>
                                        <label className="text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wide">{t('Created At')}</label>
                                        <p className="text-sm font-medium text-gray-900 dark:text-slate-100 mt-1">{formatDate(ticket.created_at)}</p>
                                    </div>
                                </div>
                                <div className="space-y-4">
                                    <div>
                                        <label className="text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wide">{t('Requester')}</label>
                                        <p className="text-sm font-medium text-gray-900 dark:text-slate-100 mt-1">{ticket.requester?.name || t('Unknown (legacy ticket)')}</p>
                                    </div>
                                    {canChangeStatus && (
                                        <div>
                                            <label className="text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wide">{t('Status')}</label>
                                            <Select
                                                value={ticket.status}
                                                disabled={statusUpdating}
                                                onValueChange={(status) => {
                                                    setStatusUpdating(true);
                                                    router.patch(
                                                        route('helpdesk-tickets.status', ticket.id),
                                                        { status },
                                                        {
                                                            preserveScroll: true,
                                                            onFinish: () => setStatusUpdating(false),
                                                        },
                                                    );
                                                }}
                                            >
                                                <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                                <SelectContent>
                                                    {['open', 'in_progress', 'waiting_customer', 'waiting_internal', 'resolved', 'closed'].map((status) => (
                                                        <SelectItem key={status} value={status}>{t(statusLabel(status))}</SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    )}
                                </div>
                            </div>
                            {ticket.assigned_agent && (
                                <div>
                                    <label className="text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wide">{t('Assigned To')}</label>
                                    <p className="text-sm font-medium text-gray-900 dark:text-slate-100 mt-1">{ticket.assigned_agent.name}</p>
                                </div>
                            )}
                            {auth.user?.permissions?.includes('assign-helpdesk-tickets') && (
                                <div>
                                    <label className="text-xs font-medium text-gray-500 dark:text-slate-400 uppercase tracking-wide">{t('Assigned Agent')}</label>
                                    <Select
                                        value={ticket.assigned_agent_id?.toString() || 'unassigned'}
                                        onValueChange={(value) => router.put(route('helpdesk-tickets.assign', ticket.id), { assigned_agent_id: value === 'unassigned' ? null : Number(value) }, { preserveScroll: true })}
                                    >
                                        <SelectTrigger className="mt-1"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="unassigned">{t('Unassigned')}</SelectItem>
                                            {supportAgents.map((agent) => <SelectItem key={agent.id} value={agent.id.toString()}>{agent.name}</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                        </div>
                    </div>
                </CardContent>
            </Card>

            {((ticket.status_histories?.length ?? 0) > 0 || (ticket.assignment_histories?.length ?? 0) > 0) && (
                <Card className="mb-6">
                    <CardHeader className="border-b bg-gray-50/50 dark:bg-white/5 py-4">
                        <CardTitle className="text-lg font-semibold">{t('History')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-6 p-6 md:grid-cols-2">
                        {(ticket.status_histories?.length ?? 0) > 0 && (
                            <div>
                                <h3 className="mb-3 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-slate-400">{t('Status changes')}</h3>
                                <ul className="space-y-2 text-sm">
                                    {ticket.status_histories!.map((entry) => (
                                        <li key={entry.id} className="flex flex-wrap justify-between gap-2 border-b pb-2 last:border-0">
                                            <span>{entry.from_status ? `${t(statusLabel(entry.from_status))} \u2192 ` : ''}<strong>{t(statusLabel(entry.to_status))}</strong>{entry.changed_by_name ? ` \u00b7 ${entry.changed_by_name}` : ''}</span>
                                            <span className="text-gray-500 dark:text-slate-400">{formatDate(entry.created_at)}</span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        {(ticket.assignment_histories?.length ?? 0) > 0 && (
                            <div>
                                <h3 className="mb-3 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-slate-400">{t('Assignments')}</h3>
                                <ul className="space-y-2 text-sm">
                                    {ticket.assignment_histories!.map((entry) => (
                                        <li key={entry.id} className="flex flex-wrap justify-between gap-2 border-b pb-2 last:border-0">
                                            <span>{entry.from_agent_name || t('Unassigned')}{' \u2192 '}<strong>{entry.to_agent_name || t('Unassigned')}</strong>{entry.changed_by_name ? ` \u00b7 ${entry.changed_by_name}` : ''}</span>
                                            <span className="text-gray-500 dark:text-slate-400">{formatDate(entry.created_at)}</span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </CardContent>
                </Card>
            )}

            {/* Full Page Conversation */}
            <Card className="flex flex-col" style={{ height: 'calc(100vh - 50px)' }}>
                <CardHeader className="border-b bg-gray-50/50 dark:bg-white/5 py-4">
                    <div className="flex items-center justify-between">
                        <CardTitle className="text-lg font-semibold">{t('Conversation')}</CardTitle>
                        <div className="text-sm text-gray-500 dark:text-slate-400">
                            {replies.length} {replies.length === 1 ? t('message') : t('messages')}
                        </div>
                    </div>
                </CardHeader>

                {/* Messages Area - Full Height */}
                <CardContent className="flex-1 overflow-y-auto p-0">
                    <div className="h-full flex flex-col">
                        <div className="flex-1 overflow-y-auto p-6 space-y-6 scrollbar-thin scrollbar-thumb-gray-300 scrollbar-track-gray-100">
                            {replies.length === 0 ? (
                                <div className="flex items-center justify-center h-full">
                                    <div className="text-center">
                                        <div className="w-16 h-16 mx-auto mb-4 bg-gray-100 dark:bg-white/5 rounded-full flex items-center justify-center">
                                            <svg className="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                            </svg>
                                        </div>
                                        <h3 className="text-lg font-medium text-gray-900 dark:text-slate-100 mb-2">{t('No messages yet')}</h3>
                                        <p className="text-gray-500 dark:text-slate-400">{t('Start the conversation by sending a message below.')}</p>
                                    </div>
                                </div>
                            ) : (
                                <>
                                    {replies
                                        .filter(reply => !reply.is_internal || auth.user?.permissions?.includes('view-helpdesk-internal-notes'))
                                        .map((reply) => (
                                        <ChatMessage
                                            key={reply.id}
                                            reply={reply}
                                            isOwnMessage={reply.created_by === auth.user?.id}
                                            onDelete={handleDeleteReply}
                                            canDelete={auth.user?.permissions?.includes('delete-helpdesk-replies')}
                                        />
                                    ))}
                                    <div ref={messagesEndRef} />
                                </>
                            )}
                        </div>

                        {/* Reply Form - Fixed at Bottom */}
                        {auth.user?.permissions?.includes('create-helpdesk-replies') && ticket.status !== 'closed' && (
                            <div className="border-t bg-white dark:bg-card">
                                <ReplyForm
                                    ticketId={ticket.id}
                                    onReplyAdded={handleReplyAdded}
                                />
                            </div>
                        )}
                    </div>
                </CardContent>
            </Card>

            <ConfirmationDialog
                open={deleteDialog.isOpen}
                onOpenChange={(open) => setDeleteDialog({ isOpen: open, replyId: null })}
                title={t('Delete Reply')}
                message={t('Are you sure you want to delete this reply?')}
                confirmText={t('Delete')}
                onConfirm={confirmDeleteReply}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
