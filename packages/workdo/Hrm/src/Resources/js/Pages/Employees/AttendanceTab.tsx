import { useTranslation } from 'react-i18next';
import { Card, CardContent } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Clock } from 'lucide-react';
import { formatDate } from '@/utils/helpers';

interface AttendanceData {
    id: number;
    employee_id: number;
    date: string;
    clock_in: string | null;
    clock_out: string | null;
    status: string;
    shift_id: number;
    overtime_hours: number;
    shift?: {
        id: number;
        shift_name: string;
    };
}

export default function AttendanceTab({ attendances }: { attendances: AttendanceData[] }) {
    const { t } = useTranslation();

    const formatTime = (timeString: string | null) => {
        if (!timeString) return '-';
        try {
            const date = new Date(`1970-01-01T${timeString}`);
            return date.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
        } catch {
            return timeString;
        }
    };

    return (
        <Card className="shadow-sm border-0">
            <CardContent className="p-6">
                {attendances && attendances.length > 0 ? (
                    <div className={`overflow-x-auto ${
                        attendances.length > 10 ? 'max-h-[500px] overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100' : ''
                    }`}>
                        <table className="w-full text-sm">
                            <thead className="sticky top-0 bg-gray-50 dark:bg-slate-700 z-10">
                                <tr className="border-b-2 border-gray-200 dark:border-slate-600">
                                    <th className="px-4 py-4 text-left font-semibold text-gray-900 dark:text-gray-200">{t('Date')}</th>
                                    <th className="px-4 py-4 text-left font-semibold text-gray-900 dark:text-gray-200">{t('Clock In')}</th>
                                    <th className="px-4 py-4 text-left font-semibold text-gray-900 dark:text-gray-200">{t('Clock Out')}</th>
                                    <th className="px-4 py-4 text-center font-semibold text-gray-900 dark:text-gray-200">{t('Overtime Hours')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-slate-700">
                                {attendances.map((attendance: AttendanceData) => (
                                    <tr key={attendance.id} className="hover:bg-gray-50 dark:hover:bg-slate-600 transition-colors">
                                        <td className="px-4 py-4 text-gray-900 dark:text-gray-100">
                                            {formatDate(attendance.date)}
                                        </td>
                                        <td className="px-4 py-4 text-gray-900 dark:text-gray-100">
                                            {formatTime(attendance.clock_in)}
                                        </td>
                                        <td className="px-4 py-4 text-gray-900 dark:text-gray-100">
                                            {formatTime(attendance.clock_out)}
                                        </td>
                                        <td className="px-4 py-4 text-center text-gray-900 dark:text-gray-100">
                                            {attendance.overtime_hours && parseFloat(attendance.overtime_hours) > 0 ? (
                                                <Badge variant="outline">{parseFloat(attendance.overtime_hours).toFixed(2)} hrs</Badge>
                                            ) : (
                                                '-'
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="flex flex-col items-center justify-center py-12 text-center">
                        <Clock className="h-10 w-10 text-gray-300 mb-3" />
                        <h4 className="font-medium text-gray-700">{t('No Attendance Records Found')}</h4>
                        <p className="text-sm text-gray-500 mt-1">{t('No attendance records for this month.')}</p>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
