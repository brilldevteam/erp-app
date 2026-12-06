import React, { useEffect, useRef, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import html2pdf from 'html2pdf.js';
import { formatDate, formatAdminCurrency } from '@/utils/helpers';

interface Props {
    order: any;
    companyAllSetting: any;
    [key: string]: any;
}

export default function Receipt() {
    const { t } = useTranslation();
    const pageProps = usePage<Props>().props;
    const { order, companyAllSetting } = pageProps;
    const [isDownloading, setIsDownloading] = useState(false);
    const downloadInitiatedRef = useRef(false);

    useEffect(() => {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('download') === 'pdf' && !downloadInitiatedRef.current) {
            downloadInitiatedRef.current = true;
            setTimeout(() => downloadPDF(), 500);
        }
    }, []);

    const downloadPDF = async () => {
        if (isDownloading) return;
        setIsDownloading(true);

        const content = document.querySelector('.receipt-container');
        if (content) {
            const opt = {
                margin: 0.3,
                filename: `order-receipt-${order.order_id}.pdf`,
                image: { type: 'jpeg' as const, quality: 0.98 },
                html2canvas: { scale: 2 },
                jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' as const },
            };
            try {
                await html2pdf().set(opt).from(content as HTMLElement).save();
                setTimeout(() => window.close(), 1000);
            } catch (error) {
                console.error('PDF generation failed:', error);
            }
        }

        setIsDownloading(false);
    };

    const discountAmount = parseFloat(order.discount_amount || '0');
    const subtotal = parseFloat(order.price) + discountAmount;
    const hasDiscount = discountAmount > 0;
    const coupon = order.total_coupon_used?.coupon_detail;
    const plan = order.plan;

    return (
        <div style={{ minHeight: '100vh', backgroundColor: '#f9fafb', display: 'flex', alignItems: 'flex-start', justifyContent: 'center', padding: '32px 16px' }}>
            <Head title={t('Order Receipt')} />

            {isDownloading && (
                <div style={{ position: 'fixed', inset: 0, backgroundColor: 'rgba(0,0,0,0.5)', display: 'flex', alignItems: 'center', justifyContent: 'center', zIndex: 50 }}>
                    <div style={{ backgroundColor: '#fff', padding: '24px', borderRadius: '8px', boxShadow: '0 4px 24px rgba(0,0,0,0.15)', display: 'flex', alignItems: 'center', gap: '12px' }}>
                        <div className="animate-spin" style={{ width: '24px', height: '24px', border: '3px solid #e5e7eb', borderTopColor: '#2563eb', borderRadius: '50%' }} />
                        <p style={{ fontWeight: 600 }}>{t('Generating PDF...')}</p>
                    </div>
                </div>
            )}

            <div className="receipt-container" style={{ backgroundColor: '#fff', width: '100%', maxWidth: '680px', padding: '40px', boxShadow: '0 1px 3px rgba(0,0,0,0.1)', fontFamily: 'Arial, sans-serif', fontSize: '14px', lineHeight: '1.6' }}>

                {/* Header */}
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: '32px' }}>
                    <div style={{ maxWidth: '55%' }}>
                        {companyAllSetting?.company_name && (
                            <>
                                <div style={{ fontWeight: 700, fontSize: '16px', marginBottom: '8px' }}>
                                    {companyAllSetting.company_name}
                                </div>
                                <div style={{ fontSize: '12px', lineHeight: '1.8' }}>
                                    {companyAllSetting.company_address && <div>{companyAllSetting.company_address}</div>}
                                    {(companyAllSetting.company_city || companyAllSetting.company_state) && (
                                        <div>
                                            {companyAllSetting.company_city}
                                            {companyAllSetting.company_state && `, ${companyAllSetting.company_state}`}
                                            {companyAllSetting.company_zipcode && ` ${companyAllSetting.company_zipcode}`}
                                        </div>
                                    )}
                                    {companyAllSetting.company_country && <div>{companyAllSetting.company_country}</div>}
                                    {companyAllSetting.company_email && <div>{companyAllSetting.company_email}</div>}
                                    {companyAllSetting.company_telephone && <div>{companyAllSetting.company_telephone}</div>}
                                </div>
                            </>
                        )}
                    </div>

                    <div style={{ textAlign: 'right' }}>
                        <div style={{ fontSize: '24px', fontWeight: 800, marginBottom: '12px' }}>
                            {t('RECEIPT')}
                        </div>
                        <div style={{ fontSize: '13px' }}>
                            <div><strong>{t('Receipt')}:</strong> #{order.order_id}</div>
                            <div><strong>{t('Date')}:</strong> {formatDate(order.created_at, pageProps)}</div>
                        </div>
                    </div>
                </div>

                <div style={{ borderTop: '1px solid #e5e7eb', marginBottom: '24px' }} />

                {/* Customer Info */}
                {(order.name || order.email) && (
                    <>
                        <div style={{ marginBottom: '24px' }}>
                            <div style={{ fontWeight: 700, fontSize: '12px', marginBottom: '8px', textTransform: 'uppercase', letterSpacing: '0.05em' }}>{t('Customer')}</div>
                            {order.name && <div style={{ fontWeight: 600 }}>{order.name}</div>}
                            {order.email && <div style={{ fontSize: '12px' }}>{order.email}</div>}
                        </div>
                        <div style={{ borderTop: '1px solid #e5e7eb', marginBottom: '24px' }} />
                    </>
                )}

                {/* Order Details */}
                <div style={{ marginBottom: '24px' }}>
                    <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: '13px' }}>
                        <thead>
                            <tr>
                                <th style={{ textAlign: 'left', padding: '8px 0', fontWeight: 700, fontSize: '12px', borderBottom: '2px solid #e5e7eb', textTransform: 'uppercase', letterSpacing: '0.05em' }}>{t('Description')}</th>
                                <th style={{ textAlign: 'right', padding: '8px 0', fontWeight: 700, fontSize: '12px', borderBottom: '2px solid #e5e7eb', textTransform: 'uppercase', letterSpacing: '0.05em', width: '140px' }}>{t('Amount')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {plan ? (
                                <tr>
                                    <td style={{ padding: '12px 0', borderBottom: '1px solid #f3f4f6' }}>
                                        <div style={{ fontWeight: 600 }}>{order.plan_name}</div>
                                        {plan.description && <div style={{ fontSize: '12px', marginTop: '4px' }}>{plan.description}</div>}
                                    </td>
                                    <td style={{ padding: '12px 0', borderBottom: '1px solid #f3f4f6', textAlign: 'right', fontWeight: 600 }}>
                                        {plan.free_plan ? formatAdminCurrency('0', pageProps) : formatAdminCurrency(plan.package_price_monthly, pageProps)}
                                    </td>
                                </tr>
                            ) : (
                                <tr>
                                    <td style={{ padding: '12px 0', borderBottom: '1px solid #f3f4f6' }}>
                                        <div style={{ fontWeight: 600 }}>{order.plan_name}</div>
                                    </td>
                                    <td style={{ padding: '12px 0', borderBottom: '1px solid #f3f4f6', textAlign: 'right', fontWeight: 600 }}>—</td>
                                </tr>
                            )}

                            {hasDiscount && (
                                <tr>
                                    <td style={{ padding: '12px 0', borderBottom: '1px solid #f3f4f6' }}>
                                        {coupon ? (
                                            <>
                                                {t('Coupon Discount')} <span style={{ fontSize: '11px', fontWeight: 600 }}>({coupon.code})</span>
                                                {coupon.name && coupon.name !== coupon.code && <div style={{ fontSize: '12px', marginTop: '2px' }}>{coupon.name}</div>}
                                            </>
                                        ) : (
                                            t('Discount')
                                        )}
                                    </td>
                                    <td style={{ padding: '12px 0', borderBottom: '1px solid #f3f4f6', textAlign: 'right', fontWeight: 600 }}>
                                        -{formatAdminCurrency(order.discount_amount, pageProps)}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Summary */}
                <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: '32px' }}>
                    <div style={{ width: '260px' }}>
                        {hasDiscount && (
                            <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '6px', fontSize: '13px' }}>
                                <span>{t('Subtotal')}</span>
                                <span>{formatAdminCurrency(subtotal.toString(), pageProps)}</span>
                            </div>
                        )}
                        {hasDiscount && (
                            <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '6px', fontSize: '13px' }}>
                                <span>{t('Discount')}</span>
                                <span>-{formatAdminCurrency(order.discount_amount, pageProps)}</span>
                            </div>
                        )}
                        <div style={{ display: 'flex', justifyContent: 'space-between', fontWeight: 700, fontSize: '15px', paddingTop: '12px', borderTop: '2px solid #e5e7eb', marginTop: '8px' }}>
                            <span>{t('Total')}</span>
                            <span>{formatAdminCurrency(order.price, pageProps)}</span>
                        </div>
                    </div>
                </div>

                {/* Payment Info */}
                {(order.payment_type || order.txn_id) && (
                    <>
                        <div style={{ borderTop: '1px solid #e5e7eb', marginBottom: '24px' }} />
                        <div style={{ marginBottom: '24px' }}>
                            <div style={{ fontWeight: 700, fontSize: '12px', marginBottom: '8px', textTransform: 'uppercase', letterSpacing: '0.05em' }}>{t('Payment')}</div>
                            {order.payment_type && <div style={{ fontSize: '13px' }}><strong>{t('Method')}:</strong> {order.payment_type}</div>}
                            {order.txn_id && <div style={{ fontSize: '12px', marginTop: '4px' }}><strong>{t('Transaction')}:</strong> <span style={{ fontFamily: 'monospace' }}>{order.txn_id}</span></div>}
                        </div>
                    </>
                )}

                {/* Footer */}
                <div style={{ borderTop: '1px solid #e5e7eb', paddingTop: '24px', textAlign: 'center', fontSize: '12px' }}>
                    <div>{t('Thank you for your purchase!')}</div>
                </div>
            </div>

            <style>{`
                @media print {
                    body { background: white; }
                    .receipt-container { box-shadow: none !important; }
                }
                @page { margin: 0.5in; size: A4; }
                .animate-spin {
                    animation: spin 0.8s linear infinite;
                }
                @keyframes spin {
                    from { transform: rotate(0deg); }
                    to   { transform: rotate(360deg); }
                }
            `}</style>
        </div>
    );
}
