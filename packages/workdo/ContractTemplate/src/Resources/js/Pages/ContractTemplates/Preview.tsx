import React, { useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Printer, ArrowLeft, File, FileText, Calendar, DollarSign, CheckCircle, Tag, Clock, Download } from 'lucide-react';
import { PageProps } from '@/types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import ContractTemplatePDFExport from './components/ContractTemplatePDFExport';
import { useFormFields } from '@/hooks/useFormFields';
import { TemplateDocumentPreview } from './components/TemplateDocumentPreview';


interface Props extends PageProps {
    template: any;
}

export default function Preview({ auth, template }: Props) {
    const { t } = useTranslation();
    const printRef = useRef<HTMLDivElement>(null);
    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...template, module: 'ContractTemplate', sub_module: 'Contract Template', id: template.id }, () => { }, {}, 'view', t);

    const handlePrint = () => {
        window.print();
    };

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

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Contract'), url: route('contract.index') },
                { label: t('Contract Templates'), url: route('contract-templates.index') },
                { label: template.template_number, url: route('contract-templates.show', template.id) },
                { label: t('Preview') }
            ]}
            pageTitle={t('Preview Contract Template')}
            pageDescription={t('This is how your contract template will look')}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('contract-templates.show', template.id))}
                >
                    <ArrowLeft className="h-4 w-4 mr-2" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('Template Preview')} - ${template.subject}`} />

            <div className="flex flex-col xl:flex-row gap-6">
                {/* Left Sidebar - Contract Details */}
                <Card className="w-full xl:w-64 flex-shrink-0 print:hidden h-fit">
                    <CardHeader>
                        <CardTitle className="text-sm font-bold uppercase text-gray-900 dark:text-white">{t('Contract Details')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        
                            <div className="flex gap-3">
                                <CheckCircle className="h-5 w-5 text-gray-600 dark:text-gray-400 flex-shrink-0" />
                                <div>
                                    <p className="text-xs text-muted-foreground mb-1">{t('Status')}</p>
                                <span className={`px-2 py-1 rounded-full text-sm ${statusColors[template.status?.toLowerCase()] || 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100'}`}>
                                    {t(statusLabels[template.status?.toLowerCase()] || 'Draft')}
                                </span>
                            </div>
                        </div>

                        <div className="flex gap-3">
                                <File className="h-5 w-5 text-gray-600 dark:text-gray-400 flex-shrink-0" />
                                <div className="w-full">
                                    <p className="text-xs text-muted-foreground mb-1">{t('Template Number')}</p>
                                    <p className="text-sm font-medium text-gray-900 dark:text-gray-100 break-words">{template.template_number}</p>
                            </div>
                        </div>

                        {customFields && customFields.length > 0 && (
                            customFields.map((field, index) => (
                                <div key={index} className="flex gap-3">
                                    <FileText className="h-5 w-5 text-gray-600 dark:text-gray-400 flex-shrink-0" />
                                    <div className="w-full min-w-0">
                                        <p className="text-xs text-muted-foreground mb-1">{field.label}</p>
                                        <div className="text-sm font-medium text-gray-900 dark:text-gray-100 break-words">
                                            {field.component}
                                        </div>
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
                            <TemplateDocumentPreview 
                                template={template} 
                                t={t} 
                                size="full" 
                            />
                        </CardContent>
                    </Card>
                </div>

                {/* Right Sidebar - Actions */}
                <Card className="w-full xl:w-64 flex-shrink-0 print:hidden h-fit">
                    <CardHeader>
                        <CardTitle className="text-sm font-bold uppercase text-gray-900 dark:text-white">{t('Actions')}</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
    <div className="flex flex-col md:flex-row lg:flex-col gap-3">
        <Button
            variant="outline"
            className="w-full justify-start"
            onClick={handlePrint}
        >
            <Printer className="h-4 w-4 me-2" />
            {t('Print')}
        </Button>

        <ContractTemplatePDFExport template={template} showText={true} />
    </div>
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