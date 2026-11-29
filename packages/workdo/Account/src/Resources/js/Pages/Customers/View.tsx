import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { Building2 } from 'lucide-react';
import { Customer } from './types';
import { useFormFields } from '@/hooks/useFormFields';
import { AddressDisplay } from '@/components/address-display';
import SavedPartyDocuments from '../Parties/SavedPartyDocuments';

interface ViewProps {
    customer: Customer;
}

export default function View({ customer }: ViewProps) {
    const { t } = useTranslation();

    const customFields = useFormFields('getCustomFields', { ...customer, module: 'Account', sub_module: 'Customer', id: customer.id }, () => { }, {}, 'view', t);

    return (
        <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
            <DialogHeader className="pb-4 border-b">
                <div className="flex items-center gap-3">
                    <div className="p-2 bg-primary/10 rounded-lg">
                        <Building2 className="h-5 w-5 text-primary" />
                    </div>
                    <div>
                        <DialogTitle className="text-xl font-semibold">{t('Customer Details')}</DialogTitle>
                        <p className="text-sm text-muted-foreground">{customer.company_name}</p>
                    </div>
                </div>
            </DialogHeader>

            <div className="overflow-y-auto flex-1 p-4 space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Customer Code')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.customer_code}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Company Name')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.company_name}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Contact Person Name')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.contact_person_name || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Contact Person Email')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.contact_person_email || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Contact Person Mobile')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.contact_person_mobile || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Tax Number')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.tax_number || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Payment Terms')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.payment_terms || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('CR Number')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.cr_number || '-'}</p>
                    </div>
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('User')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.user?.name || '-'}</p>
                    </div>
                </div>

                {customer.billing_address && (
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Billing Address')}</label>
                        <AddressDisplay address={customer.billing_address} className="rounded bg-gray-50 dark:bg-white/5 p-2 text-sm text-gray-900 dark:text-slate-100" />
                    </div>
                )}

                {customer.shipping_address && !customer.same_as_billing && (
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Shipping Address')}</label>
                        <AddressDisplay address={customer.shipping_address} className="rounded bg-gray-50 dark:bg-white/5 p-2 text-sm text-gray-900 dark:text-slate-100" />
                    </div>
                )}

                {customer.notes && (
                    <div className="space-y-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Notes')}</label>
                        <p className="text-sm text-gray-900 dark:text-slate-100 bg-gray-50 dark:bg-white/5 p-2 rounded">{customer.notes}</p>
                    </div>
                )}
                <SavedPartyDocuments partyType="customers" partyId={customer.id} attachments={customer.attachments || []} />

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
