import { useTranslation } from 'react-i18next';
import { Card, CardContent } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Calendar } from 'lucide-react';
import { formatDate } from '@/utils/helpers';

interface LeaveData {
    id: number;
    employee_id: number;
    leave_type_id: number;
    start_date: string;
    end_date: string;
    total_days: number;
    reason: string;
    status: string;
    is_half_day: boolean;
    half_day_type: string | null;
    leave_type?: {
        id: number;
        name: string;
    };
}

export default function LeavesTab({ leaves }: { leaves: LeaveData[] }) {
    const { t } = useTranslation();

    const getStatusBadgeColor = (status: string) => {
        const statusColors: Record<string, string> = {
            'approved': 'bg-green-100 text-green-800',
            'pending': 'bg-yellow-100 text-yellow-800',
            'rejected': 'bg-red-100 text-red-800',
            'cancelled': 'bg-gray-100 text-gray-800',
        };
        return statusColors[status?.toLowerCase()] || 'bg-gray-100 text-gray-800';
    };

    return (
        <Card className="shadow-sm border-0">
            <CardContent className="p-6">
                {leaves && leaves.length > 0 ? (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b-2 border-gray-200 bg-gray-50">
                                    <th className="px-4 py-4 text-left font-semibold text-gray-900">{t('Leave Type')}</th>
                                    <th className="px-4 py-4 text-left font-semibold text-gray-900">{t('Start Date')}</th>
                                    <th className="px-4 py-4 text-left font-semibold text-gray-900">{t('End Date')}</th>
                                    <th className="px-4 py-4 text-center font-semibold text-gray-900">{t('Days')}</th>
                                    <th className="px-4 py-4 text-left font-semibold text-gray-900">{t('Reason')}</th>
                                    <th className="px-4 py-4 text-center font-semibold text-gray-900">{t('Status')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {leaves.map((leave: LeaveData) => (
                                    <tr key={leave.id} className="hover:bg-gray-50 transition-colors">
                                        <td className="px-4 py-4 text-gray-900">
                                            {leave.leave_type?.name || '-'}
                                        </td>
                                        <td className="px-4 py-4 text-gray-900">
                                            {formatDate(leave.start_date)}
                                        </td>
                                        <td className="px-4 py-4 text-gray-900">
                                            {formatDate(leave.end_date)}
                                        </td>
                                        <td className="px-4 py-4 text-center text-gray-900">
                                            {leave.is_half_day ? (
                                                <Badge variant="outline">{leave.half_day_type === 'first' ? '0.5' : '0.5'}</Badge>
                                            ) : (
                                                <Badge variant="outline">{leave.total_days}</Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-4 text-gray-900">
                                            <span className="truncate block max-w-xs">{leave.reason || '-'}</span>
                                        </td>
                                        <td className="px-4 py-4 text-center">
                                            <Badge className={`capitalize ${getStatusBadgeColor(leave.status)}`}>
                                                {leave.status || 'pending'}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="flex flex-col items-center justify-center py-12 text-center">
                        <Calendar className="h-10 w-10 text-gray-300 mb-3" />
                        <h4 className="font-medium text-gray-700">{t('No Leave Records Found')}</h4>
                        <p className="text-sm text-gray-500 mt-1">{t('No leave records for this month.')}</p>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
