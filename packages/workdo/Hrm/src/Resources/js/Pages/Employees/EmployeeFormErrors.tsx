import { useTranslation } from 'react-i18next';
import { AlertCircle } from 'lucide-react';

// The employee form has three tabs and only the open tab is on screen, so an error
// returned by the server for a field on another tab was never seen ("nothing happens").
// These helpers find the tab of the first error and list every error above the tabs.

const contactFields = new Set([
    'address_line_1', 'address_line_2', 'city', 'state', 'country', 'postal_code', 'country_code',
    'zone_number', 'street_number', 'building_number', 'street_name', 'district', 'secondary_number',
    'qid_number', 'saudi_identity_number',
    'emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_number',
    'bank_name', 'account_holder_name', 'account_number', 'bank_identifier_code', 'bank_branch', 'tax_payer_id',
]);

const hoursFields = new Set(['basic_salary', 'hours_per_day', 'days_per_week', 'rate_per_hour']);

export const employeeErrorTab = (field: string): 'basic' | 'contact' | 'hours' => {
    if (contactFields.has(field)) return 'contact';
    if (hoursFields.has(field) || field.startsWith('documents')) return 'hours';
    return 'basic';
};

// The tab to open after a refused save: the first tab, in tab order, that has an error.
export const firstEmployeeErrorTab = (errors: Record<string, string>): 'basic' | 'contact' | 'hours' | null => {
    const tabs = Object.keys(errors).map(employeeErrorTab);
    return (['basic', 'contact', 'hours'] as const).find((tab) => tabs.includes(tab)) ?? null;
};

// Server errors of new documents ("documents.0.file") in the shape the Repeater shows under each row.
export const employeeDocumentErrors = (errors: Record<string, string>): Record<string, Record<string, string>> => {
    const result: Record<string, Record<string, string>> = {};
    Object.entries(errors).forEach(([key, message]) => {
        const match = key.match(/^documents\.(\d+)\.(document_type_id|file)$/);
        if (match) {
            const id = `document-${match[1]}`;
            result[id] = { ...(result[id] || {}), [match[2]]: message };
        }
    });
    return result;
};

export function EmployeeFormErrors({ errors }: { errors: Record<string, string> }) {
    const { t } = useTranslation();
    const messages = Object.values(errors).filter(Boolean);

    if (messages.length === 0) return null;

    return (
        <div role="alert" className="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
            <p className="flex items-center gap-2 font-medium">
                <AlertCircle className="h-4 w-4" />
                {t('The employee was not saved. Please correct the following:')}
            </p>
            <ul className="mt-2 list-disc space-y-1 ps-6">
                {messages.map((message, index) => (
                    <li key={index}>{message}</li>
                ))}
            </ul>
        </div>
    );
}
