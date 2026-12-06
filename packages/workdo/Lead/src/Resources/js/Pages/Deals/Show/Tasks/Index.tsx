import { useState } from 'react';
import { usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { DataTable } from '@/components/ui/data-table';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { CheckSquare, Edit, Trash2, Check } from 'lucide-react';
import NoRecordsFound from '@/components/no-records-found';
import { formatDate, formatTime } from '@/utils/helpers';
import { Deal } from '../../types';
import { DealTask } from './types';
import TaskForm from './TaskForm';

interface TasksProps {
    deal: Deal;
    onRegisterAddHandler?: (handler: () => void) => void;
    onDealUpdate?: (deal: Deal) => void;
}

export default function Index({ deal }: TasksProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    const [editingTask, setEditingTask] = useState<DealTask | null>(null);
    const [completingTaskId, setCompletingTaskId] = useState<number | null>(null);

    const handleCompleteTask = (taskId: number) => {
        setCompletingTaskId(taskId);
        router.patch(route('deal.tasks.complete', taskId), {}, {
            onSuccess: () => setCompletingTaskId(null),
        });
    };

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'deal.tasks.destroy',
        defaultMessage: t('Are you sure you want to delete this task?'),
    });

    const getPriorityClass = (priority: string) => {
        switch (priority) {
            case 'Low': return 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300';
            case 'Medium': return 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300';
            case 'High': return 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300';
            default: return 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100';
        }
    };

    const getStatusClass = (status: string) => {
        switch (status) {
            case 'On Going': return 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300';
            case 'Complete': return 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300';
            default: return 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100';
        }
    };

    const columns = [
        { key: 'name', header: t('Name') },
        {
            key: 'date',
            header: t('Date'),
            render: (value: string, task: any) => {
                if (!value) return '-';
                const taskDate = new Date(value);
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                taskDate.setHours(0, 0, 0, 0);
                const isExpired = taskDate < today && task.status !== 'Complete';
                return (
                    <span className={isExpired ? 'text-red-600 dark:text-red-300 font-medium' : ''}>
                        {formatDate(value)}
                    </span>
                );
            },
        },
        {
            key: 'time',
            header: t('Time'),
            render: (value: string) => value ? formatTime(value) : '-',
        },
        {
            key: 'priority',
            header: t('Priority'),
            render: (value: string) => (
                <span className={`px-2 py-1 rounded-full text-sm ${getPriorityClass(value)}`}>
                    {t(value)}
                </span>
            ),
        },
        {
            key: 'status',
            header: t('Status'),
            render: (value: string) => (
                <span className={`px-2 py-1 rounded-full text-sm ${getStatusClass(value)}`}>
                    {t(value)}
                </span>
            ),
        },
        ...(auth?.user?.permissions?.some((p: string) => ['edit-deal-tasks', 'delete-deal-tasks'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, task: DealTask) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        {auth?.user?.permissions?.includes('edit-deal-tasks') && task.status !== 'Complete' && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => handleCompleteTask(task.id)} disabled={completingTaskId === task.id} className="h-8 w-8 p-0 text-green-600 hover:text-green-700">
                                        <Check className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Complete')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {auth?.user?.permissions?.includes('edit-deal-tasks') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => setEditingTask(task)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                        <Edit className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {auth?.user?.permissions?.includes('delete-deal-tasks') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(task.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                            </Tooltip>
                        )}
                    </TooltipProvider>
                </div>
            ),
        }] : []),
    ];

    const handleFormSuccess = () => {
        setEditingTask(null);
    };

    const canCreate = auth?.user?.permissions?.includes('create-deal-tasks');
    const canEdit = auth?.user?.permissions?.includes('edit-deal-tasks');
    const showSideForm = canCreate || (canEdit && editingTask);

    return (
        <>
            <div className="flex flex-col 2xl:flex-row gap-4 2xl:gap-6 h-full">
                {/* Tasks List */}
                <div className="flex-1 flex flex-col min-w-0">
                    <div className="mb-6">
                        <h3 className="text-lg font-medium text-gray-900 dark:text-gray-100">{t('Tasks')}</h3>
                    </div>
                    <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                        <CardContent className="p-0 flex-1 flex flex-col dark:bg-black">
                            <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900 max-h-[75vh] w-full">
                                <div className="overflow-x-auto w-full">
                                    <div className="min-w-[600px]">
                                        <DataTable
                                            data={deal.tasks || []}
                                            columns={columns}
                                            className="rounded-none"
                                            emptyState={
                                                <NoRecordsFound
                                                    icon={CheckSquare}
                                                    title={t('No Tasks found')}
                                                    description={t('Get started by creating your first Task.')}
                                                    createPermission="create-deal-tasks"
                                                    onCreateClick={() => {}}
                                                    createButtonText={t('Create Task')}
                                                    className="h-auto"
                                                />
                                            }
                                        />
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Side Form - Always Visible */}
                {showSideForm && (
                    <div className="w-full 2xl:w-96 flex flex-col 2xl:pt-12">
                        <Card className="shadow-sm flex-1 flex flex-col dark:bg-black dark:border-gray-800">
                            <CardContent className="p-4 sm:p-6 overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900 flex flex-col dark:bg-black">
                                <h3 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-6">
                                    {editingTask ? t('Edit Task') : t('Create Task')}
                                </h3>
                                <TaskForm
                                    key={editingTask ? `edit-${editingTask.id}` : 'create'}
                                    dealId={deal.id}
                                    editingTask={editingTask}
                                    onSuccess={handleFormSuccess}
                                    onCancelEdit={() => setEditingTask(null)}
                                />
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Task')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </>
    );
}
