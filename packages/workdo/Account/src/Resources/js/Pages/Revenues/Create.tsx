import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import { useFormFields } from '@/hooks/useFormFields';
import CostCentreSelect, { CostCentreOption } from '@/components/cost-centre-select';
import TransactionCurrencyFields from '@/components/transaction-currency-fields';

interface Category {
    id: number;
    category_name: string;
}

interface BankAccount {
    id: number;
    account_name: string;
}

interface ChartOfAccount {
    id: number;
    account_code: string;
    account_name: string;
}

interface CreateRevenueProps {
    costCentres: CostCentreOption[];
    projects?: Array<{ id: number; code: string; name: string; status?: string }>;
    categories: Category[];
    bankAccounts: BankAccount[];
    chartOfAccounts: ChartOfAccount[];
    onSuccess: () => void;
}

interface CreateRevenueFormData {
    cost_centre_id: string;
    project_id: string;
    revenue_date: string;
    category_id: string;
    bank_account_id: string;
    chart_of_account_id: string;
    amount: string;
    description: string;
    reference_number: string;
    currency_code: string;
    exchange_rate: string;
}

export default function Create({ categories, bankAccounts, chartOfAccounts, costCentres, projects = [], onSuccess }: CreateRevenueProps) {
    const { t } = useTranslation();

    const { data, setData, post, processing, errors } = useForm<CreateRevenueFormData>({
        revenue_date: new Date().toISOString().split('T')[0],
        category_id: '',
        cost_centre_id: '',
        project_id: '',
        bank_account_id: '',
        chart_of_account_id: '',
        amount: '',
        description: '',
        reference_number: '',
        currency_code: '',
        exchange_rate: '1.00000000',
    });

    // Calendar sync fields
    const calendarFields = useFormFields('getCalendarSyncFields', data, setData, errors, 'create', t, 'Revenue');

    // AI hooks for description field
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'create', 'description', 'Description', 'account', 'revenue');

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('account.revenues.store'), {
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent className="max-w-2xl">
            <DialogHeader>
                <DialogTitle>{t('Create Revenue')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <Label htmlFor="revenue_date" required>{t('Revenue Date')}</Label>
                                <DatePicker
                                    id="revenue_date"
                                    value={data.revenue_date}
                                    onChange={(value) => {
                                        const formattedDate = value instanceof Date ? value.toISOString().split('T')[0] : value;
                                        setData('revenue_date', formattedDate);
                                    }}
                                    placeholder={t('Select revenue date')}
                                    required
                                />
                                <InputError message={errors.revenue_date} />
                            </div>

                            <div>
                                <Label htmlFor="category_id" required>{t('Category')}</Label>
                                <Select value={data.category_id} onValueChange={(value) => setData('category_id', value)}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Select Category')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {categories?.map((category) => (
                                            <SelectItem key={category.id} value={category.id.toString()}>
                                                {category.category_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.category_id} />
                                <p className="text-xs text-gray-500 mt-1">
                                    {t('Create category here.')} <button type="button" onClick={() => router.get(route('account.revenue-categories.index'))} className="text-blue-600 hover:underline">{t('Create category')}</button>
                                </p>
                            </div>

                            <div>
                                <Label htmlFor="bank_account_id" required>{t('Bank Account')}</Label>
                                <Select value={data.bank_account_id} onValueChange={(value) => setData('bank_account_id', value)}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Select Bank Account')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {bankAccounts?.map((account) => (
                                            <SelectItem key={account.id} value={account.id.toString()}>
                                                {account.account_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.bank_account_id} />
                            </div>

                            <div>
                                <Label htmlFor="chart_of_account_id" required>{t('Chart of Account')}</Label>
                                <Select value={data.chart_of_account_id} onValueChange={(value) => setData('chart_of_account_id', value)}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Select Chart of Account')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {chartOfAccounts?.map((account) => (
                                            <SelectItem key={account.id} value={account.id.toString()}>
                                                {account.account_code} - {account.account_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.chart_of_account_id} />
                                <p className="text-xs text-gray-500 mt-1">
                                    {t('Create chart of account here.')} <button type="button" onClick={() => router.get(route('account.chart-of-accounts.index'))} className="text-blue-600 hover:underline">{t('Create chart of account')}</button>
                                </p>
                            </div>

                            <CostCentreSelect value={data.cost_centre_id} onChange={(value) => setData('cost_centre_id', value)} options={costCentres} error={errors.cost_centre_id} />
                            {projects.length > 0 && (
                                <div>
                                    <Label>{t('Project')}</Label>
                                    <Select value={data.project_id || 'none'} onValueChange={(value) => setData('project_id', value === 'none' ? '' : value)}>
                                        <SelectTrigger aria-label={t('Project')}><SelectValue /></SelectTrigger>
                                        <SelectContent searchable>
                                            <SelectItem value="none">{t('No project')}</SelectItem>
                                            {projects.map((project) => (
                                                <SelectItem key={project.id} value={String(project.id)}>
                                                    {project.code} - {project.name}{project.status === 'closed' ? ` (${t('Closed')})` : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.project_id} />
                                </div>
                            )}
                            <div>
                                <CurrencyInput
                                    label={t('Amount')}
                                    value={data.amount}
                                    onChange={(value) => setData('amount', value)}
                                    error={errors.amount}
                                    required
                                />
                            </div>

                            <TransactionCurrencyFields
                                currencyCode={data.currency_code}
                                exchangeRate={data.exchange_rate}
                                amount={data.amount}
                                transactionDate={data.revenue_date}
                                onCurrencyChange={(value) => setData('currency_code', value)}
                                onRateChange={(value) => setData('exchange_rate', value)}
                                errors={errors as Record<string, string>}
                            />

                            <div>
                                <Label htmlFor="reference_number">{t('Reference Number')}</Label>
                                <Input
                                    id="reference_number"
                                    type="text"
                                    value={data.reference_number}
                                    onChange={(e) => setData('reference_number', e.target.value)}
                                    placeholder={t('Enter Reference Number')}
                                />
                                <InputError message={errors.reference_number} />
                            </div>


                        </div>

                        <div>
                            <div className="flex items-center justify-between mb-2">
                                <Label htmlFor="description">{t('Description')}</Label>
                                <div className="flex gap-2">
                                    {descriptionAI.map(field => <div key={field.id}>{field.component}</div>)}
                                </div>
                            </div>
                            <Textarea
                                id="description"
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                placeholder={t('Enter Description')}
                                rows={3}
                            />
                            <InputError message={errors.description} />
                        </div>

                        {/* Calendar Sync Fields */}
                        {calendarFields.map((field) => (
                            <div key={field.id}>
                                {field.component}
                            </div>
                        ))}

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onSuccess}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing ? t('Creating...') : t('Create')}
                    </Button>
                </div>
            </form>
        </DialogContent>
    );
}
