import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Button } from '@/components/ui/button';
import { CalendarDays, Target, TrendingUp, Clock, DollarSign, ArrowLeft } from "lucide-react";
import { GoalTracking } from './types';
import { formatDate, formatCurrency } from '@/utils/helpers';

interface ViewProps {
    tracking: GoalTracking;
}

export default function View() {
    const { t } = useTranslation();
    const { tracking } = usePage<ViewProps>().props;

    const getStatusColor = (status: string) => {
        switch (status) {
            case 'ahead': return 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300';
            case 'on_track': return 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300';
            case 'behind': return 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300';
            case 'critical': return 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300';
            default: return 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100';
        }
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Goal'), url: route('goal.goals.index') },
                { label: t('Tracking'), url: route('goal.tracking.index') },
                { label: t('View') }
            ]}
            pageTitle={t('Tracking Details')}
            pageSubtitle={tracking.goal?.goal_name}
            pageActions={
                <Button variant="outline" size="sm" onClick={() => router.visit(route('goal.tracking.index'))}>
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('Tracking Details')} />

            <div className="space-y-6">
                {/* Progress Overview & Goal Information */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {/* Progress Overview */}
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base flex items-center gap-2">
                                <TrendingUp className="h-4 w-4" />
                                {t('Progress Overview')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {/* Progress stat row */}
                            <div className="flex items-center justify-between p-3 bg-purple-50 dark:bg-purple-950 rounded-lg">
                                <div className="flex items-center gap-2 min-w-0">
                                    <TrendingUp className="h-5 w-5 text-purple-600 dark:text-purple-400 shrink-0" />
                                    <span className="text-sm text-gray-600 dark:text-gray-400">{t('Progress')}</span>
                                </div>
                                <span className="text-sm font-bold text-purple-600 dark:text-purple-400 shrink-0">{tracking.progress_percentage}%</span>
                            </div>

                            {/* Current Amount stat row */}
                            <div className="flex items-center justify-between p-3 bg-green-50 dark:bg-green-950 rounded-lg">
                                <div className="flex items-center gap-2 min-w-0">
                                    <Target className="h-5 w-5 text-green-600 dark:text-green-400 shrink-0" />
                                    <span className="text-sm text-gray-600 dark:text-gray-400">{t('Current Amount')}</span>
                                </div>
                                <span className="text-sm font-bold text-green-600 dark:text-green-400 shrink-0">{formatCurrency(tracking.current_amount)}</span>
                            </div>

                            {/* Target Amount stat row */}
                            <div className="flex items-center justify-between p-3 bg-blue-50 dark:bg-blue-950 rounded-lg">
                                <div className="flex items-center gap-2 min-w-0">
                                    <DollarSign className="h-5 w-5 text-blue-600 dark:text-blue-400 shrink-0" />
                                    <span className="text-sm text-gray-600 dark:text-gray-400">{t('Target Amount')}</span>
                                </div>
                                <span className="text-sm font-bold text-blue-600 dark:text-blue-400 shrink-0">{formatCurrency(tracking.goal?.target_amount || 0)}</span>
                            </div>

                            {/* Progress bar */}
                            <div className="space-y-2 pt-1">
                                <div className="flex justify-between text-sm">
                                    <span>{t('Progress')}</span>
                                    <span>{tracking.progress_percentage}%</span>
                                </div>
                                <div className="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-3">
                                    <div
                                        className="bg-blue-600 dark:bg-blue-500 h-3 rounded-full transition-all duration-300"
                                        style={{ width: `${Math.min(tracking.progress_percentage, 100)}%` }}
                                    ></div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Goal Information */}
                    {tracking.goal && (
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base flex items-center gap-2">
                                    <CalendarDays className="h-4 w-4" />
                                    {t('Goal Information')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <div className="grid grid-cols-2 gap-4">
                                    <div>
                                        <p className="text-sm font-medium">{t('Goal Name')}</p>
                                        <p className="text-xs text-gray-600 dark:text-gray-400 mb-1">{tracking.goal.goal_name}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium">{t('Goal Type')}</p>
                                        <p className="text-xs text-gray-600 dark:text-gray-400 mb-1 capitalize">{tracking.goal.goal_type?.replace('_', ' ')}</p>
                                    </div>
                                </div>
                                <div className="grid grid-cols-2 gap-4">
                                    <div>
                                        <p className="text-sm font-medium">{t('Start Date')}</p>
                                        <p className="text-xs text-gray-600 dark:text-gray-400 mb-1">{formatDate(tracking.goal.start_date)}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm font-medium ">{t('Target Date')}</p>
                                        <p className="text-xs text-gray-600 dark:text-gray-400 mb-1">{formatDate(tracking.goal.target_date)}</p>
                                    </div>
                                </div>
                                {tracking.goal.goal_description && (
                                    <div>
                                        <p className="text-sm font-medium">{t('Description')}</p>
                                        <p className="text-xs text-gray-600 dark:text-gray-400 mb-1">{tracking.goal.goal_description}</p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    )}
                </div>

                {/* Tracking Details */}
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {/* Financial Details */}
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base flex items-center gap-2">
                                <DollarSign className="h-4 w-4" />
                                {t('Financial Details')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex justify-between items-center py-2 border-b">
                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Previous Amount')}</span>
                                <span className="text-sm font-medium">{formatCurrency(tracking.previous_amount)}</span>
                            </div>
                            <div className="flex justify-between items-center py-2 border-b">
                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Contribution Amount')}</span>
                                <span className="text-sm font-medium text-green-600 dark:text-green-300">{formatCurrency(tracking.contribution_amount)}</span>
                            </div>
                            <div className="flex justify-between items-center py-2 border-b">
                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Current Amount')}</span>
                                <span className="text-sm font-semibold">{formatCurrency(tracking.current_amount)}</span>
                            </div>
                            <div className="flex justify-between items-center py-2">
                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Remaining Amount')}</span>
                                <span className="text-sm font-medium text-blue-600 dark:text-blue-300">
                                    {formatCurrency(Math.max(0, (tracking.goal?.target_amount || 0) - tracking.current_amount))}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Timeline Details */}
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base flex items-center gap-2">
                                <Clock className="h-4 w-4" />
                                {t('Timeline Details')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex justify-between items-center py-2 border-b">
                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Tracking Date')}</span>
                                <span className="text-sm font-medium">{formatDate(tracking.tracking_date)}</span>
                            </div>
                            <div className="flex justify-between items-center py-2 border-b">
                                <span className="text-sm text-gray-600 dark:text-gray-400">{t('Days Remaining')}</span>
                                <span className={`text-sm font-medium ${tracking.days_remaining < 0 ? 'text-red-600 dark:text-red-300' : tracking.days_remaining < 30 ? 'text-yellow-600 dark:text-yellow-300' : 'text-green-600 dark:text-green-300'}`}>
                                    {tracking.days_remaining < 0 ? t('Overdue by {{days}} days', { days: Math.abs(tracking.days_remaining) }) : t('{{days}} days', { days: tracking.days_remaining })}
                                </span>
                            </div>
                            {tracking.projected_completion_date && (
                                <div className="flex justify-between items-center py-2 border-b">
                                    <span className="text-sm text-gray-600 dark:text-gray-400">{t('Projected Completion')}</span>
                                    <span className="text-sm font-medium">{formatDate(tracking.projected_completion_date)}</span>
                                </div>
                            )}
                            <div className="flex justify-between items-center py-2">
                                <span className="text-sm text-gray-600 dark:text-slate-300">{t('Status')}</span>
                                <Badge className={getStatusColor(tracking.on_track_status)}>
                                    {t(tracking.on_track_status.replace('_', ' ').charAt(0).toUpperCase() + tracking.on_track_status.replace('_', ' ').slice(1))}
                                </Badge>
                            </div>
                        </CardContent>
                    </Card>
                </div>


            </div>
        </AuthenticatedLayout>
    );
}