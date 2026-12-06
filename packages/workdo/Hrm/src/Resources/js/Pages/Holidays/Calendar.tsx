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
import { Calendar as CalendarIcon, Clock, Plus, List, Edit, Trash2, Eye } from "lucide-react";
import CalendarView from "@/components/calendar-view";
import { formatDate } from "@/utils/helpers";
import Create from './Create';
import EditHoliday from './Edit';
import View from './View';
import { CalendarHoliday, HolidaysCalendarProps, Holiday } from './types';

const toHoliday = (calendarHoliday: CalendarHoliday): Holiday => ({
    id: calendarHoliday.id,
    name: calendarHoliday.title,
    start_date: calendarHoliday.startDate,
    end_date: calendarHoliday.endDate,
    holiday_type_id: calendarHoliday.holidayTypeId,
    holiday_type: { holiday_type: calendarHoliday.type },
    description: calendarHoliday.description,
    is_paid: calendarHoliday.is_paid,
    created_at: '',
});

export default function HolidaysCalendar() {
    const { t } = useTranslation();
    const { holidays, auth } = usePage<HolidaysCalendarProps>().props;

    const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
    const [isEditModalOpen, setIsEditModalOpen] = useState(false);
    const [editingHoliday, setEditingHoliday] = useState<CalendarHoliday | null>(null);
    const [deleteConfirmOpen, setDeleteConfirmOpen] = useState(false);
    const [deletingHolidayId, setDeletingHolidayId] = useState<number | null>(null);
    const [viewingItem, setViewingItem] = useState<Holiday | null>(null);

    const handleDeleteHoliday = () => {
        if (deletingHolidayId) {
            router.delete(route('hrm.holidays.destroy', deletingHolidayId), {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    toast.success(t('The holiday has been deleted.'));
                    setDeleteConfirmOpen(false);
                    setDeletingHolidayId(null);
                },
                onError: () => {
                    toast.error(t('Failed to delete holiday.'));
                    setDeleteConfirmOpen(false);
                    setDeletingHolidayId(null);
                }
            });
        }
    };

    const openEditModal = (holiday: CalendarHoliday) => {
        setEditingHoliday(holiday);
        setIsEditModalOpen(true);
    };

    const handleEventClick = (event: any) => {
        const holiday = holidays.find(h => h.id === event.id);
        if (holiday) {
            setViewingItem(toHoliday(holiday));
        }
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('HRM'), url: route('hrm.index') },
                { label: t('Leave Management')},
                { label: t('Holidays'), href: route('hrm.holidays.index') },
                { label: t('Calendar') }
            ]}
            pageTitle={t('Holidays Calendar')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {auth?.user?.permissions?.includes('manage-holidays') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" variant="outline" onClick={() => router.get(route('hrm.holidays.index'))}>
                                        <List className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('List View')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {auth?.user?.permissions?.includes('create-holidays') && (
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
            <Head title={t('Holidays Calendar')} />

            <div className="space-y-6">
                <div className="grid grid-cols-1 xl:grid-cols-3 gap-6">
                    <div className="xl:col-span-2">
                        <Card className="dark:bg-zinc-900 dark:border-zinc-700">
                            <CardContent>
                                <CalendarView events={holidays} onEventClick={handleEventClick} />
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-4">
                        <Card className="h-full dark:bg-zinc-900 dark:border-zinc-700">
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center gap-2 text-base dark:text-gray-100">
                                    <Clock className="h-4 w-4" />
                                    {t('All Holidays')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="max-h-[75vh] overflow-y-auto pr-3">
                                {holidays.length === 0 ? (
                                    <div className="text-center py-12 text-gray-400 dark:text-gray-500">
                                        <CalendarIcon className="h-12 w-12 mx-auto mb-3 opacity-40" />
                                        <p className="text-sm">{t('No Holidays')}</p>
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        {holidays.map(holiday => (
                                            <div key={holiday.id} className="border border-gray-200 dark:border-zinc-700 dark:bg-zinc-800 rounded-lg p-3 hover:shadow-md dark:hover:shadow-zinc-900/50 transition-shadow">
                                                <div className="space-y-3">
                                                    <div className="flex items-start justify-between gap-2">
                                                        <div className="flex-1 min-w-0">
                                                            <h4 className="font-semibold text-gray-900 dark:text-gray-100 truncate">{holiday.title}</h4>
                                                        </div>
                                                        <Badge 
                                                            style={{ backgroundColor: `${holiday.color}1A`, color: holiday.color }}
                                                            className="flex-shrink-0 text-xs font-medium"
                                                        >
                                                            {holiday.type}
                                                        </Badge>
                                                    </div>

                                                    <div className="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
                                                        <Clock className="h-3.5 w-3.5 flex-shrink-0" />
                                                        <span className="truncate">
                                                            {holiday.startDate === holiday.endDate
                                                                ? formatDate(holiday.startDate)
                                                                : `${formatDate(holiday.startDate)} - ${formatDate(holiday.endDate)}`
                                                            }
                                                        </span>
                                                    </div>

                                                    {holiday.description && (
                                                        <p className="text-xs text-gray-600 dark:text-gray-400 line-clamp-2">{holiday.description}</p>
                                                    )}

                                                    <div className="flex items-center justify-between gap-2 pt-1">
                                                        <span className={`px-2.5 py-1 rounded-full text-xs font-medium ${
                                                            holiday.is_paid 
                                                                ? 'bg-green-50 dark:bg-green-900/30 text-green-700 dark:text-green-300 border border-green-200 dark:border-green-700' 
                                                                : 'bg-amber-50 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-700'
                                                        }`}>
                                                            {holiday.is_paid ? t('Paid') : t('Unpaid')}
                                                        </span>

                                                        <div className="flex gap-1.5">
                                                            <TooltipProvider>
                                                                {auth.user?.permissions?.includes('view-holidays') && (
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button 
                                                                                variant="ghost" 
                                                                                size="sm" 
                                                                                onClick={() => setViewingItem(toHoliday(holiday))} 
                                                                                className="h-7 w-7 p-0 text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300"
                                                                            >
                                                                                <Eye className="h-3.5 w-3.5" />
                                                                            </Button>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent>
                                                                            <p>{t('View')}</p>
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                )}
                                                                {auth?.user?.permissions?.includes('edit-holidays') && (
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="sm"
                                                                                className="h-7 w-7 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300"
                                                                                onClick={() => openEditModal(holiday)}
                                                                            >
                                                                                <Edit className="h-3.5 w-3.5" />
                                                                            </Button>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent>
                                                                            <p>{t('Edit')}</p>
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                )}
                                                                {auth?.user?.permissions?.includes('delete-holidays') && (
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="sm"
                                                                                className="h-7 w-7 p-0 text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300"
                                                                                onClick={() => {
                                                                                    setDeletingHolidayId(holiday.id);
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
                <Create onSuccess={() => setIsCreateModalOpen(false)} />
            </Dialog>

            <Dialog open={isEditModalOpen} onOpenChange={setIsEditModalOpen}>
                {editingHoliday && <EditHoliday holiday={toHoliday(editingHoliday)} onSuccess={() => {
                    setIsEditModalOpen(false);
                    setEditingHoliday(null);
                    toast.success(t('The holiday details are updated successfully.'));
                    router.reload({ preserveState: true });
                }} />}
            </Dialog>

            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View holiday={viewingItem} />}
            </Dialog>

            <ConfirmationDialog
                open={deleteConfirmOpen}
                onOpenChange={setDeleteConfirmOpen}
                title={t('Delete Holiday')}
                message={t('Are you sure you want to delete this holiday?')}
                confirmText={t('Delete')}
                onConfirm={handleDeleteHoliday}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
