import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import EmployeeForm from './EmployeeForm';
import type { FormOptions } from './types';

interface CreateProps {
    generated_employee_no: string;
    options: FormOptions;
    auth?: { user?: { permissions?: string[] } };
    [key: string]: unknown;
}

export default function Create() {
    const { t } = useTranslation();
    const { generated_employee_no, options, auth } = usePage<CreateProps>().props;
    useFlashMessages();
    // The create page has no `permissions` prop, so the sensitive permission is read from the shared auth props.
    const sensitive = Boolean(auth?.user?.permissions?.includes('view-hra-sensitive-data'));

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced'), url: route('hra.dashboard') }, { label: t('Employee Profiles'), url: route('hra.employees.index') }, { label: t('Add employee') }]}
            pageTitle={t('Add employee')}
        >
            <Head title={t('Add employee')} />
            <div className="mx-auto max-w-[1200px] space-y-5 pb-8">
                <EmployeeForm mode="create" options={options} generatedEmployeeNo={generated_employee_no} sensitive={sensitive} />
            </div>
        </AuthenticatedLayout>
    );
}
