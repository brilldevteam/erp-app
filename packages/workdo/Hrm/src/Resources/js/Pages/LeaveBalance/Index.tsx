import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { getImagePath } from '@/utils/helpers';
import { User as UserIcon } from "lucide-react";

interface LeaveBalanceData {
    employee_id: number;
    employee_name: string;
    user?: {
        name: string;
        avatar?: string;
    };
    leave_types: {
        leave_type_name: string;
        leave_type_color: string;
        total_days: number;
        used_days: number;
        available_days: number;
    }[];
}

interface LeaveBalanceIndexProps {
    leaveBalances: LeaveBalanceData[];
}

export default function Index() {
    const { t } = useTranslation();
    const { leaveBalances } = usePage<LeaveBalanceIndexProps>().props;

    useFlashMessages();

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('HRM'), url: route('hrm.index') },
                { label: t('Leave Management') },
                { label: t('Leave Balance') }
            ]}
            pageTitle={t('Leave Balance')}
        >
            <Head title={t('Leave Balance')} />

            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 xl:gap-5">
                {leaveBalances?.map((employee) => (
                    <Card
                        key={employee.employee_id}
                        className="min-w-0 overflow-hidden hover:shadow-md transition-shadow"
                    >
                        <CardHeader className="pb-3">
                            <div className="flex items-center gap-3 min-w-0">
                                <div className="w-10 h-10 rounded-lg overflow-hidden bg-gray-100 border flex-shrink-0">
                                    {employee.user?.avatar ? (
                                        <img
                                            src={getImagePath(employee.user.avatar)}
                                            alt={employee.user?.name}
                                            className="w-full h-full object-cover"
                                        />
                                    ) : (
                                        <div className="w-full h-full flex items-center justify-center">
                                            <UserIcon className="w-5 h-5 text-gray-400" />
                                        </div>
                                    )}
                                </div>

                                <div className="min-w-0 flex-1">
                                    <h3 className="font-semibold text-lg truncate">
                                        {employee.employee_name}
                                    </h3>
                                </div>
                            </div>
                        </CardHeader>

                        <CardContent className="space-y-2 min-w-0">
                            {/* Table Header */}
                            <div className="grid grid-cols-[minmax(0,1fr)_48px_48px_64px] items-center gap-1 px-2 py-2 border-b border-gray-200 dark:border-zinc-700">
                                <div className="min-w-0">
                                    <span className="font-medium text-sm text-muted-foreground dark:text-gray-400">
                                        {t('Leave Type')}
                                    </span>
                                </div>

                                <span className="text-center text-xs font-medium text-muted-foreground dark:text-gray-400">
                                    {t('Total')}
                                </span>

                                <span className="text-center text-xs font-medium text-muted-foreground dark:text-gray-400">
                                    {t('Used')}
                                </span>

                                <span className="text-center text-xs font-medium text-muted-foreground dark:text-gray-400">
                                    {t('Available')}
                                </span>
                            </div>

                            {/* Leave Type Rows */}
                            {employee.leave_types.map((leaveType, index) => (
                                <div
                                    key={index}
                                    className="grid grid-cols-[minmax(0,1fr)_48px_48px_64px] items-center gap-1 px-2 py-2 bg-gray-50 dark:bg-slate-700 rounded-lg"
                                >
                                    <div className="min-w-0">
                                        <span
                                            className="font-medium text-sm block truncate dark:text-gray-100"
                                            title={leaveType.leave_type_name}
                                        >
                                            {leaveType.leave_type_name}
                                        </span>
                                    </div>

                                    <span className="text-center text-xs font-medium text-gray-800 dark:text-gray-100">
                                        {leaveType.total_days}
                                    </span>

                                    <span className="text-center text-xs font-medium text-red-600 dark:text-red-400">
                                        {leaveType.used_days}
                                    </span>

                                    <span className="text-center text-xs font-medium text-green-600 dark:text-green-400">
                                        {leaveType.available_days}
                                    </span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                ))}
            </div>
        </AuthenticatedLayout>
    );
}