import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm,router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import { CreateContractProps, CreateContractFormData } from './types';
import { usePage } from '@inertiajs/react';
import { useFormFields } from '@/hooks/useFormFields';

export default function Create({ onSuccess }: CreateContractProps) {
    const { users, contracttypes,auth } = usePage<any>().props;
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, transform } = useForm<CreateContractFormData>({
        subject: '',
        scopeOfWork: '',
        user_id: '',
        value: '',
        amount_paid: '',
        type_id: '',
        start_date: '',
        end_date: '',
        description: '',
        status: 'pending'
    });

    // Calendar sync fields
    const calendarFields = useFormFields('getCalendarSyncFields', data, setData, errors, 'create', t, 'Contract');

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...data, module: 'Contract', sub_module: 'Contract' }, setData, errors, 'create', t);

    const subjectAI = useFormFields('aiField', data, setData, errors, 'create', 'subject', 'Subject', 'contract', 'contract');

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const payload = {
            ...data,
            scope_of_work: data.scopeOfWork,
        };
        delete (payload as any).scopeOfWork;

        transform(() => payload as any);
        post(route('contract.store'), {
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Contract')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4 mt-3">
                <div className="flex gap-2 items-end">
                    <div className="flex-1">
                        <Label htmlFor="subject">{t('Subject')}</Label>
                        <Input
                            id="subject"
                            type="text"
                            value={data.subject}
                            onChange={(e) => setData('subject', e.target.value)}
                            placeholder={t('Enter Subject')}
                            required
                        />
                        <InputError message={errors.subject} />
                    </div>
                    {subjectAI.map(field => <div key={field.id}>{field.component}</div>)}
                </div>

                <div>
                    <Label htmlFor="scopeOfWork" required>{t('Scope of Work')}</Label>
                    <Textarea
                        id="scopeOfWork"
                        value={data.scopeOfWork}
                        onChange={(e) => setData('scopeOfWork', e.target.value)}
                        placeholder={t('Enter the scope of work...')}
                        rows={6}
                        required
                    />
                    <InputError message={(errors as any).scope_of_work || errors.scopeOfWork} />
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <CurrencyInput
                        label={t('Value')}
                        value={data.value}
                        onChange={(value) => setData('value', value)}
                        error={errors.value}
                        required
                    />

                    <CurrencyInput
                        label={t('Amount Paid')}
                        value={data.amount_paid}
                        onChange={(value) => setData('amount_paid', value)}
                        error={errors.amount_paid}
                    />
                </div>

                <div>
                    <CurrencyInput
                        label={t('Remaining Balance')}
                        value={((parseFloat(data.value || '0') - parseFloat(data.amount_paid || '0')) || 0).toFixed(2)}
                        onChange={() => {}}
                        disabled
                    />
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <Label required>{t('Start Date')}</Label>
                        <DatePicker
                            value={data.start_date}
                            onChange={(date) => setData('start_date', date)}
                            placeholder={t('Select Start Date')}
                            required
                        />
                        <InputError message={errors.start_date} />
                    </div>

                    <div>
                        <Label required>{t('End Date')}</Label>
                        <DatePicker
                            value={data.end_date}
                            onChange={(date) => setData('end_date', date)}
                            placeholder={t('Select End Date')}
                            minDate={data.start_date ? new Date(data.start_date) : undefined}
                            required
                        />
                        <InputError message={errors.end_date} />
                    </div>
                </div>

                <div>
                    <Label htmlFor="status" required>{t('Status')}</Label>
                    <Select value={data.status?.toString() || 'pending'} onValueChange={(value) => setData('status', value)}>
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="pending">{t('Pending')}</SelectItem>
                            <SelectItem value="accepted">{t('Accepted')}</SelectItem>
                            <SelectItem value="declined">{t('Declined')}</SelectItem>
                            <SelectItem value="closed">{t('Closed')}</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={errors.status} />
                </div>

                <div>
                    <Label htmlFor="type_id" required>{t('Contract Type')}</Label>
                    <Select value={data.type_id?.toString() || ''} onValueChange={(value) => setData('type_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Contract Type')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {contracttypes?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.type_id} />
                    {auth?.user?.permissions?.includes('create-contract-types') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create contract type here.')} <button type="button" onClick={(e) => { e.preventDefault(); router.get(route('contract-types.index')); }} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create contract type')}</button>
                        </p>
                    )}
                </div>

                <div>
                    <Label htmlFor="user_id" required>{t('Users')}</Label>
                    <Select value={data.user_id?.toString() || ''} onValueChange={(value) => setData('user_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Users')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {users?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.user_id} />
                    {auth?.user?.permissions?.includes('create-users') && (
                      <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create user here.')} <button type="button" onClick={() => router.get(route('users.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create user')}</button>
                        </p>
                    )}
                </div>

                {/* Custom Fields */}
                {customFields.length > 0 && (
                    <div className="space-y-4">
                        <div className="grid grid-cols-1 md:grid-cols-1 gap-4">
                            {customFields.map((field) => (
                                <div key={field.id}>
                                    {field.component}
                                </div>
                            ))}
                        </div>
                    </div>
                )}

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
