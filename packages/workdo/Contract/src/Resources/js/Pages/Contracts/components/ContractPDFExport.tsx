import { Button } from "@/components/ui/button";
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { Download } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Contract } from '../types';

interface ContractPDFExportProps {
    contract: Contract & {
        signatures?: Array<{
            id: number;
            user: { name: string };
            signature_type: string;
            signature_data: string;
            signed_at: string;
        }>;
    };
    variant?: "outline" | "default";
    size?: "sm" | "default";
    className?: string;
    showLabel?: boolean;
}

export default function ContractPDFExport({ contract, variant = "outline", size = "sm", className, showLabel = false }: ContractPDFExportProps) {
    const { t } = useTranslation();

    const handleDownloadPDF = () => {
        const durationInDays = contract.start_date && contract.end_date
            ? Math.ceil((new Date(contract.end_date).getTime() - new Date(contract.start_date).getTime()) / (1000 * 60 * 60 * 24))
            : null;

        const element = document.createElement('div');
        element.innerHTML = `
            <div style="padding: 16px; font-family: Arial, sans-serif; background-color: #ffffff;">
                <div style="text-align: center; margin-bottom: 32px; border: 2px solid #4b5563; padding: 8px; padding-bottom: 16px;">
                    <h1 style="font-size: 36px; font-weight: bold; color: #111827; margin-bottom: 16px; font-family: Georgia, serif;">${contract.subject}</h1>
                    <p style="font-size: 14px; font-weight: 600; text-transform: uppercase; letter-spacing: 2px; color: #374151;">${contract.contract_type?.name || ''}</p>
                </div>
                <div style="margin-bottom: 32px;">
                    <h2 style="font-size: 20px; font-weight: bold; margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid #4b5563; color: #111827;">${t('Contract Information')}</h2>
                    <div>
                        <div style="display: flex; border-bottom: 1px solid #d1d5db; padding-top: 16px; padding-bottom: 8px;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('Client Name :')}</span>
                            <span style="margin-left: 80px; color: #111827; text-transform: capitalize;">${contract.user?.name || '-'}</span>
                        </div>
                        ${contract.value ? `<div style="display: flex; border-bottom: 1px solid #d1d5db; padding-bottom: 8px;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('Contract Value :')}</span>
                            <span style="margin-left: 80px; color: #111827;">${formatCurrency(contract.value)}</span>
                        </div>` : ''}
                        ${contract.start_date ? `<div style="display: flex; border-bottom: 1px solid #d1d5db; padding-bottom: 8px;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('Start Date :')}</span>
                            <span style="margin-left: 80px; color: #111827;">${formatDate(contract.start_date)}</span>
                        </div>` : ''}
                        ${contract.end_date ? `<div style="display: flex; border-bottom: 1px solid #d1d5db; padding-bottom: 8px;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('End Date :')}</span>
                            <span style="margin-left: 80px; color: #111827;">${formatDate(contract.end_date)}</span>
                        </div>` : ''}
                        ${durationInDays ? `<div style="display: flex; border-bottom: 1px solid #d1d5db; padding-bottom: 8px;">
                            <span style="font-weight: 600; width: 192px; color: #111827;">${t('Duration :')}</span>
                            <span style="margin-left: 80px; color: #111827;">${durationInDays} ${t('Days')}</span>
                        </div>` : ''}
                    </div>
                </div>
                <div style="margin-bottom: 32px;">
                    <h2 style="font-size: 20px; font-weight: bold; margin-bottom: 16px; padding-bottom: 8px; border-bottom: 1px solid #4b5563; color: #111827;">${t('Description')}</h2>
                    ${contract.description
                        ? `<div style="color: #374151; line-height: 1.8;">${contract.description}</div>`
                        : `<p style="color: #9ca3af; font-size: 14px;">${t('No description provided')}</p>`
                    }
                </div>
                ${contract.signatures && contract.signatures.length > 0 ? `
                    <div style="margin-top: 48px;">
                        <h2 style="font-size: 20px; font-weight: bold; margin-bottom: 24px; padding-bottom: 8px; border-bottom: 1px solid #4b5563; color: #111827;">${t('Authorized Signatures')}</h2>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 32px;">
                            ${contract.signatures.map(signature => `
                                <div style="border-top: 2px solid #111827; padding-top: 16px;">
                                    <div style="margin-bottom: 16px; height: 64px; display: flex; align-items: center;">
                                        <img src="${signature.signature_data}" alt="${signature.user.name} signature" style="max-height: 64px; max-width: 100%; object-fit: contain;" />
                                    </div>
                                    <p style="font-weight: 600; color: #111827;">${signature.user.name}</p>
                                    <p style="font-size: 14px; color: #6b7280;">${formatDate(signature.signed_at)}</p>
                                </div>
                            `).join('')}
                        </div>
                    </div>
                ` : '<div style="margin-top: 48px; padding-top: 32px; border-top: 1px solid #6b7280;"></div>'}
            </div>
        `;

        const opt = {
            margin: [0.5, 0.5, 0.5, 0.5],
            filename: `contract-${contract.contract_number || contract.id}.pdf`,
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true, logging: false },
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
                    className={className}
                    onClick={handleDownloadPDF}
                >
                    <Download className="h-4 w-4" />
                    {showLabel && <span className="ml-2">{t('Download PDF')}</span>}
                </Button>
            </TooltipTrigger>
            <TooltipContent>
                <p>{t('Download PDF')}</p>
            </TooltipContent>
        </Tooltip>
    );
}