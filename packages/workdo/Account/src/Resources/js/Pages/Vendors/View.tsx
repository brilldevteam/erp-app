import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { Building2 } from 'lucide-react';
import { Vendor } from './types';
import { useFormFields } from '@/hooks/useFormFields';
import { formatCurrency, formatDate } from '@/utils/helpers';
import SavedPartyDocuments from '../Parties/SavedPartyDocuments';

interface ViewProps {
    vendor: Vendor;
}

export default function View({ vendor }: ViewProps) {
    const { t } = useTranslation();

    const customFields = useFormFields('getCustomFields', { ...vendor, module: 'Account', sub_module: 'Vendor', id: vendor.id }, () => {}, {}, 'view', t);

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader className="pb-4 border-b">
                <div className="flex items-center gap-3">
                    <div className="p-2 bg-primary/10 rounded-lg">
                        <Building2 className="h-5 w-5 text-primary" />
                    </div>
                    <div>
                        <DialogTitle className="text-xl font-semibold">{t('Vendor Details')}</DialogTitle>
                        <p className="text-sm text-muted-foreground">{vendor.company_name}</p>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto flex-1 p-4 space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Vendor Code')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.vendor_code}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Company Name')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.company_name}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Contact Person Name')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.contact_person_name || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Contact Person Email')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.contact_person_email || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Contact Person Mobile')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.contact_person_mobile || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Primary Email')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.primary_email || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Primary Mobile')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.primary_mobile || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Tax Number')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.tax_number || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Payment Terms')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.payment_terms || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('CR Number')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.cr_number || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Currency Code')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.currency_code || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Credit Limit')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.credit_limit ? `$${Number(vendor.credit_limit).toFixed(2)}` : '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('User')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.user?.name || '-'}</p>
                    </div>
                </div>

                {vendor.billing_address && (
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Billing Address')}</label>
                        <div className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">
                            {vendor.billing_address.address && <p>{vendor.billing_address.address}</p>}
                            {vendor.billing_address.city && <p>{vendor.billing_address.city}, {vendor.billing_address.state} {vendor.billing_address.zip_code}</p>}
                            {vendor.billing_address.country && <p>{vendor.billing_address.country}</p>}
                        </div>
                    </div>
                )}

                {vendor.shipping_address && !vendor.same_as_billing && (
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Shipping Address')}</label>
                        <div className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">
                            {vendor.shipping_address.address && <p>{vendor.shipping_address.address}</p>}
                            {vendor.shipping_address.city && <p>{vendor.shipping_address.city}, {vendor.shipping_address.state} {vendor.shipping_address.zip_code}</p>}
                            {vendor.shipping_address.country && <p>{vendor.shipping_address.country}</p>}
                        </div>
                    </div>
                )}

                {vendor.notes && (
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Notes')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{vendor.notes}</p>
                    </div>
                )}
                <SavedPartyDocuments partyType="vendors" partyId={vendor.id} attachments={vendor.attachments || []} />

                {vendor.project_contracts && vendor.project_contracts.length > 0 && (
                    <div className="space-y-3">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Project Contracts')}</label>
                        <div className="space-y-3">
                            {vendor.project_contracts.map((contract) => {
                                const amountPaid = Number(contract.amount_paid || 0);
                                const remaining = Number(contract.contract_value) - amountPaid;
                                return (
                                    <div key={contract.id} className="rounded-lg border p-3 text-sm">
                                        <div className="mb-2 flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <p className="font-medium">{contract.project?.name || t('Project')}</p>
                                                <p className="text-muted-foreground">{contract.scope_of_work}</p>
                                            </div>
                                            <span className="rounded-full bg-muted px-2 py-1 text-xs">
                                                {contract.type === 'main' ? t('Main Contractor') : t('Subcontractor')}
                                            </span>
                                        </div>
                                        <div className="grid grid-cols-2 gap-2 md:grid-cols-4">
                                            <div><p className="text-muted-foreground">{t('Contract Value')}</p><p>{formatCurrency(contract.contract_value)}</p></div>
                                            <div><p className="text-muted-foreground">{t('Amount Paid')}</p><p>{formatCurrency(amountPaid)}</p></div>
                                            <div><p className="text-muted-foreground">{t('Remaining Balance')}</p><p className={remaining < 0 ? 'font-medium text-destructive' : ''}>{formatCurrency(remaining)}</p></div>
                                            <div><p className="text-muted-foreground">{t('Completion Date')}</p><p>{formatDate(contract.completion_date)}</p></div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}

                {/* Custom Fields */}
                {customFields && customFields.length > 0 && (
                    <div className="grid grid-cols-1 md:grid-cols-1 gap-4">
                        {customFields.map((field, index) => (
                            <div key={index} className="space-y-2">
                                <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{field.label}</label>
                                <div className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">
                                    {field.component}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </DialogContent>
    );
}
