import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { Calendar } from 'lucide-react';
import { Event } from './types';
import { formatDate, formatTime } from '@/utils/helpers';

interface ViewProps {
    event: Event;
}

export default function View({ event }: ViewProps) {
    const { t } = useTranslation();

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto dark:bg-slate-900 dark:border-zinc-700">
            <DialogHeader className="pb-4 border-b dark:border-zinc-700">
                <div className="flex items-center gap-3">
                    <div>
                        <DialogTitle className="text-xl font-semibold dark:text-gray-100">{t('Event Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto flex-1 p-4 space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Title')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{event.title || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Event Type')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{event.event_type?.event_type || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Start Date')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{event.start_date ? formatDate(event.start_date) : '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('End Date')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{event.end_date ? formatDate(event.end_date) : '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Start Time')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{event.start_time ? formatTime(event.start_time) : '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('End Time')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{event.end_time ? formatTime(event.end_time) : '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Location')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{event.location || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Approved By')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-slate-800 p-2 rounded">{event.approved_by?.name || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Status')}</label>
                        <div className="p-1 rounded">
                            <span className={`px-2 py-1 rounded-full text-sm ${
                                event.status === 'pending' ? 'bg-yellow-100 dark:bg-yellow-900/30 text-yellow-800 dark:text-yellow-300' :
                                event.status === 'approved' ? 'bg-green-100 dark:bg-green-900/30 text-green-800 dark:text-green-300' :
                                event.status === 'reject' ? 'bg-red-100 dark:bg-red-900/30 text-red-800 dark:text-red-300' :
                                'bg-gray-100 dark:bg-slate-700 text-gray-800 dark:text-gray-200'
                            }`}>
                                {event.status ? event.status.charAt(0).toUpperCase() + event.status.slice(1) : '-'}
                            </span>
                        </div>
                    </div>
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Departments')}</label>
                    <div className="p-1 rounded">
                        {event.departments && event.departments.length > 0 ? (
                            <div className="flex flex-wrap gap-2">
                                {event.departments.map((dept: any) => (
                                    <span key={dept.id} className="px-2 py-1 bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100 rounded text-xs font-medium">
                                        {dept.department_name}{dept.branch?.branch_name ? ` (${dept.branch.branch_name})` : ''}
                                    </span>
                                ))}
                            </div>
                        ) : (
                            <span className="text-sm text-gray-900 dark:text-slate-100">-</span>
                        )}
                    </div>
                </div>

                {event.description && (
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Description')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{event.description}</p>
                    </div>
                )}
            </div>
        </DialogContent>
    );
}