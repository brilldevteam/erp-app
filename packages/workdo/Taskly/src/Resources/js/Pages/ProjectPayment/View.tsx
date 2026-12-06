import React from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { ProjectPayment } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { FileText, Download, ArrowLeft } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

interface ViewProps {
    payment: ProjectPayment;
    auth: {
        user: {
            permissions?: string[];
        };
    };
}

export default function View() {
    const { t } = useTranslation();
    const { payment, auth } = usePage<ViewProps>().props;

    useFlashMessages();

    const getStatusBadgeClasses = (status: string) => {
        const baseClasses = 'inline-flex items-center px-3 py-1 rounded-full text-xs font-medium';
        const statusClasses: Record<string, string> = {
            draft: 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200',
            posted: 'bg-blue-100 dark:bg-blue-900/30 text-blue-800 dark:text-blue-300',
        };
        return `${baseClasses} ${statusClasses[status] || statusClasses.draft}`;
    };

    const downloadPDF = () => {
        const printUrl = route('project-payments.print', payment.id) + '?download=pdf';
        window.open(printUrl, '_blank');
    };



    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Project'), url: route('project.dashboard.index')},
                {label: t('Project Payments'), url: route('project-payments.index')},
                {label: t('Project Payment Details')}
            ]}
            pageTitle={`${t('Project Payment')} #${payment.payment_number}`}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('project-payments.index'))}
                >
                    <ArrowLeft className="h-3.5 w-3.5" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('Project Payment')} #${payment.payment_number}`} />

            <div className="space-y-6">
                <Card>
                    <CardContent className="p-6">
                        <div className="flex justify-between items-center mb-6">
                            <div>
                                <p className="text-lg text-muted-foreground dark:text-gray-400">#{payment.payment_number}</p>
                            </div>
                            <div className="flex items-center gap-4">
                                <span className={getStatusBadgeClasses(payment.status)}>
                                    {t(payment.status.toUpperCase())}
                                </span>
                                <div className="text-right">
                                    <div className="text-2xl font-bold dark:text-white">{formatCurrency(payment.total_amount)}</div>
                                    <div className="text-sm text-muted-foreground dark:text-gray-400">{t('Total Amount')}</div>
                                </div>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                            <div>
                                <h3 className="font-semibold mb-2 dark:text-white">{t('PROJECT')}</h3>
                                <div className="text-sm space-y-1">
                                    <div className="font-medium dark:text-gray-300">{payment.project?.name}</div>
                                </div>
                            </div>

                            <div>
                                <h3 className="font-semibold mb-2 dark:text-white">{t('CUSTOMER')}</h3>
                                <div className="text-sm space-y-1">
                                    <div className="font-medium dark:text-gray-300">{payment.customer?.name}</div>
                                    <div className="text-muted-foreground dark:text-gray-400">{payment.customer?.email}</div>
                                </div>
                            </div>

                            <div className="md:col-span-2 xl:col-span-1">
                                <h3 className="font-semibold mb-2 dark:text-white">{t('DETAILS')}</h3>
                                <div className="space-y-1 text-sm">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground dark:text-gray-400">{t('Payment Date')}</span>
                                        <span className="dark:text-gray-300">{formatDate(payment.payment_date)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground dark:text-gray-400">{t('Due Date')}</span>
                                        <span className={new Date(payment.due_date) < new Date() ? 'text-red-600 dark:text-red-400' : 'dark:text-gray-300'}>
                                            {formatDate(payment.due_date)}
                                        </span>
                                    </div>
                                    {payment.payment_terms && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground dark:text-gray-400">{t('Terms')}</span>
                                            <span className="dark:text-gray-300">{payment.payment_terms}</span>
                                        </div>
                                    )}
                                </div>
                                <div className="mt-4 p-3 bg-blue-50 dark:bg-blue-900/20 rounded">
                                    <div className="flex flex-col md:flex-col xl:flex-row xl:justify-between xl:items-center gap-3">
                                        <div className="flex flex-wrap gap-2">
                                            {auth.user?.permissions?.includes('print-project-payments') && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={downloadPDF}
                                                >
                                                    <Download className="h-4 w-4 mr-2" />
                                                    {t('Download PDF')}
                                                </Button>
                                            )}
                                            {payment.status === 'draft' && auth.user?.permissions?.includes('post-project-payments') && (
                                                <TooltipProvider>
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                size="sm"
                                                                onClick={() => router.post(route('project-payments.post', payment.id), {}, {
                                                                    onSuccess: () => {
                                                                        router.reload();
                                                                    }
                                                                })}
                                                            >
                                                                <FileText className="h-4 w-4 mr-2" />
                                                                {t('Post Payment')}
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            <p>{t('Post payment to finalize')}</p>
                                                        </TooltipContent>
                                                    </Tooltip>
                                                </TooltipProvider>
                                            )}
                                        </div>
                                        <div className="text-left md:text-left xl:text-right">
                                            <div className="text-lg xl:text-xl font-bold text-blue-600 dark:text-blue-400">{formatCurrency(payment.balance_amount)}</div>
                                            <div className="text-xs xl:text-sm text-muted-foreground dark:text-gray-400">{t('Balance Due')}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {payment.notes && (
                            <div className="mt-4 pt-4 border-t dark:border-gray-700">
                                <span className="font-medium text-sm dark:text-white">{t('Notes')}:</span>
                                <span className="text-sm text-muted-foreground dark:text-gray-400 ml-2">{payment.notes}</span>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <h3 className="text-lg font-semibold dark:text-white">
                            {t('Payment Items')}
                        </h3>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="min-w-full">
                                <thead>
                                    <tr className="border-b dark:border-gray-700">
                                        <th className="px-4 py-3 text-left text-sm font-semibold dark:text-white">{t('Milestone')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold dark:text-white">{t('Price')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold dark:text-white">{t('Discount')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold dark:text-white">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y dark:divide-gray-700">
                                    {payment.items?.map((item, index) => (
                                        <tr key={index}>
                                            <td className="px-4 py-4">
                                                <div className="font-medium dark:text-gray-300">{item.milestone?.title || '-'}</div>
                                            </td>
                                            <td className="px-4 py-4 text-right dark:text-gray-300">{formatCurrency(item.price)}</td>
                                            <td className="px-4 py-4 text-right">
                                                {item.discount_percentage > 0 ? (
                                                    <div>
                                                        <div className="dark:text-gray-300">{item.discount_percentage}%</div>
                                                        <div className="text-sm text-muted-foreground dark:text-gray-400">
                                                            -{formatCurrency(item.discount_amount)}
                                                        </div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-4 text-right font-semibold dark:text-gray-300">
                                                {formatCurrency(item.total_amount)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="mt-6 flex justify-end">
                            <div className="w-full md:w-96 xl:w-80 space-y-3">
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground dark:text-gray-400">{t('Subtotal')}</span>
                                    <span className="font-medium dark:text-gray-300">{formatCurrency(payment.subtotal)}</span>
                                </div>
                                {payment.discount_amount > 0 && (
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground dark:text-gray-400">{t('Discount')}</span>
                                        <span className="font-medium text-red-600 dark:text-red-400">-{formatCurrency(payment.discount_amount)}</span>
                                    </div>
                                )}
                                <div className="border-t dark:border-gray-700 pt-3">
                                    <div className="flex justify-between">
                                        <span className="font-semibold dark:text-white">{t('Total Amount')}</span>
                                        <span className="font-bold text-lg dark:text-white">{formatCurrency(payment.total_amount)}</span>
                                    </div>
                                </div>
                                {payment.paid_amount > 0 && (
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground dark:text-gray-400">{t('Paid Amount')}</span>
                                        <span className="font-medium text-green-600 dark:text-green-400">{formatCurrency(payment.paid_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span className="font-semibold dark:text-white">{t('Balance Due')}</span>
                                    <span className="font-bold text-lg dark:text-white">{formatCurrency(payment.balance_amount)}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>


        </AuthenticatedLayout>
    );
}
