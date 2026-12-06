import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { usePageButtons } from '@/hooks/usePageButtons';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { ArrowLeft } from 'lucide-react';

import AuthenticatedLayout from '@/layouts/authenticated-layout';
import LeadSidebar from './LeadSidebar';
import General from './General';
import Activity from './Activity';
import Tasks from './Tasks/Index';
import Users from './Users/Index';
import Products from './Products/Index';
import Sources from './Sources/Index';
import Calls from './Calls/Index';
import Files from './Files';
import ConvertToDeal from './ConvertToDeal';
import { Lead } from '../types';

interface ShowLeadProps {
    lead: Lead;
    deal?: {
        id: number;
        is_active: boolean;
    };
}

export default function Show() {
    const { lead, deal } = usePage<ShowLeadProps>().props;
    const { t } = useTranslation();
    const [activeSection, setActiveSection] = useState('general');
    const videoHubButtons = usePageButtons('videoHubBtn', { addonModule: 'Lead', fallbackName: 'Lead', itemId: lead?.id, subModuleKeyword: 'lead' });
    const spreadsheetButtons = usePageButtons('spreadsheetBtn', { module: 'Lead', id: lead.id });
    const businessProcessMappingButtons = usePageButtons('businessProcessMappingBtn', { module: 'Lead', submodule: 'Lead', id: lead.id });
    useFlashMessages();

    const renderSectionContent = () => {
        switch (activeSection) {
            case 'general':   return <General lead={lead} />;
            case 'tasks':     return <Tasks lead={lead} />;
            case 'users':     return <Users lead={lead} />;
            case 'products':  return <Products lead={lead} />;
            case 'sources':   return <Sources lead={lead} />;
            case 'calls':     return <Calls lead={lead} />;
            case 'files':     return <Files lead={lead} />;
            case 'activity':  return <Activity lead={lead} />;
            default:          return null;
        }
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('CRM'), url: route('lead.index') },
                { label: t('Lead'), url: route('lead.leads.index') },
                { label: lead.name }
            ]}
            pageTitle={
                <div className="w-full flex flex-col sm:flex-row sm:items-center justify-between gap-3 min-w-0">
                    <span className="text-xl font-semibold tracking-tight truncate">{t('Lead Details')}</span>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => window.history.back()}
                        >
                            <ArrowLeft className="h-4 w-4" />
                            {t('Back')}
                        </Button>

                        {videoHubButtons?.map((button, index) => (
                            <div key={button.id || index}>{button.component}</div>
                        ))}
                        {spreadsheetButtons?.map((button, index) => (
                            <div key={button.id || index}>{button.component}</div>
                        ))}
                        {businessProcessMappingButtons?.map((button, index) => (
                            <div key={button.id || index}>{button.component}</div>
                        ))}
                        <ConvertToDeal lead={lead} deal={deal} />
                    </div>
                </div>
            }
        >
            <Head title={`${lead.name} - ${t('Lead Details')}`} />

            <div className="flex flex-col md:flex-row gap-4 xl:gap-6">
                <div className="w-full md:w-48 xl:w-56 flex-shrink-0">
                    <LeadSidebar activeItem={activeSection} onSectionChange={setActiveSection} />
                </div>
                <div className="flex-1 min-w-0">
                    <Card className="shadow-sm">
                        <CardContent className="p-4 lg:p-5 xl:p-6">
                            {renderSectionContent()}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
