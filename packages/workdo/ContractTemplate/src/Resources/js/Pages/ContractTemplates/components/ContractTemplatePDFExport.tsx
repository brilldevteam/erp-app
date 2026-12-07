import { Button } from "@/components/ui/button";
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { Download } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { sanitizeHtml } from '@/utils/sanitize-html';

interface ContractTemplate {
    id: number;
    subject: string;
    template_number: string;
    contract_type?: {
        name: string;
    };
    user?: {
        name: string;
    };
    value?: number;
    start_date?: string;
    end_date?: string;
    description?: string;
    status: string;
    created_at: string;
}

interface ContractTemplatePDFExportProps {
    template: ContractTemplate;
    variant?: "outline" | "default";
    size?: "sm" | "default";
    showText?: boolean;
}

export default function ContractTemplatePDFExport({ template, variant = "outline", size = "sm", showText = false }: ContractTemplatePDFExportProps) {
    const { t } = useTranslation();

    // Formatted here, not in the click: the company's currency and date format can only be read while rendering.
    const value = template.value ? formatCurrency(template.value) : '{contract_value}';
    const startDate = template.start_date ? formatDate(template.start_date) : '{start_date}';
    const endDate = template.end_date ? formatDate(template.end_date) : '{end_date}';

    const handleDownloadPDF = () => {
        const durationInDays = template.start_date && template.end_date 
            ? Math.ceil((new Date(template.end_date).getTime() - new Date(template.start_date).getTime()) / (1000 * 60 * 60 * 24))
            : null;

        const element = document.createElement('div');
        // Subject and description are written by users: names as plain text, and the whole page is cleaned.
        const text = (raw?: string | null) => (raw ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        element.innerHTML = sanitizeHtml(`
            <div style="padding: 16px; font-family: Arial, sans-serif; background-color: #ffffff;">
                <div style="text-align: center; margin-bottom: 32px; border: 2px solid #4b5563; padding: 8px; padding-bottom: 16px; page-break-inside: avoid;">
                    <h1 style="font-size: 36px; font-weight: bold; color: #111827; margin-bottom: 16px; font-family: Georgia, serif;">${text(template.subject)}</h1>
                    <p style="font-size: 14px; font-weight: 600; text-transform: uppercase; letter-spacing: 2px; color: #374151;">${text(template.contract_type?.name) || t('Service Agreement Template')}</p>
                </div>

                <div style="margin-bottom: 32px; page-break-inside: avoid;">
                    <h2 style="font-size: 20px; font-weight: bold; margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid #4b5563; color: #111827; page-break-after: avoid;">${t('Contract Information')}</h2>
                    <div>
                        <div style="display: flex; border-bottom: 1px solid #d1d5db; padding-top: 16px; padding-bottom: 8px; page-break-inside: avoid;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('Client Name :')}</span>
                            <span style="margin-left: 80px; color: #111827;">{client_name}</span>
                        </div>
                        <div style="display: flex; border-bottom: 1px solid #d1d5db; padding-bottom: 8px; page-break-inside: avoid;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('Contract Value :')}</span>
                            <span style="margin-left: 80px; color: #111827;">${value}</span>
                        </div>
                        <div style="display: flex; border-bottom: 1px solid #d1d5db; padding-bottom: 8px; page-break-inside: avoid;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('Start Date :')}</span>
                            <span style="margin-left: 80px; color: #111827;">${startDate}</span>
                        </div>
                        <div style="display: flex; border-bottom: 1px solid #d1d5db; padding-bottom: 8px; page-break-inside: avoid;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('End Date :')}</span>
                            <span style="margin-left: 80px; color: #111827;">${endDate}</span>
                        </div>
                        <div style="display: flex; border-bottom: 1px solid #d1d5db; padding-bottom: 8px; page-break-inside: avoid;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('Duration :')}</span>
                            <span style="margin-left: 80px; color: #111827;">${durationInDays ? durationInDays + ' ' + t('Days') : '{duration}'}</span>
                        </div>
                    </div>
                </div>

                <div style="margin-bottom: 32px;">
                    <h2 style="font-size: 20px; font-weight: bold; margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid #4b5563; color: #111827; page-break-after: avoid;">${t('Description')}</h2>
                    ${template.description ? `
                        <div style="color: #374151; line-height: 1.8; orphans: 3; widows: 3;">${template.description}</div>
                    ` : `
                        <p style="color: #9ca3af; font-size: 14px;">${t('No description provided')}</p>
                    `}
                </div>

                <div style="margin-top: 48px; padding-top: 32px; border-top: 1px solid #6b7280;">
                </div>
            </div>
        `);
        
        const opt = {
            margin: [0.5, 0.5, 0.5, 0.5],
            filename: `${template.template_number}.pdf`,
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { 
                scale: 2,
                useCORS: true,
                logging: false,
                letterRendering: true
            },
            jsPDF: { unit: 'in', format: 'letter', orientation: 'portrait' },
            pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
        };
        
        import('html2pdf.js').then(html2pdf => {
            html2pdf.default().set(opt).from(element).save();
        });
    };

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    variant={variant}
                    size={size}
                    onClick={handleDownloadPDF}
                    className={showText ? "w-full justify-start" : ""}
                >
                    <Download className="h-4 w-4" />
                    {showText && <span className="ml-2">{t('Download PDF')}</span>}
                </Button>
            </TooltipTrigger>
            <TooltipContent>
                <p>{t('Download PDF')}</p>
            </TooltipContent>
        </Tooltip>
    );
}