import React from 'react';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { sanitizeHtml } from '@/utils/sanitize-html';

interface TemplateDocumentPreviewProps {
    template: any;
    t: (key: string) => string;
    size?: 'thumbnail' | 'full';
}

export const TemplateDocumentPreview: React.FC<TemplateDocumentPreviewProps> = ({
    template,
    t,
    size = 'full'
}) => {
    const durationInDays = template.start_date && template.end_date
        ? Math.ceil((new Date(template.end_date).getTime() - new Date(template.start_date).getTime()) / (1000 * 60 * 60 * 24))
        : null;

    if (size === 'thumbnail') {
        // Miniature version of full preview layout - shows content that fits
        return (
            <div className="absolute inset-0 p-1  overflow-hidden dark:text-black">
                <div className="bg-white h-full w-full shadow-md border border-gray-300 rounded-sm p-1.5 flex flex-col overflow-hidden">
                    {/* Header - Compact */}
                    <div className="text-center mb-1 border border-gray-600 p-0.5 flex-shrink-0">
                        <h1 className="text-[5px]  font-serif font-bold leading-tight line-clamp-1">{template.subject}</h1>
                        <p className="text-[3px]  font-semibold uppercase leading-tight line-clamp-1">{template.contract_type?.name || t('Service Agreement Template')}</p>
                    </div>

                    {/* Contract Information - Compact */}
                    <div className="mb-1 flex-shrink-0">
                        <h2 className="text-[4px] border-b border-gray-600 pb-0.5 font-bold mb-0.5 ">{t('Contract Information')}</h2>
                        <div className="space-y-0.5 text-[3.5px]">
                            <div className="flex border-b border-gray-200 pb-0.5">
                                <span className="font-semibold w-8 flex-shrink-0 ">{t('Client')}:</span>
                                <span className='ml-0.5 truncate '>{t('{client_name}')}</span>
                            </div>
                            <div className="flex border-b border-gray-200 pb-0.5">
                                <span className="font-semibold w-8 flex-shrink-0 ">{t('Value')}:</span>
                                <span className='ml-0.5 truncate '>{template.value ? formatCurrency(template.value) : t('{value}')}</span>
                            </div>
                            <div className="flex border-b border-gray-200 pb-0.5">
                                <span className="font-semibold w-8 flex-shrink-0 ">{t('Start')}:</span>
                                <span className='ml-0.5 truncate '>{template.start_date ? formatDate(template.start_date) : t('{date}')}</span>
                            </div>
                            <div className="flex border-b border-gray-200 pb-0.5">
                                <span className="font-semibold w-8 flex-shrink-0 ">{t('End')}:</span>
                                <span className='ml-0.5 truncate '>{template.end_date ? formatDate(template.end_date) : t('{date}')}</span>
                            </div>
                            <div className="flex border-b border-gray-200 pb-0.5">
                                <span className="font-semibold w-8 flex-shrink-0 ">{t('Duration')}:</span>
                                <span className='ml-0.5 truncate '>{durationInDays ? durationInDays + t(' Days') : t('{duration}')}</span>
                            </div>
                        </div>
                    </div>

                    {/* Description Content - Shows as much as fits */}
                    <div className="flex-1 min-h-0 overflow-hidden">
                        <h2 className="text-[4px] border-b border-gray-600 pb-0.5 font-bold mb-0.5 ">{t('Description')}</h2>
                        <div className="h-[calc(100%-8px)] overflow-hidden">
                            {template.description ? (
                                <div className="text-[3px] leading-tight " dangerouslySetInnerHTML={{ __html: sanitizeHtml(template.description) }} />
                            ) : (
                                <div className="space-y-0.5">
                                    <p className="text-[3px] leading-tight ">{t('No description provided')}</p>

                                </div>
                            )}
                        </div>
                    </div>

                </div>
            </div>
        );
    }
    // Full size -Preview.tsx

    return (
        <div className="p-4 md:p-6 dark:text-black">
            {/* Header */}
            <div className="text-center mb-6 md:mb-8 border-2 p-4 md:p-6 border-gray-600">
                <h1 className="text-2xl md:text-3xl xl:text-4xl font-serif font-bold mb-3 md:mb-4 break-words ">{template.subject}</h1>
                <p className="text-sm md:text-base font-semibold uppercase tracking-wider ">{template.contract_type?.name || t('Service Agreement Template')}</p>
            </div>

            {/* Contract Information */}
            <div className="mb-6 md:mb-8 ">
                <h2 className="text-lg md:text-xl border-b border-gray-600 pb-2 font-bold mb-4 ">{t('Contract Information')}</h2>
                <div className="space-y-3">
                    <div className="flex flex-col md:flex-row border-b border-gray-300 pt-4 pb-2 gap-1 md:gap-0">
                        <span className="font-semibold w-full md:w-48">{t('Client Name :')}</span>
                        <span className='md:ml-20 break-words'>{t('{client_name}')}</span>
                    </div>
                    <div className="flex flex-col md:flex-row border-b border-gray-300 pb-2 gap-1 md:gap-0">
                        <span className="font-semibold w-full md:w-48">{t('Contract Value :')}</span>
                        <span className='md:ml-20 break-words'>{template.value ? formatCurrency(template.value) : t('{contract_value}')}</span>
                    </div>
                    <div className="flex flex-col md:flex-row border-b border-gray-300 pb-2 gap-1 md:gap-0">
                        <span className="font-semibold w-full md:w-48">{t('Start Date :')}</span>
                        <span className='md:ml-20'>{template.start_date ? formatDate(template.start_date) : t('{start_date}')}</span>
                    </div>
                    <div className="flex flex-col md:flex-row border-b border-gray-300 pb-2 gap-1 md:gap-0">
                        <span className="font-semibold w-full md:w-48">{t('End Date :')}</span>
                        <span className='md:ml-20'>{template.end_date ? formatDate(template.end_date) : t('{end_date}')}</span>
                    </div>
                    <div className="flex flex-col md:flex-row border-b border-gray-300 pb-2 gap-1 md:gap-0">
                        <span className="font-semibold w-full md:w-48">{t('Duration :')}</span>
                        <span className='md:ml-20'>{durationInDays ? durationInDays + t(' Days') : t('{duration}')}</span>
                    </div>
                </div>
            </div>

            {/* Description Content */}
            <div className="space-y-6 border-b border-gray-500 pb-6 md:pb-8">
                <h2 className="text-lg md:text-xl border-b border-gray-600 pb-2 font-bold mb-4">{t('Description')}</h2>

                {template.description ? (
                    <div className="prose prose-sm max-w-none overflow-x-auto" dangerouslySetInnerHTML={{ __html: sanitizeHtml(template.description) }} />
                ) : (
                    <p className="text-sm text-muted-foreground">{t('No description provided')}</p>
                )}
            </div>
        </div>
    );
};
