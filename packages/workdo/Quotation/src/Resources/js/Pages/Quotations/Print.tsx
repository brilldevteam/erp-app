import React, { useEffect, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import html2pdf from 'html2pdf.js';
import { formatCurrency, formatDate, getCompanySetting } from '@/utils/helpers';
import { Quotation } from './types';
import { useFormFields } from '@/hooks/useFormFields';
import { usePageButtons } from '@/hooks/usePageButtons';

interface PrintProps {
    quotation: Quotation;
    [key: string]: any;
}

export default function Print() {
    const { t } = useTranslation();
    const { quotation } = usePage<PrintProps>().props;
    const [isDownloading, setIsDownloading] = useState(false);
    const [fieldsLoaded, setFieldsLoaded] = useState(false);

    const urlParams = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : new URLSearchParams();
    const isRTL = urlParams.get('direction') === 'rtl' ||
                  urlParams.get('rtl') === '1' ||
                  (typeof document !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl')));

    // signature    
    const signaturePrintButtons = usePageButtons('signaturePrintBtn', {
        invoice: quotation,
        invoiceType: 'quotation'
    });

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...quotation, module: 'Quotation', sub_module: 'Quotation', id: quotation.id }, () => { }, {}, 'view', t);

    useEffect(() => {
        // Set fields loaded when custom fields are available
        if (customFields && customFields.length >= 0) {
            setFieldsLoaded(true);
        }
    }, [customFields]);

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.get('download') === 'pdf') {
            setTimeout(() => downloadPDF(), 2000);
        }
    }, []);

    const downloadPDF = async () => {
        setIsDownloading(true);

        const printContent = document.querySelector('.quotation-container');
        if (printContent) {
            const opt = {
                margin: 0.25,
                filename: `quotation-${quotation.quotation_number}.pdf`,
                image: { type: 'jpeg' as const, quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, logging: false },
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
        <div className="min-h-screen bg-white">
            <Head title={t('Quotation')} />

            {isDownloading && (
                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div className="bg-white p-6 rounded-lg shadow-lg">
                        <div className="flex items-center space-x-3">
                            <div className="animate-spin rounded-full h-6 w-6 border-b-2 border-blue-600"></div>
                            <p className="text-lg font-semibold text-gray-700">{t('Generating PDF...')}</p>
                        </div>
                    </div>
                </div>
            )}

            <div className="quotation-container bg-white max-w-4xl mx-auto p-12">
                {/* Header: Company & Quotation Details */}
                <table style={{ width: '100%', marginBottom: '40px', borderCollapse: 'collapse' }}>
                    <tbody>
                        <tr>
                            {isRTL ? (
                                <>
                                    {/* Left in RTL: Quotation details */}
                                    <td style={{ width: '50%', verticalAlign: 'top', textAlign: 'left' }}>
                                        <h2 style={{ fontSize: '24px', fontWeight: 'bold', marginBottom: '8px', color: '#111827' }}>{t('QUOTATION')}</h2>
                                        <p style={{ fontSize: '18px', fontWeight: '600', color: '#111827' }}>#{quotation.quotation_number}</p>
                                        <div style={{ fontSize: '14px', marginTop: '8px', color: '#374151', lineHeight: '1.6' }}>
                                            <p>{t('Date')}: {formatDate(quotation.quotation_date)}</p>
                                            <p>{t('Due Date')}: {formatDate(quotation.due_date)}</p>
                                        </div>
                                    </td>
                                    {/* Right in RTL: Company info */}
                                    <td style={{ width: '50%', verticalAlign: 'top', textAlign: 'right' }}>
                                        <h1 style={{ fontSize: '24px', fontWeight: 'bold', marginBottom: '12px', color: '#111827' }}>{getCompanySetting('company_name') || 'YOUR COMPANY'}</h1>
                                        <div style={{ fontSize: '14px', color: '#374151', lineHeight: '1.6' }}>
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
                                    </td>
                                </>
                            ) : (
                                <>
                                    {/* Left in LTR: Company info */}
                                    <td style={{ width: '50%', verticalAlign: 'top', textAlign: 'left' }}>
                                        <h1 style={{ fontSize: '24px', fontWeight: 'bold', marginBottom: '12px', color: '#111827' }}>{getCompanySetting('company_name') || 'YOUR COMPANY'}</h1>
                                        <div style={{ fontSize: '14px', color: '#374151', lineHeight: '1.6' }}>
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
                                    </td>
                                    {/* Right in LTR: Quotation details */}
                                    <td style={{ width: '50%', verticalAlign: 'top', textAlign: 'right' }}>
                                        <h2 style={{ fontSize: '24px', fontWeight: 'bold', marginBottom: '8px', color: '#111827' }}>{t('QUOTATION')}</h2>
                                        <p style={{ fontSize: '18px', fontWeight: '600', color: '#111827' }}>#{quotation.quotation_number}</p>
                                        <div style={{ fontSize: '14px', marginTop: '8px', color: '#374151', lineHeight: '1.6' }}>
                                            <p>{t('Date')}: {formatDate(quotation.quotation_date)}</p>
                                            <p>{t('Due Date')}: {formatDate(quotation.due_date)}</p>
                                        </div>
                                    </td>
                                </>
                            )}
                        </tr>
                    </tbody>
                </table>

                {/* Addresses: Quote To & Ship To */}
                <table style={{ width: '100%', marginBottom: '40px', borderCollapse: 'collapse' }}>
                    <tbody>
                        <tr>
                            {isRTL ? (
                                <>
                                    {/* Left in RTL: Ship To */}
                                    <td style={{ width: '50%', verticalAlign: 'top', textAlign: 'left' }}>
                                        <h3 style={{ fontWeight: 'bold', marginBottom: '12px', fontSize: '14px', color: '#111827' }}>{t('SHIP TO')}</h3>
                                        <div style={{ fontSize: '14px', color: '#374151', lineHeight: '1.6' }}>
                                            {quotation.customer_details?.shipping_address ? (
                                                <>
                                                    <p style={{ fontWeight: '600', color: '#111827' }}>{quotation.customer_details.shipping_address.name}</p>
                                                    <p>{quotation.customer_details.shipping_address.address_line_1}</p>
                                                    <p>{quotation.customer_details.shipping_address.city}, {quotation.customer_details.shipping_address.state} {quotation.customer_details.shipping_address.zip_code}</p>
                                                </>
                                            ) : (
                                                <p style={{ color: '#6b7280' }}>{t('Same as billing address')}</p>
                                            )}
                                        </div>
                                    </td>
                                    {/* Right in RTL: Quote To */}
                                    <td style={{ width: '50%', verticalAlign: 'top', textAlign: 'right' }}>
                                        <h3 style={{ fontWeight: 'bold', marginBottom: '12px', fontSize: '14px', color: '#111827' }}>{t('QUOTE TO')}</h3>
                                        <div style={{ fontSize: '14px', color: '#374151', lineHeight: '1.6' }}>
                                            <p style={{ fontWeight: '600', color: '#111827' }}>{quotation.customer?.name}</p>
                                            <p>{quotation.customer?.email}</p>
                                            {quotation.customer_details?.billing_address && (
                                                <>
                                                    <p>{quotation.customer_details.billing_address.name}</p>
                                                    <p>{quotation.customer_details.billing_address.address_line_1}</p>
                                                    <p>{quotation.customer_details.billing_address.city}, {quotation.customer_details.billing_address.state} {quotation.customer_details.billing_address.zip_code}</p>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                </>
                            ) : (
                                <>
                                    {/* Left in LTR: Quote To */}
                                    <td style={{ width: '50%', verticalAlign: 'top', textAlign: 'left' }}>
                                        <h3 style={{ fontWeight: 'bold', marginBottom: '12px', fontSize: '14px', color: '#111827' }}>{t('QUOTE TO')}</h3>
                                        <div style={{ fontSize: '14px', color: '#374151', lineHeight: '1.6' }}>
                                            <p style={{ fontWeight: '600', color: '#111827' }}>{quotation.customer?.name}</p>
                                            <p>{quotation.customer?.email}</p>
                                            {quotation.customer_details?.billing_address && (
                                                <>
                                                    <p>{quotation.customer_details.billing_address.name}</p>
                                                    <p>{quotation.customer_details.billing_address.address_line_1}</p>
                                                    <p>{quotation.customer_details.billing_address.city}, {quotation.customer_details.billing_address.state} {quotation.customer_details.billing_address.zip_code}</p>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                    {/* Right in LTR: Ship To */}
                                    <td style={{ width: '50%', verticalAlign: 'top', textAlign: 'right' }}>
                                        <h3 style={{ fontWeight: 'bold', marginBottom: '12px', fontSize: '14px', color: '#111827' }}>{t('SHIP TO')}</h3>
                                        <div style={{ fontSize: '14px', color: '#374151', lineHeight: '1.6' }}>
                                            {quotation.customer_details?.shipping_address ? (
                                                <>
                                                    <p style={{ fontWeight: '600', color: '#111827' }}>{quotation.customer_details.shipping_address.name}</p>
                                                    <p>{quotation.customer_details.shipping_address.address_line_1}</p>
                                                    <p>{quotation.customer_details.shipping_address.city}, {quotation.customer_details.shipping_address.state} {quotation.customer_details.shipping_address.zip_code}</p>
                                                </>
                                            ) : (
                                                <p style={{ color: '#6b7280' }}>{t('Same as billing address')}</p>
                                            )}
                                        </div>
                                    </td>
                                </>
                            )}
                        </tr>
                    </tbody>
                </table>

                {/* Custom Fields Display */}
                {customFields && customFields.length > 0 && (
                    <div style={{ marginBottom: '32px' }}>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm" style={{ textAlign: isRTL ? 'right' : 'left' }}>
                            {customFields.map((field) => (
                                <div key={field.id} className="space-y-1">
                                    <div className="font-semibold text-gray-700">{(field as any).name || (field as any).label || ''}:</div>
                                    <div className="text-gray-900">{field.component}</div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {/* Items Table */}
                <table style={{ width: '100%', borderCollapse: 'collapse', marginBottom: '32px' }}>
                    <thead>
                        <tr style={{ borderBottom: '2px solid #e5e7eb' }}>
                            {isRTL ? (
                                <>
                                    <th style={{ textAlign: 'left', padding: '12px 8px', fontWeight: 'bold', width: '15%', fontSize: '13px', color: '#111827' }}>{t('TOTAL')}</th>
                                    <th style={{ textAlign: 'left', padding: '12px 8px', fontWeight: 'bold', width: '15%', fontSize: '13px', color: '#111827' }}>{t('TAX')}</th>
                                    <th style={{ textAlign: 'left', padding: '12px 8px', fontWeight: 'bold', width: '14%', fontSize: '13px', color: '#111827' }}>{t('DISCOUNT')}</th>
                                    <th style={{ textAlign: 'left', padding: '12px 8px', fontWeight: 'bold', width: '14%', fontSize: '13px', color: '#111827' }}>{t('PRICE')}</th>
                                    <th style={{ textAlign: 'center', padding: '12px 8px', fontWeight: 'bold', width: '10%', fontSize: '13px', color: '#111827' }}>{t('QTY')}</th>
                                    <th style={{ textAlign: 'right', padding: '12px 8px', fontWeight: 'bold', width: '32%', fontSize: '13px', color: '#111827' }}>{t('ITEM')}</th>
                                </>
                            ) : (
                                <>
                                    <th style={{ textAlign: 'left', padding: '12px 8px', fontWeight: 'bold', width: '32%', fontSize: '13px', color: '#111827' }}>{t('ITEM')}</th>
                                    <th style={{ textAlign: 'center', padding: '12px 8px', fontWeight: 'bold', width: '10%', fontSize: '13px', color: '#111827' }}>{t('QTY')}</th>
                                    <th style={{ textAlign: 'right', padding: '12px 8px', fontWeight: 'bold', width: '14%', fontSize: '13px', color: '#111827' }}>{t('PRICE')}</th>
                                    <th style={{ textAlign: 'right', padding: '12px 8px', fontWeight: 'bold', width: '14%', fontSize: '13px', color: '#111827' }}>{t('DISCOUNT')}</th>
                                    <th style={{ textAlign: 'right', padding: '12px 8px', fontWeight: 'bold', width: '15%', fontSize: '13px', color: '#111827' }}>{t('TAX')}</th>
                                    <th style={{ textAlign: 'right', padding: '12px 8px', fontWeight: 'bold', width: '15%', fontSize: '13px', color: '#111827' }}>{t('TOTAL')}</th>
                                </>
                            )}
                        </tr>
                    </thead>
                    <tbody>
                        {quotation.items?.map((item, index) => (
                            <tr key={index} className="page-break-inside-avoid" style={{ borderBottom: '1px solid #f3f4f6' }}>
                                {isRTL ? (
                                    <>
                                        <td style={{ textAlign: 'left', padding: '14px 8px', fontWeight: '600', fontSize: '13px', color: '#111827' }}>{formatCurrency(item.total_amount)}</td>
                                        <td style={{ textAlign: 'left', padding: '14px 8px' }}>
                                            {item.taxes && item.taxes.length > 0 ? (
                                                <>
                                                    {item.taxes.map((tax, taxIndex) => (
                                                        <div key={taxIndex} style={{ fontSize: '12px', color: '#4b5563' }}>{tax.tax_name} ({tax.tax_rate}%)</div>
                                                    ))}
                                                    <div style={{ fontSize: '12px', fontWeight: '500', color: '#111827' }}>{formatCurrency(item.tax_amount)}</div>
                                                </>
                                            ) : item.tax_percentage > 0 ? (
                                                <>
                                                    <div style={{ fontSize: '12px', color: '#4b5563' }}>{item.tax_percentage}%</div>
                                                    <div style={{ fontSize: '12px', fontWeight: '500', color: '#111827' }}>{formatCurrency(item.tax_amount)}</div>
                                                </>
                                            ) : (
                                                <div style={{ fontSize: '12px', color: '#6b7280' }}>0%</div>
                                            )}
                                        </td>
                                        <td style={{ textAlign: 'left', padding: '14px 8px' }}>
                                            {item.discount_percentage > 0 ? (
                                                <>
                                                    <div style={{ fontSize: '12px', color: '#4b5563' }}>{item.discount_percentage}%</div>
                                                    <div style={{ fontSize: '12px', fontWeight: '500', color: '#111827' }}>-{formatCurrency(item.discount_amount)}</div>
                                                </>
                                            ) : (
                                                <div style={{ fontSize: '12px', color: '#6b7280' }}>0%</div>
                                            )}
                                        </td>
                                        <td style={{ textAlign: 'left', padding: '14px 8px', fontSize: '13px', color: '#111827' }}>{formatCurrency(item.unit_price)}</td>
                                        <td style={{ textAlign: 'center', padding: '14px 8px', fontSize: '13px', color: '#111827' }}>{item.quantity}</td>
                                        <td style={{ textAlign: 'right', padding: '14px 8px' }}>
                                            <div style={{ fontWeight: '600', color: '#111827', fontSize: '13px' }}>{item.product?.name}</div>
                                            {item.product?.sku && (
                                                <div style={{ fontSize: '11px', color: '#6b7280' }}>{t('SKU')}: {item.product.sku}</div>
                                            )}
                                        </td>
                                    </>
                                ) : (
                                    <>
                                        <td style={{ textAlign: 'left', padding: '14px 8px' }}>
                                            <div style={{ fontWeight: '600', color: '#111827', fontSize: '13px' }}>{item.product?.name}</div>
                                            {item.product?.sku && (
                                                <div style={{ fontSize: '11px', color: '#6b7280' }}>{t('SKU')}: {item.product.sku}</div>
                                            )}
                                        </td>
                                        <td style={{ textAlign: 'center', padding: '14px 8px', fontSize: '13px', color: '#111827' }}>{item.quantity}</td>
                                        <td style={{ textAlign: 'right', padding: '14px 8px', fontSize: '13px', color: '#111827' }}>{formatCurrency(item.unit_price)}</td>
                                        <td style={{ textAlign: 'right', padding: '14px 8px' }}>
                                            {item.discount_percentage > 0 ? (
                                                <>
                                                    <div style={{ fontSize: '12px', color: '#4b5563' }}>{item.discount_percentage}%</div>
                                                    <div style={{ fontSize: '12px', fontWeight: '500', color: '#111827' }}>-{formatCurrency(item.discount_amount)}</div>
                                                </>
                                            ) : (
                                                <div style={{ fontSize: '12px', color: '#6b7280' }}>0%</div>
                                            )}
                                        </td>
                                        <td style={{ textAlign: 'right', padding: '14px 8px' }}>
                                            {item.taxes && item.taxes.length > 0 ? (
                                                <>
                                                    {item.taxes.map((tax, taxIndex) => (
                                                        <div key={taxIndex} style={{ fontSize: '12px', color: '#4b5563' }}>{tax.tax_name} ({tax.tax_rate}%)</div>
                                                    ))}
                                                    <div style={{ fontSize: '12px', fontWeight: '500', color: '#111827' }}>{formatCurrency(item.tax_amount)}</div>
                                                </>
                                            ) : item.tax_percentage > 0 ? (
                                                <>
                                                    <div style={{ fontSize: '12px', color: '#4b5563' }}>{item.tax_percentage}%</div>
                                                    <div style={{ fontSize: '12px', fontWeight: '500', color: '#111827' }}>{formatCurrency(item.tax_amount)}</div>
                                                </>
                                            ) : (
                                                <div style={{ fontSize: '12px', color: '#6b7280' }}>0%</div>
                                            )}
                                        </td>
                                        <td style={{ textAlign: 'right', padding: '14px 8px', fontWeight: '600', fontSize: '13px', color: '#111827' }}>{formatCurrency(item.total_amount)}</td>
                                    </>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>

                {/* Summary Totals Calculation Box */}
                <table style={{ width: '100%', marginBottom: '32px', borderCollapse: 'collapse' }}>
                    <tbody>
                        <tr>
                            {isRTL ? (
                                <>
                                    <td style={{ width: '300px', verticalAlign: 'top' }}>
                                        <div style={{ border: '1px solid #d1d5db', padding: '16px', borderRadius: '6px' }}>
                                            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                                                <tbody>
                                                    <tr>
                                                        <td style={{ textAlign: 'right', padding: '4px 0', fontSize: '14px', color: '#374151' }}>{t('Subtotal')}:</td>
                                                        <td style={{ textAlign: 'left', padding: '4px 0', fontSize: '14px', color: '#111827' }}>{formatCurrency(quotation.subtotal)}</td>
                                                    </tr>
                                                    {quotation.discount_amount > 0 && (
                                                        <tr>
                                                            <td style={{ textAlign: 'right', padding: '4px 0', fontSize: '14px', color: '#374151' }}>{t('Discount')}:</td>
                                                            <td style={{ textAlign: 'left', padding: '4px 0', fontSize: '14px', color: '#111827' }}>-{formatCurrency(quotation.discount_amount)}</td>
                                                        </tr>
                                                    )}
                                                    {quotation.tax_amount > 0 && (
                                                        <tr>
                                                            <td style={{ textAlign: 'right', padding: '4px 0', fontSize: '14px', color: '#374151' }}>{t('Tax')}:</td>
                                                            <td style={{ textAlign: 'left', padding: '4px 0', fontSize: '14px', color: '#111827' }}>{formatCurrency(quotation.tax_amount)}</td>
                                                        </tr>
                                                    )}
                                                    <tr style={{ borderTop: '1px solid #d1d5db' }}>
                                                        <td style={{ textAlign: 'right', paddingTop: '8px', fontSize: '15px', fontWeight: 'bold', color: '#111827' }}>{t('TOTAL')}:</td>
                                                        <td style={{ textAlign: 'left', paddingTop: '8px', fontSize: '15px', fontWeight: 'bold', color: '#111827' }}>{formatCurrency(quotation.total_amount)}</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                    <td></td>
                                </>
                            ) : (
                                <>
                                    <td></td>
                                    <td style={{ width: '300px', verticalAlign: 'top' }}>
                                        <div style={{ border: '1px solid #d1d5db', padding: '16px', borderRadius: '6px' }}>
                                            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                                                <tbody>
                                                    <tr>
                                                        <td style={{ textAlign: 'left', padding: '4px 0', fontSize: '14px', color: '#374151' }}>{t('Subtotal')}:</td>
                                                        <td style={{ textAlign: 'right', padding: '4px 0', fontSize: '14px', color: '#111827' }}>{formatCurrency(quotation.subtotal)}</td>
                                                    </tr>
                                                    {quotation.discount_amount > 0 && (
                                                        <tr>
                                                            <td style={{ textAlign: 'left', padding: '4px 0', fontSize: '14px', color: '#374151' }}>{t('Discount')}:</td>
                                                            <td style={{ textAlign: 'right', padding: '4px 0', fontSize: '14px', color: '#111827' }}>-{formatCurrency(quotation.discount_amount)}</td>
                                                        </tr>
                                                    )}
                                                    {quotation.tax_amount > 0 && (
                                                        <tr>
                                                            <td style={{ textAlign: 'left', padding: '4px 0', fontSize: '14px', color: '#374151' }}>{t('Tax')}:</td>
                                                            <td style={{ textAlign: 'right', padding: '4px 0', fontSize: '14px', color: '#111827' }}>{formatCurrency(quotation.tax_amount)}</td>
                                                        </tr>
                                                    )}
                                                    <tr style={{ borderTop: '1px solid #d1d5db' }}>
                                                        <td style={{ textAlign: 'left', paddingTop: '8px', fontSize: '15px', fontWeight: 'bold', color: '#111827' }}>{t('TOTAL')}:</td>
                                                        <td style={{ textAlign: 'right', paddingTop: '8px', fontSize: '15px', fontWeight: 'bold', color: '#111827' }}>{formatCurrency(quotation.total_amount)}</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </>
                            )}
                        </tr>
                    </tbody>
                </table>

                {/* Notes */}
                {quotation.notes && (
                    <div style={{ marginBottom: '24px', padding: '12px 16px', backgroundColor: '#f9fafb', borderRadius: '6px', border: '1px solid #e5e7eb', textAlign: isRTL ? 'right' : 'left' }}>
                        <p style={{ fontWeight: '600', color: '#111827', fontSize: '13px', marginBottom: '4px' }}>{t('Notes')}:</p>
                        <p style={{ fontSize: '13px', color: '#4b5563', lineHeight: '1.5' }}>{quotation.notes}</p>
                    </div>
                )}

                {/* Footer */}
                <div style={{ borderTop: '1px solid #d1d5db', paddingTop: '24px', textAlign: 'center' }}>
                    {/* Signature */}
                    {signaturePrintButtons.length > 0 && signaturePrintButtons.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                    <p style={{ fontWeight: '600', color: '#111827', fontSize: '14px' }}>{t('PAYMENT TERMS')}: {quotation.payment_terms || t('Net 30 Days')}</p>
                    <p style={{ fontSize: '13px', marginTop: '6px', color: '#4b5563' }}>{t('Thank you for your business!')}</p>
                </div>
            </div>

            <style>{`
                body {
                    -webkit-print-color-adjust: exact;
                    color-adjust: exact;
                }

                @page {
                    margin: 0.25in;
                    size: A4;
                }

                .quotation-container {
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

                    .quotation-container {
                        box-shadow: none;
                    }
                }
            `}</style>
        </div>
    );
}