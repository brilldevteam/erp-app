import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { ArrowRight, User, Building, Users, Calendar, FileText, Download } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Promotion } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';

const getStatusBadge = (status: string) => {
    const statusColors = {
        pending: 'bg-yellow-100 dark:bg-yellow-900/30 text-yellow-800 dark:text-yellow-400',
        approved: 'bg-green-100 dark:bg-green-900/30 text-green-800 dark:text-green-400',
        rejected: 'bg-red-100 dark:bg-red-900/30 text-red-800 dark:text-red-400'
    };
    return statusColors[status as keyof typeof statusColors] || statusColors.pending;
};

interface ViewProps {
    promotion: Promotion;
}

export default function View({ promotion }: ViewProps) {
    const { t } = useTranslation();

    return (
        <DialogContent className="max-w-4xl max-h-[90vh] overflow-y-auto">
            <DialogHeader className="pb-4 border-b border-gray-200 dark:border-gray-700">
                <div className="flex items-center gap-3">
                    <div>
                        <DialogTitle className="text-xl font-semibold">{t('Promotions Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto flex-1 p-6 space-y-2">
                

                {/* Promotion Timeline */}
                <div className="bg-gradient-to-r from-purple-50 dark:from-purple-900/20 to-blue-50 dark:to-blue-900/20 p-6 rounded-lg border border-purple-100 dark:border-purple-800">
                    <h4 className="font-semibold mb-6 text-center text-xl text-gray-800 dark:text-gray-100">{t('Career Progression')} ({promotion.employee?.name})</h4>
                    <div className="relative">
                        {/* Timeline Line */}
                        <div className="absolute left-1/2 top-8 bottom-8 w-0.5 bg-gradient-to-b from-purple-400 dark:from-purple-500 to-blue-400 dark:to-blue-500 transform -translate-x-1/2"></div>
                        
                        {/* Previous Position */}
                        <div className="flex items-center mb-8">
                            <div className="w-1/2 pr-8 text-right">
                                <div className="bg-white dark:bg-slate-800 p-4 rounded-lg shadow-md dark:shadow-lg border-l-4 border-red-400 dark:border-red-600">
                                    <h5 className="font-semibold text-red-700 dark:text-red-400 mb-2">{t('Previous Position')}</h5>
                                    <div className="space-y-1 text-sm text-gray-600 dark:text-gray-400">
                                        <p>{promotion.previous_designation?.designation_name || '-'}</p>
                                        <p>{promotion.previous_department?.department_name || '-'}</p>
                                        <p>{promotion.previous_branch?.branch_name || '-'}</p>
                                    </div>
                                </div>
                            </div>
                            <div className="w-8 h-8 bg-red-400 dark:bg-red-600 rounded-full flex items-center justify-center z-10">
                                <Building className="h-4 w-4 text-white" />
                            </div>
                            <div className="w-1/2 pl-8"></div>
                        </div>
                        
                        {/* Current Position (TO Position) */}
                        <div className="flex items-center">
                            <div className="w-1/2 pr-8"></div>
                            <div className="w-8 h-8 bg-green-400 dark:bg-green-600 rounded-full flex items-center justify-center z-10">
                                <Building className="h-4 w-4 text-white" />
                            </div>
                            <div className="w-1/2 pl-8">
                                <div className="bg-white dark:bg-slate-800 p-4 rounded-lg shadow-md dark:shadow-lg border-l-4 border-green-400 dark:border-green-600">
                                    <h5 className="font-semibold text-green-700 dark:text-green-400 mb-2">{t('TO Position')}</h5>
                                    <div className="space-y-1 text-sm text-gray-600 dark:text-gray-400">
                                        <p>{promotion.current_designation?.designation_name || '-'}</p>
                                        <p>{promotion.current_department?.department_name || '-'}</p>
                                        <p>{promotion.current_branch?.branch_name || '-'}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Additional Details */}
                <div className="bg-white dark:bg-slate-800 p-6 rounded-lg border border-gray-200 dark:border-gray-700">
                    <h4 className="font-semibold mb-4 text-gray-800 dark:text-gray-100 flex items-center justify-between">
                        {t('Promotion Details')}
                        <span className={`px-2 py-1 rounded-full text-xs font-medium ${getStatusBadge(promotion.status || 'pending')}`}>
                            {t(promotion.status?.charAt(0).toUpperCase() + promotion.status?.slice(1) || 'Pending')}
                        </span>
                    </h4>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div className="space-y-4">
                            <div className="flex items-center gap-3 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-lg border border-blue-100 dark:border-blue-800">
                                <Calendar className="h-5 w-5 text-blue-600 dark:text-blue-400" />
                                <div>
                                    <p className="text-sm font-medium text-gray-600 dark:text-gray-400">{t('Effective Date')}</p>
                                    <p className="font-semibold text-gray-800 dark:text-gray-100">{promotion.effective_date ? formatDate(promotion.effective_date) : '-'}</p>
                                </div>
                            </div>
                        </div>

                        {/* Employee Info */}
                        {promotion.approved_by && (
                            <div className="space-y-4">
                                <div className="flex items-center gap-3 p-3 bg-green-50 dark:bg-green-900/20 rounded-lg border border-green-100 dark:border-green-800">
                                    <User className="h-5 w-5 text-green-600 dark:text-green-400" />
                                    <div>
                                        <p className="text-sm font-medium text-gray-600 dark:text-gray-400">{t('Approved By')}</p>
                                        <p className="font-semibold text-gray-800 dark:text-gray-100">{promotion.approved_by.name}</p>
                                    </div>
                                </div>
                            </div>
                        )}

                        <div className="space-y-4">
                            {promotion.document && (
                                <div className="flex items-center gap-3 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-lg border border-blue-100 dark:border-blue-800">
                                    <FileText className="h-5 w-5 text-blue-600 dark:text-blue-400" />
                                    <div className="flex-1">
                                        <p className="text-sm font-medium text-gray-600 dark:text-gray-400">{t('Document')}</p>
                                        <p className="font-semibold text-gray-800 dark:text-gray-100">{t('Promotion Document')}</p>
                                    </div>
                                    <Button 
                                        variant="outline" 
                                        size="sm"
                                        asChild
                                        className="text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 border-blue-200 dark:border-blue-700 h-8"
                                    >
                                        <a href={getImagePath(promotion.document)} download>
                                            <Download className="h-4 w-4" />
                                        </a>
                                    </Button>  
                                </div>
                            )}
                        </div>
                    </div>
                    
                    {promotion.reason && (
                        <div className="mt-4 p-4 bg-gray-50 dark:bg-gray-900/30 rounded-lg border border-gray-200 dark:border-gray-700">
                            <p className="text-sm font-medium text-gray-600 dark:text-gray-400 mb-2">{t('Reason for Promotion')}</p>
                            <p className="text-gray-800 dark:text-gray-200">{promotion.reason}</p>
                        </div>
                    )}
                </div>
            </div>
        </DialogContent>
    );
}