import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { History } from 'lucide-react';
import { SuggestionStatusHistory } from './types';

interface ViewProps {
    suggestionstatushistory: SuggestionStatusHistory;
}

export default function View({ suggestionstatushistory }: ViewProps) {
    const { t } = useTranslation();

    const getStatusBadge = (status: string) => {
        const statusConfig = {
            'new': { label: 'New', color: 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300' },
            'under_review': { label: 'Under Review', color: 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300' },
            'accepted': { label: 'Accepted', color: 'bg-purple-100 dark:bg-purple-950/40 text-purple-800 dark:text-purple-300' },
            'rejected': { label: 'Rejected', color: 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300' },
            'complete': { label: 'Complete', color: 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' }
        };

        const config = statusConfig[status as keyof typeof statusConfig];
        return (
            <span className={`px-2 py-1 rounded-full text-sm font-medium ${config?.color || 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-gray-200'}`}>
                {t(config?.label || status || '-')}
            </span>
        );
    };

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader className="pb-4 border-b">
                <div className="flex items-center gap-3">
                    <div>
                        <DialogTitle className="text-xl font-semibold">{t('Status History Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto flex-1 p-4 space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Suggestion')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-white/5 p-2 rounded">
                            {suggestionstatushistory.suggestion?.title || '-'}
                        </p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Changed By')}</label>
                        <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-white/5 p-2 rounded">
                            {suggestionstatushistory.user?.name || '-'}
                        </p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Old Status')}</label>
                        <div className="p-2 rounded">
                            {suggestionstatushistory.old_status ?
                                getStatusBadge(suggestionstatushistory.old_status.toString()) :
                                <span className="text-gray-500 dark:text-gray-400 text-sm">{t('Initial Status')}</span>
                            }
                        </div>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('New Status')}</label>
                        <div className="p-2 rounded">
                            {getStatusBadge(suggestionstatushistory.new_status.toString())}
                        </div>
                    </div>
                </div>

                <div className="space-y-2">
                    <label className="text-sm font-medium text-gray-700 dark:text-gray-300">{t('Response')}</label>
                    <p className="text-sm text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-white/5 p-2 rounded">
                        {suggestionstatushistory.comment || '-'}
                    </p>
                </div>
            </div>
        </DialogContent>
    );
}