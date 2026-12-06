import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Clock as ClockIcon } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import Create from './Create';
import EditShift from './Edit';
import NoRecordsFound from '@/components/no-records-found';
import { Shift, ShiftsIndexProps, ShiftModalState } from './types';
import { formatTime, getImagePath } from '@/utils/helpers';

export default function Index() {
    const { t } = useTranslation();
    const { shifts, auth, users } = usePage<ShiftsIndexProps>().props;

    const [modalState, setModalState] = useState<ShiftModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'hrm.shifts.destroy',
        defaultMessage: t('Are you sure you want to delete this shift?')
    });

    const calculateBreakDuration = (breakStart: string | undefined, breakEnd: string | undefined) => {
        if (!breakStart || !breakEnd) return null;
        const [startHour, startMin] = breakStart.split(':').map(Number);
        const [endHour, endMin] = breakEnd.split(':').map(Number);
        const startTotal = startHour * 60 + startMin;
        const endTotal = endHour * 60 + endMin;
        const diffMinutes = endTotal - startTotal;
        if (diffMinutes <= 0) return null;
        const hours = Math.floor(diffMinutes / 60);
        const mins = diffMinutes % 60;
        return { hours, mins, totalMinutes: diffMinutes };
    };

    const calculateWorkDuration = (workStart: string, workEnd: string, breakMinutes: number = 0) => {
        if (!workStart || !workEnd) return '';
        const [startHour, startMin] = workStart.split(':').map(Number);
        const [endHour, endMin] = workEnd.split(':').map(Number);
        let startTotal = startHour * 60 + startMin;
        let endTotal = endHour * 60 + endMin;
        if (endTotal < startTotal) endTotal += 24 * 60;
        let diffMinutes = endTotal - startTotal;
        diffMinutes -= breakMinutes;
        const hours = Math.floor(diffMinutes / 60);
        const mins = diffMinutes % 60;
        return `${String(hours).padStart(2, '0')}h ${String(mins).padStart(2, '0')}m`;
    };

    const calculateTimelinePositions = (startTime: string, endTime: string, breakStartTime: string | undefined, breakEndTime: string | undefined) => {
        const [startHour, startMin] = startTime.split(':').map(Number);
        const [endHour, endMin] = endTime.split(':').map(Number);
        
        let startTotal = startHour * 60 + startMin;
        let endTotal = endHour * 60 + endMin;
        
        if (endTotal < startTotal) endTotal += 24 * 60;
        
        const totalMinutes = endTotal - startTotal;
        
        let breakStart = 0, breakEnd = 0;
        if (breakStartTime && breakEndTime) {
            const [breakStartHour, breakStartMin] = breakStartTime.split(':').map(Number);
            const [breakEndHour, breakEndMin] = breakEndTime.split(':').map(Number);
            
            let breakStartTotal = breakStartHour * 60 + breakStartMin;
            let breakEndTotal = breakEndHour * 60 + breakEndMin;
            
            if (breakEndTotal < breakStartTotal) breakEndTotal += 24 * 60;
            
            breakStart = Math.max(0, ((breakStartTotal - startTotal) / totalMinutes) * 100);
            breakEnd = Math.min(100, ((breakEndTotal - startTotal) / totalMinutes) * 100);
        }
        
        return { breakStart, breakEnd };
    };

    const openModal = (mode: 'add' | 'edit', data: Shift | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const ShiftCard = ({ shift }: { shift: Shift }) => {
        const breakData = calculateBreakDuration(shift.break_start_time, shift.break_end_time);
        const breakMinutes = breakData?.totalMinutes || 0;
        const workDuration = calculateWorkDuration(shift.start_time, shift.end_time, breakMinutes);
        const { breakStart, breakEnd } = calculateTimelinePositions(shift.start_time, shift.end_time, shift.break_start_time, shift.break_end_time);
        
        const [startHour, startMin] = shift.start_time.split(':').map(Number);
        const [endHour, endMin] = shift.end_time.split(':').map(Number);
        let startTotal = startHour * 60 + startMin;
        let endTotal = endHour * 60 + endMin;
        if (endTotal < startTotal) endTotal += 24 * 60;
        const totalMinutes = endTotal - startTotal;
        const totalHours = Math.floor(totalMinutes / 60);
        const totalMins = totalMinutes % 60;
        const totalDuration = `${String(totalHours).padStart(2, '0')}h ${String(totalMins).padStart(2, '0')}m`;
        
        const breakDisplay = breakData ? `${String(breakData.hours).padStart(2, '0')}h ${String(breakData.mins).padStart(2, '0')}m` : '00h 00m';
        
        return (
            <Card className="shadow-sm h-full">
                <CardContent className="p-6">
                    <div className="flex items-start justify-between mb-4">
                        <div>
                            <h3 className="font-semibold text-base text-gray-900">{shift.shift_name}</h3>
                            <p className="text-xs text-gray-500 mt-1 flex items-center gap-1">
                                <span>👤</span> {shift.employees_count} {shift.employees_count === 1 ? 'Employee' : 'Employees'}
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <TooltipProvider>
                                {auth.user?.permissions?.includes('edit-shifts') && (
                                    <Tooltip delayDuration={0}>
                                        <TooltipTrigger asChild>
                                            <Button variant="ghost" size="sm" onClick={() => openModal('edit', shift)} className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700">
                                                <EditIcon className="h-4 w-4" />
                                            </Button>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            <p>{t('Edit')}</p>
                                        </TooltipContent>
                                    </Tooltip>
                                )}
                                {auth.user?.permissions?.includes('delete-shifts') && (
                                    <Tooltip delayDuration={0}>
                                        <TooltipTrigger asChild>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => openDeleteDialog(shift.id)}
                                                className="h-8 w-8 p-0 text-red-400 hover:text-red-600"
                                            >
                                                <Trash2 className="h-4 w-4" />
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

                    <div className="grid grid-cols-3 gap-4 mb-6">
                        <div className="flex items-start gap-3">
                            <div className="flex-shrink-0 w-10 h-10 rounded-lg bg-gray-100 flex items-center justify-center">
                                <ClockIcon className="w-5 h-5 text-gray-600" />
                            </div>
                            <div>
                                <p className="text-xs text-gray-600 font-medium mb-1">{t('Working Time')}</p>
                                <p className="text-sm font-semibold text-green-600">{workDuration}</p>
                                <p className="text-xs text-gray-500 mt-1">{formatTime(shift.start_time)} - {formatTime(shift.end_time)}</p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3">
                            <div className="flex-shrink-0 w-10 h-10 rounded-lg bg-yellow-100 flex items-center justify-center">
                                <span className="text-lg">☕</span>
                            </div>
                            <div>
                                <p className="text-xs text-gray-600 font-medium mb-1">{t('Break Time')}</p>
                                <p className="text-sm font-semibold text-yellow-600">{breakDisplay}</p>
                                {breakData && (
                                    <p className="text-xs text-gray-500 mt-1">{formatTime(shift.break_start_time)} - {formatTime(shift.break_end_time)}</p>
                                )}
                            </div>
                        </div>

                        <div className="flex items-start gap-3">
                            <div className="flex-shrink-0 w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center">
                                <ClockIcon className="w-5 h-5 text-blue-600" />
                            </div>
                            <div>
                                <p className="text-xs text-gray-600 font-medium mb-1">{t('Total Time')}</p>
                                <p className="text-sm font-semibold text-blue-600">{totalDuration}</p>
                            </div>
                        </div>
                    </div>

                    <div className="flex items-center justify-between gap-3">
                        <span className="text-xs text-gray-500 font-medium min-w-fit">{formatTime(shift.start_time)}</span>
                        <div className="flex-1 relative h-3 bg-gray-200 rounded-full overflow-hidden">
                            <div className="absolute h-full w-full bg-green-500 rounded-full"></div>
                            {breakData && (
                                <div 
                                    className="absolute h-full bg-yellow-400 rounded-full"
                                    style={{
                                        left: `${breakStart}%`,
                                        width: `${breakEnd - breakStart}%`
                                    }}
                                ></div>
                            )}
                        </div>
                        <span className="text-xs text-gray-500 font-medium min-w-fit">{formatTime(shift.end_time)}</span>
                    </div>

                    {shift.employees && shift.employees.length > 0 && (
                        <div className="mt-3 pt-3 border-t border-gray-200">
                            <div className="flex flex-wrap gap-2">
                                {shift.employees.map((employee) => (
                                    <TooltipProvider key={employee.id}>
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <div className="h-10 w-10 rounded-full border-2 border-gray-300 overflow-hidden bg-gray-100 flex items-center justify-center">
                                                    {employee.user?.avatar ? (
                                                        <img
                                                            src={getImagePath(employee.user.avatar)}
                                                            alt={employee.user.name}
                                                            className="h-full w-full object-cover"
                                                        />
                                                    ) : (
                                                        <div className="h-full w-full bg-gradient-to-br from-blue-400 to-blue-600 flex items-center justify-center">
                                                            <span className="text-xs font-bold text-white">{employee.user?.name?.charAt(0)}</span>
                                                        </div>
                                                    )}
                                                </div>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <div className="text-sm">
                                                    <p className="font-semibold">{employee.user?.name}</p>
                                                    {employee.designation && <p className="text-xs text-gray-300">{employee.designation.designation_name}</p>}
                                                </div>
                                            </TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                ))}
                            </div>
                        </div>
                    )}
                </CardContent>
            </Card>
        );
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('HRM'), url: route('hrm.index') },
                { label: t('Attendance'), url: route('hrm.attendances.index') },
                { label: t('Shifts') }
            ]}
            pageTitle={t('Manage Shifts')}
            pageActions={
                <TooltipProvider>
                    {auth.user?.permissions?.includes('create-shifts') && (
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
                </TooltipProvider>
            }
        >
            <Head title={t('Shifts')} />

            {shifts?.data && shifts.data.length > 0 ? (
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {shifts.data.map((shift) => (
                        <ShiftCard key={shift.id} shift={shift} />
                    ))}
                </div>
            ) : (
                <Card className="shadow-sm">
                    <CardContent className="p-6">
                        <NoRecordsFound
                            icon={ClockIcon}
                            title={t('No Shifts found')}
                            description={t('Get started by creating your first Shift.')}
                            hasFilters={false}
                            createPermission="create-shifts"
                            onCreateClick={() => openModal('add')}
                            createButtonText={t('Create Shift')}
                            className="h-auto"
                        />
                    </CardContent>
                </Card>
            )}

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditShift
                        shift={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Shift')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
