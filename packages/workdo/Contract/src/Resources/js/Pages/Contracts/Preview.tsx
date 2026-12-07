import React, { useRef } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Printer, ArrowLeft, File, FileText, CheckCircle } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { useFormFields } from '@/hooks/useFormFields';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { sanitizeHtml } from '@/utils/sanitize-html';
import { Contract } from './types';
import ContractPDFExport from './components/ContractPDFExport';

interface ContractPreviewProps {
    contract: Contract & {
        signatures?: Array<{
            id: number;
            user: { name: string };
            signature_type: string;
            signature_data: string;
            signed_at: string;
            is_finalized: boolean;
        }>;
    };
    auth: {
        user: {
            permissions: string[];
        };
    };
}

const statusColors: Record<string, string> = {
    'draft': 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300',
    'pending': 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300',
    'active': 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300',
    'accepted': 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300',
    'declined': 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300',
    'closed': 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100',
    'archived': 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100',
};

const statusLabels: Record<string, string> = {
    'draft': 'Draft',
    'pending': 'Pending',
    'active': 'Active',
    'accepted': 'Accepted',
    'declined': 'Declined',
    'closed': 'Closed',
    'archived': 'Archived',
};

export default function Preview() {
    const { t } = useTranslation();
    const { contract, auth } = usePage<ContractPreviewProps>().props;
    const printRef = useRef<HTMLDivElement>(null);

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...contract, module: 'Contract', sub_module: 'Contract', id: contract.id }, () => { }, {}, 'view', t);

    const handlePrint = () => window.print();

    const durationInDays = contract.start_date && contract.end_date
        ? Math.ceil((new Date(contract.end_date).getTime() - new Date(contract.start_date).getTime()) / (1000 * 60 * 60 * 24))
        : null;

    const statusKey = contract.status?.toString().toLowerCase();

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Contract'), url: route('contract.index') },
                { label: contract.contract_number || `Contract ${contract.id}`, url: route('contract.show', contract.id) },
                { label: t('Preview') }
            ]}
            pageTitle={t('Contract Preview')}
            pageDescription={t('This is how your contract will look')}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('contract.show', contract.id))}
                >
                    <ArrowLeft className="h-4 w-4 mr-2" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('Contract Preview')} - ${contract.subject}`} />

            <div className="flex flex-col xl:flex-row gap-6">
                {/* Left Sidebar - Contract Details */}
                <Card className="w-full xl:w-64 flex-shrink-0 print:hidden h-fit">
                    <CardHeader>
                        <CardTitle className="text-sm font-bold uppercase">{t('Contract Details')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <div className="flex gap-3">
                            <CheckCircle className="h-5 w-5 text-gray-600 dark:text-slate-300 flex-shrink-0" />
                            <div>
                                <p className="text-xs text-muted-foreground mb-1">{t('Status')}</p>
                                <span className={`px-2 py-1 rounded-full text-sm ${statusColors[statusKey] || 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100'}`}>
                                    {t(statusLabels[statusKey]) || contract.status}
                                </span>
                            </div>
                        </div>

                        <div className="flex gap-3">
                            <File className="h-5 w-5 text-gray-600 dark:text-slate-300 flex-shrink-0" />
                            <div className="w-full">
                                <p className="text-xs text-muted-foreground mb-1">{t('Contract Number')}</p>
                                <p className="text-sm font-medium break-words">{contract.contract_number || '-'}</p>
                            </div>
                        </div>

                        {customFields && customFields.length > 0 && (
                            customFields.map((field, index) => (
                                <div key={index} className="flex gap-3">
                                    <FileText className="h-5 w-5 text-gray-600 dark:text-slate-300 flex-shrink-0" />
                                    <div className="w-full min-w-0">
                                        <p className="text-xs text-muted-foreground mb-1">{field.label}</p>
                                        <div className="text-sm font-medium break-words">{field.component}</div>
                                    </div>
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>

                {/* Center Content */}
                <div className="flex-1 w-full min-w-0" id="printable-content">
                    <Card ref={printRef} className="bg-white dark:bg-white print:border-b-2 print:border-gray-400 print:shadow-none">
                        <CardContent>
                            <div className="p-4 md:p-6 dark:text-black">
                                {/* Header */}
                                <div className="text-center mb-6 md:mb-8 border-2 p-4 md:p-6 border-gray-600">
                                    <h1 className="text-2xl md:text-3xl xl:text-4xl font-serif font-bold mb-3 md:mb-4 break-words">{contract.subject}</h1>
                                    <p className="text-sm md:text-base font-semibold uppercase tracking-wider">{contract.contract_type?.name || ''}</p>
                                </div>

                                {/* Contract Information */}
                                <div className="mb-6 md:mb-8">
                                    <h2 className="text-lg md:text-xl border-b border-gray-600 pb-2 font-bold mb-4">{t('Contract Information')}</h2>
                                    <div className="space-y-3">
                                        <div className="flex flex-col md:flex-row border-b border-gray-300 pt-4 pb-2 gap-1 md:gap-0">
                                            <span className="font-semibold w-full md:w-48">{t('Client Name :')}</span>
                                            <span className="md:ml-20 break-words capitalize">{contract.user?.name || '-'}</span>
                                        </div>
                                        {contract.value && (
                                            <div className="flex flex-col md:flex-row border-b border-gray-300 pb-2 gap-1 md:gap-0">
                                                <span className="font-semibold w-full md:w-48">{t('Contract Value :')}</span>
                                                <span className="md:ml-20 break-words">{formatCurrency(contract.value)}</span>
                                            </div>
                                        )}
                                        {contract.start_date && (
                                            <div className="flex flex-col md:flex-row border-b border-gray-300 pb-2 gap-1 md:gap-0">
                                                <span className="font-semibold w-full md:w-48">{t('Start Date :')}</span>
                                                <span className="md:ml-20">{formatDate(contract.start_date)}</span>
                                            </div>
                                        )}
                                        {contract.end_date && (
                                            <div className="flex flex-col md:flex-row border-b border-gray-300 pb-2 gap-1 md:gap-0">
                                                <span className="font-semibold w-full md:w-48">{t('End Date :')}</span>
                                                <span className="md:ml-20">{formatDate(contract.end_date)}</span>
                                            </div>
                                        )}
                                        {durationInDays && (
                                            <div className="flex flex-col md:flex-row border-b border-gray-300 pb-2 gap-1 md:gap-0">
                                                <span className="font-semibold w-full md:w-48">{t('Duration :')}</span>
                                                <span className="md:ml-20">{durationInDays} {t('Days')}</span>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {/* Description */}
                                <div className="space-y-6 border-b border-gray-500 pb-6 md:pb-8">
                                    <h2 className="text-lg md:text-xl border-b border-gray-600 pb-2 font-bold mb-4">{t('Description')}</h2>
                                    {contract.description ? (
                                        <div className="prose prose-sm max-w-none overflow-x-auto" dangerouslySetInnerHTML={{ __html: sanitizeHtml(contract.description) }} />
                                    ) : (
                                        <p className="text-sm text-muted-foreground">{t('No description provided')}</p>
                                    )}
                                </div>

                                {/* Signatures */}
                                {contract.signatures && contract.signatures.length > 0 && (
                                    <div className="mt-6 md:mt-8">
                                        <h2 className="text-lg md:text-xl border-b border-gray-600 pb-2 font-bold mb-6">{t('Authorized Signatures')}</h2>
                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-8">
                                            {contract.signatures.map((signature) => (
                                                <div key={signature.id} className="border-t-2 border-gray-900 pt-4">
                                                    <div className="mb-4 h-16 flex items-center">
                                                        <img
                                                            src={signature.signature_data}
                                                            alt={`${signature.user?.name} signature`}
                                                            className="max-h-16 max-w-full object-contain"
                                                        />
                                                    </div>
                                                    <p className="font-semibold">{signature.user?.name}</p>
                                                    <p className="text-sm text-muted-foreground">{formatDate(signature.signed_at)}</p>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}

                            </div>
                        </CardContent>
                    </Card>

                </div>

                {/* Right Sidebar - Actions */}
                <Card className="w-full xl:w-64 flex-shrink-0 print:hidden h-fit">
                    <CardHeader>
                        <CardTitle className="text-sm font-bold uppercase">{t('Actions')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <Button variant="outline" className="w-full justify-start" onClick={handlePrint}>
                            <Printer className="h-4 w-4 mr-2" />
                            {t('Print')}
                        </Button>

                        <ContractPDFExport contract={contract} variant="outline" size="default" className="w-full justify-start" showLabel />
                    </CardContent>
                </Card>
            </div>

            <style>{`
                @media print {
                    body * {
                        visibility: hidden;
                    }
                    #printable-content,
                    #printable-content * {
                        visibility: visible;
                    }
                    #printable-content {
                        position: absolute;
                        left: 0;
                        top: 0;
                        width: 100%;
                    }
                    .print\\:hidden {
                        display: none !important;
                    }
                }
            `}</style>
        </AuthenticatedLayout>
    );
}
