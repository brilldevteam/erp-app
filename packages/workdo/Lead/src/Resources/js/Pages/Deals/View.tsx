import { useState } from 'react';
import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Button } from '@/components/ui/button';
import { ScrollArea } from "@/components/ui/scroll-area";
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import { Info, DollarSign } from "lucide-react";
import { Deal } from './types';
import { formatCurrency } from '@/utils/helpers';

interface ViewProps {
    deal: Deal;
}

export default function View({ deal }: ViewProps) {
    const { t } = useTranslation();
    const [activeTab, setActiveTab] = useState('general');

    const tabs = [
        {
            key: 'general',
            label: t('General'),
            icon: Info,
        },
    ];

    const renderGeneral = () => (
        <div className="space-y-6">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div className="space-y-4">
                    <div>
                        <h3 className="text-sm font-medium text-gray-500 dark:text-slate-400">{t('Deal Name')}</h3>
                        <p className="mt-1 text-sm text-gray-900 dark:text-slate-100">{deal.name || '-'}</p>
                    </div>
                    <div>
                        <h3 className="text-sm font-medium text-gray-500 dark:text-slate-400">{t('Price')}</h3>
                        <p className="mt-1 text-sm text-gray-900 dark:text-slate-100">{deal.price ? formatCurrency(deal.price) : '-'}</p>
                    </div>
                    <div>
                        <h3 className="text-sm font-medium text-gray-500 dark:text-slate-400">{t('Phone')}</h3>
                        <p className="mt-1 text-sm text-gray-900 dark:text-slate-100">{deal.phone || '-'}</p>
                    </div>
                </div>
                <div className="space-y-4">
                    <div>
                        <h3 className="text-sm font-medium text-gray-500 dark:text-slate-400">{t('Pipeline')}</h3>
                        <p className="mt-1 text-sm text-gray-900 dark:text-slate-100">{deal.pipeline?.name || '-'}</p>
                    </div>
                    <div>
                        <h3 className="text-sm font-medium text-gray-500 dark:text-slate-400">{t('Stage')}</h3>
                        <p className="mt-1 text-sm text-gray-900 dark:text-slate-100">{deal.stage?.name || '-'}</p>
                    </div>
                    <div>
                        <h3 className="text-sm font-medium text-gray-500 dark:text-slate-400">{t('Status')}</h3>
                        <p className="mt-1 text-sm text-gray-900 dark:text-slate-100">{deal.status || '-'}</p>
                    </div>
                </div>
            </div>
            {deal.notes && (
                <div>
                    <h3 className="text-sm font-medium text-gray-500 dark:text-slate-400">{t('Notes')}</h3>
                    <div className="mt-1 text-sm text-gray-900 dark:text-slate-100" dangerouslySetInnerHTML={{ __html: deal.notes }} />
                </div>
            )}
        </div>
    );

    return (
        <DialogContent className="max-w-6xl max-h-[90vh] overflow-y-auto md:overflow-hidden">
            <DialogHeader className="pb-4 border-b">
                <div className="flex items-center gap-3">
                    <div className="p-2 bg-primary/10 rounded-lg">
                        <DollarSign className="h-5 w-5 text-primary" />
                    </div>
                    <div>
                        <DialogTitle className="text-xl font-semibold">{t('Deal Details')}</DialogTitle>
                        <p className="text-sm text-muted-foreground">{deal.name}</p>
                    </div>
                </div>
            </DialogHeader>
            
            <div className="flex flex-col md:flex-row gap-4 md:gap-6 h-full">
                {/* Sidebar */}
                <div className="w-full md:w-64 flex-shrink-0">
                    <ScrollArea className="h-auto max-h-36 md:max-h-[calc(100vh-12rem)]">
                        <div className="space-y-1">
                            {tabs.map((tab) => {
                                const Icon = tab.icon;
                                const isActive = activeTab === tab.key;

                                return (
                                    <Button
                                        key={tab.key}
                                        variant="ghost"
                                        className={cn('w-full justify-start', {
                                            'bg-muted font-medium': isActive,
                                        })}
                                        onClick={() => setActiveTab(tab.key)}
                                    >
                                        <Icon className="h-4 w-4 me-2" />
                                        {tab.label}
                                    </Button>
                                );
                            })}
                        </div>
                    </ScrollArea>
                </div>

                {/* Content */}
                <div className="flex-1 overflow-hidden">
                    <ScrollArea className="h-[calc(100vh-12rem)]">
                        <div className="pe-4">
                            {activeTab === 'general' && renderGeneral()}
                        </div>
                    </ScrollArea>
                </div>
            </div>
        </DialogContent>
    );
}