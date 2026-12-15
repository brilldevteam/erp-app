import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Trash2, Plus, Save } from 'lucide-react';

interface Table { id: number; name: string; seats: number; is_active: boolean }

export default function Tables() {
    const { t } = useTranslation();
    const { tables } = usePage<{ tables: Table[] }>().props;
    const [form, setForm] = useState({ name: '', seats: '4' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    useFlashMessages();

    const add = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(route('pos.tables.store'), { name: form.name, seats: Number(form.seats) || 0, is_active: true }, {
            preserveScroll: true,
            onSuccess: () => { setForm({ name: '', seats: '4' }); setErrors({}); },
            onError: (e) => setErrors(e as Record<string, string>),
        });
    };
    const save = (tb: Table, patch: Partial<Table>) =>
        router.put(route('pos.tables.update', tb.id), { name: tb.name, seats: tb.seats, is_active: tb.is_active, ...patch }, { preserveScroll: true });

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('POS'), url: route('pos.index') }, { label: t('Tables') }]}
            pageTitle={t('Restaurant tables')}
        >
            <Head title={t('Tables')} />
            <Card className="mb-4"><CardContent className="p-4">
                <form onSubmit={add} className="flex flex-wrap items-end gap-3">
                    <div className="flex-1 min-w-[160px]">
                        <label className="mb-1 block text-sm font-medium">{t('Table name')}</label>
                        <Input value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} placeholder={t('e.g. T1 or Terrace 3')} maxLength={100} required />
                        {errors.name && <p className="mt-1 text-xs text-red-600">{errors.name}</p>}
                    </div>
                    <div className="w-28">
                        <label className="mb-1 block text-sm font-medium">{t('Seats')}</label>
                        <Input type="number" min={1} max={100} value={form.seats} onChange={e => setForm({ ...form, seats: e.target.value })} required />
                        {errors.seats && <p className="mt-1 text-xs text-red-600">{errors.seats}</p>}
                    </div>
                    <Button type="submit"><Plus className="h-4 w-4 me-1" />{t('Add table')}</Button>
                </form>
            </CardContent></Card>

            {tables.length === 0 ? (
                <p className="text-sm text-gray-500 dark:text-gray-400">{t('No tables yet. Add your first table above.')}</p>
            ) : (
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {tables.map(tb => (
                        <Card key={tb.id}><CardContent className="flex items-center gap-3 p-4">
                            <Input defaultValue={tb.name} maxLength={100} className="flex-1"
                                onBlur={e => e.target.value.trim() && e.target.value !== tb.name && save(tb, { name: e.target.value.trim() })} />
                            <Input type="number" min={1} max={100} defaultValue={tb.seats} className="w-20"
                                onBlur={e => Number(e.target.value) > 0 && Number(e.target.value) !== tb.seats && save(tb, { seats: Number(e.target.value) })} />
                            <label className="flex items-center gap-1 text-xs">
                                <input type="checkbox" checked={tb.is_active} onChange={e => save(tb, { is_active: e.target.checked })} />{t('Active')}
                            </label>
                            <Button variant="ghost" size="icon" aria-label={t('Delete')}
                                onClick={() => confirm(t('Delete this table?')) && router.delete(route('pos.tables.destroy', tb.id), { preserveScroll: true })}>
                                <Trash2 className="h-4 w-4 text-red-600" />
                            </Button>
                        </CardContent></Card>
                    ))}
                </div>
            )}
        </AuthenticatedLayout>
    );
}
