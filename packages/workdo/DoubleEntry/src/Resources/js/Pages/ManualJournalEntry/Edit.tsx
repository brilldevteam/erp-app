import React from 'react';
import { Head, useForm, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { InputError } from '@/components/ui/input-error';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { Trash2, Plus, FileText } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';
import CostCentreSelect, { CostCentreOption } from '@/components/cost-centre-select';

interface Account {
    can_cost_centre?: boolean;
    id: number;
    account_code: string;
    account_name: string;
    is_active: boolean;
}

interface JournalEntryItem {
    cost_centre_id: number | null;
    project_id?: number | null;
    id: number;
    account_id: number;
    contact_id: number | null;
    description: string;
    debit_amount: number;
    credit_amount: number;
}

interface JournalEntry {
    id: number;
    journal_date: string;
    description: string;
    reference_type: string;
    total_debit: number;
    total_credit: number;
    items: JournalEntryItem[];
}

interface LineItem {
    id?: number;
    cost_centre_id: string;
    project_id?: string;
    counterparty_company_id?: string;
    account_id: string;
    contact_id: number | null;
    description: string;
    debit_amount: string;
    credit_amount: string;
}

interface EditManualJournalEntryProps {
    costCentres?: CostCentreOption[];
    projects?: Array<{ id: number; code: string; name: string; status?: string }>;
    groupCompanies?: Array<{ id: number; name: string }>;
    entry: JournalEntry;
    accounts: Account[];
    [key: string]: any;
}

export default function Edit() {
    const { t } = useTranslation();
    const { entry, accounts, costCentres = [], projects = [], groupCompanies = [] } = usePage<EditManualJournalEntryProps>().props;
    const canReverse = Boolean((usePage().props as any).canReverse);

    useFlashMessages();

    const { data, setData, put, processing, errors } = useForm({
        journal_date: entry.journal_date,
        reverses_on: entry.reverses_on ?? '',
        description: entry.description,
        reference_type: entry.reference_type,
        items: entry.items.map((item) => ({
            id: item.id,
            account_id: item.account_id.toString(),
            cost_centre_id: item.cost_centre_id?.toString() || '',
            project_id: item.project_id?.toString() || '',
            counterparty_company_id: (item as any).counterparty_company_id?.toString() || '',
            contact_id: item.contact_id,
            description: item.description ?? '',
            debit_amount: Number(item.debit_amount) ? String(item.debit_amount) : '',
            credit_amount: Number(item.credit_amount) ? String(item.credit_amount) : ''
        })) as LineItem[]
    });

    const activeAccounts = accounts.filter((a) => a.is_active);

    const calculateTotals = () => {
        let totalDebit = 0;
        let totalCredit = 0;
        data.items.forEach((item) => {
            totalDebit += parseFloat(item.debit_amount) || 0;
            totalCredit += parseFloat(item.credit_amount) || 0;
        });
        return { totalDebit, totalCredit };
    };

    const { totalDebit, totalCredit } = calculateTotals();
    const isBalanced = totalDebit > 0 && Math.abs(totalDebit - totalCredit) < 0.005;

    const handleItemChange = (index: number, field: keyof LineItem, value: string) => {
        const newItems = [...data.items];
        newItems[index] = { ...newItems[index], [field]: value };
        setData('items', newItems);
    };

    const addLineItem = () => {
        setData('items', [...data.items, { account_id: '', cost_centre_id: '', contact_id: null, description: '', debit_amount: '', credit_amount: '' }]);
    };

    const removeLineItem = (index: number) => {
        if (data.items.length > 2) {
            setData('items', data.items.filter((_, i) => i !== index));
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('double-entry.manual-journal-entries.update', entry.id), {
            onSuccess: () => {
                // Success message will be shown via flash messages
            }
        });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Reports') },
                { label: t('Manual Journal Entries'), url: route('double-entry.manual-journal-entries.index') },
                { label: t('Edit') }
            ]}
            pageTitle={t('Edit Manual Journal Entry')}
        >
            <Head title={t('Edit Manual Journal Entry')} />

            <div className="max-w-6xl mx-auto">
                <form onSubmit={handleSubmit} className="space-y-6">
                    {/* Header Section */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <FileText className="h-5 w-5" />
                                {t('Journal Entry Details')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <Label htmlFor="journal_date" required>
                                        {t('Journal Date')}
                                    </Label>
                                    <DatePicker
                                        id="journal_date"
                                        value={data.journal_date}
                                        onChange={(value) => setData('journal_date', value)}
                                        required
                                    />
                                    <InputError message={errors.journal_date} />
                                </div>

                                {canReverse && <div>
                                    <Label htmlFor="reverses_on">{t('Reverse on')}</Label>
                                    <input id="reverses_on" type="date" className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                        value={data.reverses_on} onChange={(e) => setData('reverses_on', e.target.value)} />
                                    <p className="text-xs text-muted-foreground">{t('Optional. Posting this journal also posts its reversal on this date (for example day 1 of next month). Provisional.')}</p>
                                    <InputError message={(errors as any).reverses_on} />
                                </div>}

                                <div>
                                    <Label htmlFor="reference_type">
                                        {t('Reference Type')}
                                    </Label>
                                    <Input
                                        id="reference_type"
                                        type="text"
                                        value={data.reference_type}
                                        onChange={(e) => setData('reference_type', e.target.value)}
                                        placeholder={t('e.g., adjustment, correction')}
                                        maxLength={50}
                                    />
                                    <InputError message={errors.reference_type} />
                                </div>

                                <div className="md:col-span-2">
                                    <Label htmlFor="description" required>
                                        {t('Description')}
                                    </Label>
                                    <Input
                                        id="description"
                                        type="text"
                                        value={data.description}
                                        onChange={(e) => setData('description', e.target.value)}
                                        placeholder={t('Enter description (minimum 5 characters)')}
                                    />
                                    <InputError message={errors.description} />
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Line Items Section */}
                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between">
                                <CardTitle className="flex items-center gap-2 text-lg">
                                </CardTitle>
                                <Button
                                    type="button"
                                    onClick={addLineItem}
                                    variant="default"
                                    size="sm"
                                    className="gap-2"
                                >
                                    <Plus className="h-4 w-4" />
                                    {t('Add Item')}
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[960px]">
                                    <thead>
                                        <tr className="border-b bg-gray-50 dark:bg-gray-800">
                                            <th className="px-4 py-3 text-left text-sm font-medium text-gray-700 dark:text-gray-300">{t('Account')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-medium text-gray-700 dark:text-gray-300">{t('Cost Centre')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-medium text-gray-700 dark:text-gray-300">{t('Description')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-medium text-gray-700 dark:text-gray-300">{t('Debit')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-medium text-gray-700 dark:text-gray-300">{t('Credit')}</th>
                                            <th className="px-4 py-3 text-center text-sm font-medium text-gray-700 dark:text-gray-300">{t('Action')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.items.map((item, index) => (
                                            <tr key={index} className="border-b hover:bg-gray-50 dark:hover:bg-gray-800">
                                                <td className="px-4 py-3 min-w-[240px]">
                                                    <Select
                                                        value={item.account_id}
                                                        onValueChange={(value) => handleItemChange(index, 'account_id', value)}
                                                    >
                                                        <SelectTrigger className="w-full">
                                                            <SelectValue placeholder={t('Select account')} />
                                                        </SelectTrigger>
                                                        <SelectContent searchable>
                                                            {activeAccounts.map((account) => (
                                                                <SelectItem key={account.id} value={account.id.toString()}>
                                                                    {account.account_code} - {account.account_name}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                </td>
                                                <td className="px-4 py-3 min-w-[180px]">
                                                    {accounts.find((option) => String(option.id) === item.account_id)?.can_cost_centre &&
                                                        <CostCentreSelect id={`draft-centre-${index}`} value={item.cost_centre_id} onChange={(value) => handleItemChange(index, 'cost_centre_id', value)} options={costCentres} error={(errors as any)[`items.${index}.cost_centre_id`]} showLabel={false} />}
                                                    {projects.length > 0 && accounts.find((option) => String(option.id) === String(item.account_id))?.can_cost_centre && (
                                                        <div className="mt-2">
                                                            <Select value={item.project_id || 'none'} onValueChange={(value) => handleItemChange(index, 'project_id', value === 'none' ? '' : value)}>
                                                                <SelectTrigger id={`draft-project-${index}`} aria-label={t('Project')}><SelectValue /></SelectTrigger>
                                                                <SelectContent searchable>
                                                                    <SelectItem value="none">{t('No project')}</SelectItem>
                                                                    {projects.map((project) => (
                                                                        <SelectItem key={project.id} value={String(project.id)}>
                                                                            {project.code} - {project.name}{project.status === 'closed' ? ` (${t('Closed')})` : ''}
                                                                        </SelectItem>
                                                                    ))}
                                                                </SelectContent>
                                                            </Select>
                                                            {(errors as any)[`items.${index}.project_id`] && <p className="text-sm text-red-600">{(errors as any)[`items.${index}.project_id`]}</p>}
                                                        </div>
                                                    )}
                                                    {groupCompanies.length > 0 && (accounts.find((option) => String(option.id) === String(item.account_id)) as any)?.is_intercompany && (
                                                        <div className="mt-2">
                                                            <Select value={item.counterparty_company_id || 'none'} onValueChange={(value) => handleItemChange(index, 'counterparty_company_id', value === 'none' ? '' : value)}>
                                                                <SelectTrigger id={`draft-group-${index}`} aria-label={t('Group company')}><SelectValue /></SelectTrigger>
                                                                <SelectContent>
                                                                    <SelectItem value="none">{t('No group company')}</SelectItem>
                                                                    {groupCompanies.map((company: any) => <SelectItem key={company.id} value={String(company.id)}>{company.name}</SelectItem>)}
                                                                </SelectContent>
                                                            </Select>
                                                            {(errors as any)[`items.${index}.counterparty_company_id`] && <p className="text-sm text-red-600">{(errors as any)[`items.${index}.counterparty_company_id`]}</p>}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Input
                                                        type="text"
                                                        value={item.description}
                                                        onChange={(e) => handleItemChange(index, 'description', e.target.value)}
                                                        placeholder={t('Description')}
                                                        maxLength={255}
                                                    />
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        min="0"
                                                        value={item.debit_amount}
                                                        onChange={(e) => handleItemChange(index, 'debit_amount', e.target.value)}
                                                        placeholder="0.00"
                                                        className="text-right"
                                                    />
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        min="0"
                                                        value={item.credit_amount}
                                                        onChange={(e) => handleItemChange(index, 'credit_amount', e.target.value)}
                                                        placeholder="0.00"
                                                        className="text-right"
                                                    />
                                                </td>
                                                <td className="px-4 py-3 text-center">
                                                    {data.items.length > 2 && (
                                                        <button
                                                            type="button"
                                                            onClick={() => removeLineItem(index)}
                                                            className="text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 inline-flex items-center justify-center"
                                                        >
                                                            <Trash2 className="h-4 w-4" />
                                                        </button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <InputError message={(errors.items ?? Object.entries(errors).find(([key]) => key.startsWith('items.'))?.[1]) as string} />
                        </CardContent>
                    </Card>

                    {/* Summary Section */}
                    <Card>
                        <CardContent className="p-6 pt-6">
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div className="bg-blue-50 dark:bg-blue-900/30 p-4 rounded-lg border border-blue-200 dark:border-blue-800">
                                    <p className="text-sm text-gray-600 dark:text-gray-400 mb-1">{t('Total Debit')}</p>
                                    <p className="text-2xl font-bold text-blue-600 dark:text-blue-400">{formatCurrency(totalDebit)}</p>
                                </div>
                                <div className="bg-green-50 dark:bg-green-900/30 p-4 rounded-lg border border-green-200 dark:border-green-800">
                                    <p className="text-sm text-gray-600 dark:text-gray-400 mb-1">{t('Total Credit')}</p>
                                    <p className="text-2xl font-bold text-green-600 dark:text-green-400">{formatCurrency(totalCredit)}</p>
                                </div>
                                <div className={`p-4 rounded-lg border ${isBalanced ? 'bg-emerald-50 dark:bg-emerald-900/30 border-emerald-200 dark:border-emerald-800' : 'bg-red-50 dark:bg-red-900/30 border-red-200 dark:border-red-800'}`}>
                                    <p className="text-sm text-gray-600 dark:text-gray-400 mb-1">{t('Balance Status')}</p>
                                    <p className={`text-2xl font-bold ${isBalanced ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'}`}>
                                        {isBalanced ? t('Balanced') : t('Unbalanced')}
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Action Buttons */}
                    <div className="flex justify-end gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.visit(route('double-entry.manual-journal-entries.index'))}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing || !isBalanced}
                        >
                            {processing ? t('Updating...') : t('Update')}
                        </Button>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}
