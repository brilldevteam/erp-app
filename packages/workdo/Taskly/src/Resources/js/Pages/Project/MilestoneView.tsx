import { useState, useEffect, useCallback } from 'react';
import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { usePage } from '@inertiajs/react';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { toast } from 'sonner';
import axios from 'axios';

interface MilestoneViewProps {
    milestone: { id: number };
    onClose?: () => void;
}

export default function MilestoneView({ milestone, onClose }: MilestoneViewProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    const [milestoneData, setMilestoneData] = useState<any>(null);
    const [loading, setLoading] = useState(true);

    const fetchMilestoneData = useCallback(async () => {
        try {
            const response = await axios.get(route('project.milestones.show', milestone.id));
            setMilestoneData(response.data.milestone);
        } catch (error) {
            toast.error(t('Failed to load milestone data'));
        } finally {
            setLoading(false);
        }
    }, [milestone.id]);

    useEffect(() => {
        fetchMilestoneData();
    }, [fetchMilestoneData]);

    if (loading) {
        return (
            <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{t('Milestone Details')}</DialogTitle>
                </DialogHeader>
                <div className="flex items-center justify-center py-8">
                    <p className="text-sm text-gray-500">{t('Loading milestone details...')}</p>
                </div>
            </DialogContent>
        );
    }

    if (!milestoneData) return null;

    const getStatusColor = (status: string) => {
        return status === 'Complete' ? 'bg-green-100 text-green-800' :
               status === 'Ongoing' ? 'bg-yellow-100 text-yellow-800' :
               'bg-red-100 text-red-800';
    };

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>{t('Milestone Details')}</DialogTitle>
            </DialogHeader>

            <div className="space-y-6">
                {/* Title */}
                <div>
                    <h3 className="text-lg font-semibold text-gray-900 dark:text-gray-100">{milestoneData.title}</h3>
                </div>

                {/* Details Grid */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <p className="text-sm font-medium text-gray-600 dark:text-gray-400 mb-2">{t('Project')}</p>
                        <p className="text-sm text-gray-900 dark:text-gray-100">{milestoneData.project?.name || '-'}</p>
                    </div>

                    <div>
                        <p className="text-sm font-medium text-gray-600 dark:text-gray-400 mb-2">{t('Cost')}</p>
                        <p className="text-sm text-gray-900 dark:text-gray-100">{milestoneData.cost ? formatCurrency(milestoneData.cost) : '-'}</p>
                    </div>

                    <div>
                        <p className="text-sm font-medium text-gray-600 dark:text-gray-400 mb-2">{t('Start Date')}</p>
                        <p className="text-sm text-gray-900 dark:text-gray-100">{milestoneData.start_date ? formatDate(milestoneData.start_date) : '-'}</p>
                    </div>

                    <div>
                        <p className="text-sm font-medium text-gray-600 dark:text-gray-400 mb-2">{t('End Date')}</p>
                        <p className="text-sm text-gray-900 dark:text-gray-100">{milestoneData.end_date ? formatDate(milestoneData.end_date) : '-'}</p>
                    </div>
                </div>

                {/* Status and Progress */}
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <p className="text-sm font-medium text-gray-600 dark:text-gray-400 mb-2">{t('Status')}</p>
                        {milestoneData.status ? (
                            <span className={`px-2 py-1 rounded-full text-sm ${getStatusColor(milestoneData.status)}`}>
                                {t(milestoneData.status)}
                            </span>
                        ) : (
                            <p className="text-sm text-gray-500 dark:text-gray-400">-</p>
                        )}
                    </div>

                    <div>
                        <p className="text-sm font-medium text-gray-600 dark:text-gray-400 mb-2">{t('Progress')}</p>
                        <div className="flex items-center gap-3">
                            <div className="flex-1 bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                <div
                                    className="bg-blue-600 h-2 rounded-full transition-all"
                                    style={{ width: `${milestoneData.progress || 0}%` }}
                                />
                            </div>
                            <span className="text-sm font-medium text-gray-900 dark:text-gray-100 min-w-12">{milestoneData.progress || 0}%</span>
                        </div>
                    </div>
                </div>

                {/* Description */}
                {milestoneData.description && (
                    <div>
                        <p className="text-sm font-medium text-gray-600 dark:text-gray-400 mb-2">{t('Description')}</p>
                        <p className="text-sm text-gray-600 dark:text-gray-300 bg-gray-50 dark:bg-gray-800 p-3 rounded-md">{milestoneData.description}</p>
                    </div>
                )}
            </div>
        </DialogContent>
    );
}
