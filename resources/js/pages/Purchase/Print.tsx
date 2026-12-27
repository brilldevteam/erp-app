import { lineDiscountLabel } from '@/utils/line-discount';
import React, { useEffect, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import html2pdf from 'html2pdf.js';
import { formatCurrency, formatDate, getCompanySetting } from '@/utils/helpers';
import { formatTransactionMoney } from '@/utils/transaction-money';
import { PurchaseInvoice } from './types';
import { usePageButtons } from '@/hooks/usePageButtons';
import { useFormFields } from '@/hooks/useFormFields';
import DualCurrencyAmount from '@/components/dual-currency-amount';
import { displayEmail } from '@/utils/display-email';
import { addressLines } from '@/utils/address-lines';

interface PrintProps {
    invoice: PurchaseInvoice;
    [key: string]: any;
}

export default function Print() {
    const { t } = useTranslation();
    const { invoice } = usePage<PrintProps>().props;
    // Vendors without portal access have a hidden login email; show the contact email instead.
    const vendorEmail = displayEmail(invoice.vendor_details?.contact_person_email, invoice.vendor?.email);
    const billingLines = addressLines(invoice.vendor_details?.billing_address);
    const shippingLines = addressLines(invoice.vendor_details?.shipping_address);
    const isForeignInvoice = Boolean(invoice.base_currency_code) && invoice.currency_code !== invoice.base_currency_code;
    const money = (value: number | string) => isForeignInvoice ? formatTransactionMoney(value, invoice.currency_code) : formatCurrency(value);
    const [isDownloading, setIsDownloading] = useState(false);
    const [fieldsLoaded, setFieldsLoaded] = useState(false);

    const signaturePrintButtons = usePageButtons('signaturePrintBtn', {
        invoice: invoice,
        invoiceType: 'purchase'
    });

    const customFields = useFormFields('getCustomFields', { ...invoice, module: 'General', sub_module: 'Purchase Invoice', id: invoice.id, isPrint: true }, () => {}, {}, 'view', t);
    useEffect(() => {
        if (customFields && customFields.length >= 0) {
            setFieldsLoaded(true);
        }
    }, [customFields]);

    // amazonq-ignore-next-line
    useEffect(() => {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('download') === 'pdf' && fieldsLoaded) {
            setTimeout(() => downloadPDF(), 1000);
        }
    }, [fieldsLoaded]);

    const downloadPDF = async () => {
        setIsDownloading(true);

        const printContent = document.querySelector('.invoice-container');
        if (printContent) {
            const opt = {
                margin: 0.25,
                filename: `${invoice.invoice_number}.pdf`,
                image: { type: 'jpeg' as const, quality: 0.98 },
                html2canvas: { scale: 2 },
                jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' as const }
            };

            try {
                await html2pdf().set(opt).from(printContent as HTMLElement).save();
                setTimeout(() => window.close(), 1000);
            } catch (error) {
                console.error('PDF generation failed:', error);
            }
        }

        setIsDownloading(false);
    };

    return (
        <div className="min-h-screen bg-white dark:bg-card">
            <Head title={t('Purchase Invoice')} />

            {isDownloading && (
                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div className="bg-white dark:bg-card p-6 rounded-lg shadow-lg">
                        <div className="flex items-center space-x-3">
                            <div className="animate-spin rounded-full h-6 w-6 border-b-2 border-blue-600"></div>
                            <p className="text-lg font-semibold text-gray-700 dark:text-slate-300">{t('Generating PDF...')}</p>
                        </div>
                    </div>
                </div>
            )}

            <div className="invoice-container bg-white dark:bg-card max-w-4xl mx-auto p-8">
                {/* Header */}
                <div className="flex justify-between items-start mb-8">
                    <div className="w-1/2">
                        <h1 className="text-2xl font-bold mb-4">{getCompanySetting('company_name') || 'YOUR COMPANY'}</h1>
                        <div className="text-sm space-y-1">
                            {getCompanySetting('company_address') && <p>{getCompanySetting('company_address')}</p>}
                            {(getCompanySetting('company_city') || getCompanySetting('company_state') || getCompanySetting('company_zipcode')) && (
                                <p>
                                    {getCompanySetting('company_city')}{getCompanySetting('company_state') && `, ${getCompanySetting('company_state')}`} {getCompanySetting('company_zipcode')}
                                </p>
                            )}
                            {getCompanySetting('company_country') && <p>{getCompanySetting('company_country')}</p>}
                            {getCompanySetting('company_telephone') && <p>{t('Phone')}: {getCompanySetting('company_telephone')}</p>}
                            {getCompanySetting('company_email') && <p>{t('Email')}: {getCompanySetting('company_email')}</p>}
                            {getCompanySetting('registration_number') && <p>{t('Registration')}: {getCompanySetting('registration_number')}</p>}
                        </div>
                    </div>
                    <div className="text-right w-1/2">
                        <h2 className="text-2xl font-bold mb-2">{t('PURCHASE INVOICE')}</h2>
                        <p className="text-lg font-semibold">#{invoice.invoice_number}</p>
                        <div className="text-sm mt-2 space-y-1">
                            <p>{t('Date')}: {formatDate(invoice.invoice_date)}</p>
                            <p>{t('Due')}: {formatDate(invoice.due_date)}</p>
                            {invoice.supplier_invoice_number && <p>{t('Supplier Invoice Number')}: {invoice.supplier_invoice_number}</p>}
                            {invoice.purchase_order_number && <p>{t('Purchase Order Number')}: {invoice.purchase_order_number}</p>}
                        </div>
                    </div>
                </div>

                {/* Vendor Information */}
                <div className="flex justify-between mb-8">
                    <div className="w-1/2">
                        <h3 className="font-bold mb-3">{t('VENDOR')}</h3>
                        <div className="text-sm space-y-1">
                            <p className="font-semibold">
                                {invoice.vendor_details?.company_name || invoice.vendor?.name || '-'}
                            </p>
                            {(invoice.vendor_details?.contact_person_name || invoice.vendor?.name) && (
                                <p>
                                    {t('Contact Person')}: {invoice.vendor_details?.contact_person_name || invoice.vendor?.name}
                                </p>
                            )}
                            {vendorEmail && <p>{vendorEmail}</p>}
                            {billingLines.map((line, index) => <p key={index}>{line}</p>)}
                        </div>
                    </div>
                    <div className="text-right w-1/2">
                        <h3 className="font-bold mb-3">{t('SHIP TO')}</h3>
                        <div className="text-sm space-y-1">
                            {shippingLines.length > 0 ? (
                                shippingLines.map((line, index) => (
                                    <p key={index} className={index === 0 && invoice.vendor_details?.shipping_address?.name?.trim() ? 'font-semibold' : undefined}>{line}</p>
                                ))
                            ) : (
                                <p className="text-gray-500 dark:text-slate-400">{t('Same as vendor address')}</p>
                            )}
                        </div>
                    </div>
                </div>

                {/* Custom Fields Display */}
                {customFields && customFields.length > 0 && (
                    <div className="mb-8">
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                            {customFields.map((field) => (
                                <div key={field.id} className="space-y-1">
                                    <div className="font-semibold text-gray-700 dark:text-slate-300">{(field as any).label || (field as any).name || 'Custom Field'}:</div>
                                    <div className="text-gray-900 dark:text-slate-100">{field.component}</div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {/* Items Table */}
                <div className="mb-8">
                    <table className="w-full table-fixed">
                        <thead>
                            <tr className="border-b border-gray-300 dark:border-white/10">
                                <th className="text-left py-3 font-bold">{t('ITEM')}</th>
                                <th className="text-center py-3 font-bold">{t('QTY')}</th>
                                <th className="text-right py-3 font-bold">{t('PRICE')}</th>
                                <th className="text-right py-3 font-bold">{t('DISCOUNT')}</th>
                                <th className="text-right py-3 font-bold">{t('TAX')}</th>
                                <th className="text-right py-3 font-bold">{t('TOTAL')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {invoice.items?.map((item, index) => (
                                <tr key={index} className="page-break-inside-avoid">
                                    <td className="py-4">
                                        <div className="font-semibold">{item.product?.name || item.item_name}</div>
                                        {item.cost_centre && <div className="text-xs">{t('Cost Centre')}: {item.cost_centre.code} - {item.cost_centre.name}</div>}
                                        {item.project && <div className="text-xs">{t('Project')}: {item.project.code}</div>}
                                        {item.product?.sku && (
                                            <div className="text-xs text-gray-500 dark:text-slate-400">{t('SKU')}: {item.product.sku}</div>
                                        )}
                                        {item.description && <div className="mt-1 whitespace-pre-wrap text-xs text-gray-600 dark:text-slate-300">{item.description}</div>}
                                    </td>
                                    <td className="text-center py-4">{Number(item.quantity)}</td>
                                    <td className="text-right py-4">{money(item.unit_price)}</td>
                                    <td className="text-right py-4">
                                        <div className="text-sm">{lineDiscountLabel(item, money) ?? '-'}</div>
                                    </td>
                                    <td className="text-right py-4">
                                        {item.taxes && item.taxes.length > 0 ? (
                                            <>
                                                {item.taxes.map((tax, taxIndex) => (
                                                    <div key={taxIndex} className="text-sm">{tax.tax_name} ({tax.tax_rate}%)</div>
                                                ))}
                                                <div className="text-sm font-medium">{money(item.tax_amount)}</div>
                                            </>
                                        ) : item.tax_percentage > 0 ? (
                                            <>
                                                <div className="text-sm">{item.tax_percentage}%</div>
                                                <div className="text-sm font-medium">{money(item.tax_amount)}</div>
                                            </>
                                        ) : (
                                            <div className="text-sm">{t('No Tax')}</div>
                                        )}
                                    </td>
                                    <td className="text-right py-4 font-semibold">{money(item.total_amount)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {/* Summary */}
                <div className="flex justify-end mb-4 page-break-inside-avoid">
                    <div className="w-80 page-break-inside-avoid">
                        <div className="border border-gray-400 p-4 page-break-inside-avoid">
                            <div className="space-y-2">
                                <div className="flex justify-between">
                                    <span>{t('Subtotal')}:</span>
                                    <span>{money(invoice.subtotal)}</span>
                                </div>
                                {invoice.discount_amount > 0 && (
                                    <div className="flex justify-between">
                                        <span>{t('Discount')}:</span>
                                        <span>-{money(invoice.discount_amount)}</span>
                                    </div>
                                )}
                                {invoice.tax_amount > 0 && (
                                    <div className="flex justify-between">
                                        <span>{t('Tax')}:</span>
                                        <span>{money(invoice.tax_amount)}</span>
                                    </div>
                                )}
                                <div className="border-t border-gray-400 pt-2 mt-2">
                                    <div className="flex justify-between font-bold text-lg">
                                        <span>{t('TOTAL')}:</span>
                                        <DualCurrencyAmount amount={invoice.total_amount} currencyCode={invoice.currency_code} baseAmount={invoice.base_amount} baseCurrencyCode={invoice.base_currency_code} />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Footer */}
                <div className="border-t border-gray-400 pt-4 text-center">
                    {/* Signature Print Display */}
                    {signaturePrintButtons.length > 0 && signaturePrintButtons.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                    <p className="font-semibold">{t('PAYMENT TERMS')}: {invoice.payment_terms || t('Net 30 Days')}</p>
                    {invoice.cost_centre && <p className="text-sm">{t('Cost Centre')}: {invoice.cost_centre.code} - {invoice.cost_centre.name}</p>}
                    <p className="text-sm mt-2">{t('Thank you for your business!')}</p>
                </div>
            </div>

            <style>{`
                body {
                    -webkit-print-color-adjust: exact;
                    color-adjust: exact;
                    font-family: Arial, sans-serif;
                }

                @page {
                    margin: 0.5in;
                    size: A4;
                }

                .invoice-container {
                    max-width: 100%;
                    margin: 0;
                    box-shadow: none;
                }

                .page-break-inside-avoid {
                    page-break-inside: avoid;
                    break-inside: avoid;
                }

                @media print {
                    body {
                        background: white;
                    }

                    .invoice-container {
                        box-shadow: none;
                    }
                }
            `}</style>
        </div>
    );
}
