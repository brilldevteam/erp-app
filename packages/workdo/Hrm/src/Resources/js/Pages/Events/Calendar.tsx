
import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Calendar as CalendarIcon, Clock, Plus, List, Edit, Trash2, Eye, X, Check} from "lucide-react";
import CalendarView from "@/components/calendar-view";
import { formatDate, formatTime } from "@/utils/helpers";
import Create from './Create';
import EditEvent from './Edit';
import View from './View';

interface CalendarEvent {
    id: number;
    title: string;
    startDate: string;
    endDate: string;
    time: string;
    endTime: string;
    description: string;
    type: string;
    color: string;
    status: string;
    location: string;
    departments: number[];
    eventTypeId: number;
    approvedBy?: { id: number; name: string } | null;
    event_type?: any;
}

interface CalendarProps {
    events: CalendarEvent[];
    eventtypes: any[];
    departments: any[];
    auth?: {
        user?: {
            permissions?: string[];
        };
    };
}

export default function EventsCalendar() {
    const { t } = useTranslation();
    const { events, auth, eventtypes, departments } = usePage<CalendarProps>().props;
    
    const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
    const [isEditModalOpen, setIsEditModalOpen] = useState(false);
    const [editingEvent, setEditingEvent] = useState<any>(null);
    const [deleteConfirmOpen, setDeleteConfirmOpen] = useState(false);
    const [deletingEventId, setDeletingEventId] = useState<number | null>(null);
    const [viewingItem, setViewingItem] = useState<any>(null);
    const [currentDate, setCurrentDate] = useState(new Date());

    // Filter events for current month
    const currentMonthEvents = events.filter(event => {
        const eventDate = new Date(event.startDate);
        return eventDate.getMonth() === currentDate.getMonth() && 
               eventDate.getFullYear() === currentDate.getFullYear();
    });

    const handleDeleteEvent = () => {
        if (deletingEventId) {
            router.delete(route('hrm.events.destroy', deletingEventId), {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    toast.success('The event has been deleted.');
                    setDeleteConfirmOpen(false);
                    setDeletingEventId(null);
                },
                onError: () => {
                    toast.error('Failed to delete event.');
                    setDeleteConfirmOpen(false);
                    setDeletingEventId(null);
                }
            });
        }
    };

    const openEditModal = (event: CalendarEvent) => {
        setEditingEvent(event);
        setIsEditModalOpen(true);
    };

    const handleEventClick = (event: any) => {
        const calendarEvent = events.find(e => e.id === event.id);
        if (calendarEvent) {
            setViewingItem(transformEventForView(calendarEvent));
        }
    };

    const updateStatus = (eventId: number, newStatus: string) => {
        router.put(route('hrm.events.status-update', eventId), {
            status: newStatus
        }, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(t('Event status updated successfully.'));
                router.reload({ preserveState: true });
            },
            onError: () => {
                toast.error(t('Failed to update event status.'));
            }
        });
    };

    const transformEventForView = (event: CalendarEvent) => {
        // Find the event type from the eventtypes array
        const eventType = eventtypes?.find(et => et.id === event.eventTypeId);
        
        // Get departments for this event
        const eventDepartments = event.departments?.map(deptId => {
            return departments?.find(d => d.id === deptId);
        }).filter(Boolean) || [];
        
        return {
            id: event.id,
            title: event.title,
            description: event.description,
            event_type_id: event.eventTypeId,
            start_date: event.startDate,
            end_date: event.endDate,
            start_time: event.time,
            end_time: event.endTime,
            location: event.location,
            status: event.status,
            approved_by: event.approvedBy ? { id: event.approvedBy.id, name: event.approvedBy.name } : null,
            event_type: eventType || { id: event.eventTypeId, event_type: event.type },
            departments: eventDepartments,
            created_at: ''
        };
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('HRM') , url: route('hrm.index')},
                { label: t('Events'), href: route('hrm.events.index') },
                { label: t('Calendar') }
            ]}
            pageTitle={t('Events Calendar')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {auth?.user?.permissions?.includes('manage-events') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" variant="outline" onClick={() => router.get(route('hrm.events.index'))}>
                                        <List className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('List View')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {auth?.user?.permissions?.includes('create-events') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => setIsCreateModalOpen(true)}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Create')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                    </TooltipProvider>
                </div>
            }
        >
            <Head title={t('Events Calendar')} />

            <div className="space-y-6">
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div className="lg:col-span-2">
                        <Card>
                            <CardContent>
                                <CalendarView events={events} onEventClick={handleEventClick} />
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-4">
                        <Card className="h-full">
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Clock className="h-4 w-4" />
                                    {t('Current Month Events')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="max-h-[75vh] overflow-y-auto pr-3">
                                {currentMonthEvents.length === 0 ? (
                                    <div className="text-center py-12 text-gray-400 dark:text-gray-500">
                                        <CalendarIcon className="h-12 w-12 mx-auto mb-3 opacity-40" />
                                        <p className="text-sm">{t('No Events')}</p>
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        {currentMonthEvents.map(event => (
                                            <div key={event.id} className="border border-gray-200 dark:border-gray-700 rounded-lg p-3 hover:shadow-md dark:hover:shadow-lg transition-shadow bg-white dark:bg-slate-800">
                                                <div className="space-y-3">
                                                    <div className="flex items-start justify-between gap-2">
                                                        <div className="flex-1 min-w-0">
                                                            <h4 className="font-semibold text-gray-900 dark:text-gray-100 truncate">{event.title}</h4>
                                                        </div>
                                                        <Badge 
                                                            style={{ backgroundColor: `${event.color}1A`, color: event.color }}
                                                            className="flex-shrink-0 text-xs font-medium"
                                                        >
                                                            {event.type}
                                                        </Badge>
                                                    </div>

                                                    <div className="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                                                        <Clock className="h-3.5 w-3.5 flex-shrink-0" />
                                                        <span className="truncate">
                                                            {event.startDate === event.endDate ?
                                                                `${formatDate(event.startDate)} - ${formatTime(event.time)} to ${formatTime(event.endTime || event.time)}` :
                                                                `${formatDate(event.startDate)} - ${formatDate(event.endDate)}`
                                                            }
                                                        </span>
                                                    </div>

                                                    {event.description && (
                                                        <p className="text-xs text-gray-600 dark:text-gray-400 line-clamp-2">{event.description}</p>
                                                    )}

                                                    <div className="flex items-center justify-between gap-2 pt-1">
                                                        <span className={`px-2 py-1 rounded-full text-sm ${
                                                            event.status === 'approved'? 'bg-green-100 text-green-800':
                                                            event.status === 'pending'?'bg-yellow-100 text-yellow-800' : 
                                                            'bg-red-100 text-red-800'
                                                        }`}>
                                                            {event.status.charAt(0).toUpperCase() + event.status.slice(1)}
                                                        </span>

                                                        <div className="flex gap-1.5">
                                                            <TooltipProvider>
                                                                {auth?.user?.permissions?.includes('manage-event-status') && event.status === 'pending' && (
                                                                    <>
                                                                        <Tooltip delayDuration={0}>
                                                                            <TooltipTrigger asChild>
                                                                                <Button variant="ghost" size="sm" onClick={() => updateStatus(event.id, 'approved')} className="h-7 w-7 p-0 text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300">
                                                                                    <Check className="h-3.5 w-3.5" />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent>
                                                                                <p>{t('Approve')}</p>
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                        <Tooltip delayDuration={0}>
                                                                            <TooltipTrigger asChild>
                                                                                <Button variant="ghost" size="sm" onClick={() => updateStatus(event.id, 'reject')} className="h-7 w-7 p-0 text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300">
                                                                                    <X className="h-3.5 w-3.5" />
                                                                                </Button>
                                                                            </TooltipTrigger>
                                                                            <TooltipContent>
                                                                                <p>{t('Reject')}</p>
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                    </>
                                                                )}
                                                                {auth?.user?.permissions?.includes('view-events') && (
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button variant="ghost" size="sm" onClick={() => setViewingItem(transformEventForView(event))} className="h-7 w-7 p-0 text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300">
                                                                                <Eye className="h-3.5 w-3.5" />
                                                                            </Button>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent>
                                                                            <p>{t('View')}</p>
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                )}
                                                                {auth?.user?.permissions?.includes('edit-events') && (
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="sm"
                                                                                className="h-7 w-7 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300"
                                                                                onClick={() => openEditModal(event)}
                                                                            >
                                                                                <Edit className="h-3.5 w-3.5" />
                                                                            </Button>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent>
                                                                            <p>{t('Edit')}</p>
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                )}
                                                                {auth?.user?.permissions?.includes('delete-events') && (
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="sm"
                                                                                className="h-7 w-7 p-0 text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300"
                                                                                onClick={() => {
                                                                                    setDeletingEventId(event.id);
                                                                                    setDeleteConfirmOpen(true);
                                                                                }}
                                                                            >
                                                                                <Trash2 className="h-3.5 w-3.5" />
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
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>

            <Dialog open={isCreateModalOpen} onOpenChange={setIsCreateModalOpen}>
                <Create onSuccess={() => {
                    setIsCreateModalOpen(false);
                    router.reload({ preserveState: true });
                }} />
            </Dialog>

            <Dialog open={isEditModalOpen} onOpenChange={setIsEditModalOpen}>
                {editingEvent && <EditEvent event={editingEvent} onSuccess={() => {
                    setIsEditModalOpen(false);
                    setEditingEvent(null);
                    toast.success(t('The event details are updated successfully.'));
                    router.reload({ preserveState: true });
                }} />}
            </Dialog>

            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View event={viewingItem} />}
            </Dialog>

            <ConfirmationDialog
                open={deleteConfirmOpen}
                onOpenChange={setDeleteConfirmOpen}
                title={t('Delete Event')}
                message={t('Are you sure you want to delete this event?')}
                confirmText={t('Delete')}
                onConfirm={handleDeleteEvent}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
