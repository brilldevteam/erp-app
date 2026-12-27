import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import EmployeeForm from './EmployeeForm';
import type { ShowProps } from './types';

export default function Edit() {
    const { t } = useTranslation();
    const { employee, options, permissions } = usePage<ShowProps>().props;
    useFlashMessages();
    const title = employee.identity.name || employee.identity.employee_no;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced'), url: route('hra.dashboard') }, { label: t('Employee Profiles'), url: route('hra.employees.index') }, { label: title, url: route('hra.employees.show', employee.id) }, { label: t('Edit') }]}
            pageTitle={t('Edit employee')}
        >
            <Head title={`${title} · ${t('Edit employee')}`} />
            <div className="mx-auto max-w-[1200px] space-y-5 pb-8">
                <EmployeeForm mode="edit" employee={employee} options={options} sensitive={permissions.sensitive} />
            </div>
        </AuthenticatedLayout>
    );
}
