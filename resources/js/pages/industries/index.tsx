import { useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Pill } from '@/components/list-kit';

/* Platform admin: the industry of every company. Changing it limits that company's apps and add-ons (config/industries.php). */

interface Company { id: number; name: string; email: string; industry: string; onboarded: boolean }
interface Props { companies: Company[]; industries: { key: string; name: string }[] }

export default function Industries({ companies, industries }: Props) {
    const { t } = useTranslation();
    const [search, setSearch] = useState('');
    const [busy, setBusy] = useState<number | null>(null);

    const rows = useMemo(() => {
        const q = search.trim().toLowerCase();
        return q ? companies.filter(c => c.name.toLowerCase().includes(q) || c.email.toLowerCase().includes(q)) : companies;
    }, [companies, search]);

    const change = (company: Company, industry: string) => {
        if (industry === company.industry) return;
        setBusy(company.id);
        router.post(route('industries.update', company.id), { industry }, {
            preserveScroll: true,
            onSuccess: () => toast.success(t('Industry updated.')),
            onError: () => toast.error(t('Could not update the industry.')),
            onFinish: () => setBusy(null),
        });
    };

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Industries') }]} pageTitle={t('Company industries')}>
            <Head title={t('Company industries')} />
            <Card>
                <CardContent className="space-y-4 p-4 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="max-w-xl text-sm text-muted-foreground">
                            {t('The industry decides which apps and add-ons a company sees. "General" shows everything its plan includes. Changing it resets the tools the company ticked.')}
                        </p>
                        <Input className="w-full sm:w-64" placeholder={t('Search companies...')} value={search} onChange={e => setSearch(e.target.value)} />
                    </div>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs uppercase tracking-wide text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3">{t('Company')}</th>
                                    <th className="px-4 py-3">{t('Setup')}</th>
                                    <th className="px-4 py-3">{t('Industry')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rows.map(company => (
                                    <tr key={company.id}>
                                        <td className="px-4 py-3">
                                            <div className="font-medium">{company.name}</div>
                                            <div className="text-xs text-muted-foreground">{company.email}</div>
                                        </td>
                                        <td className="px-4 py-3"><Pill tone={company.onboarded ? 'emerald' : 'amber'}>{company.onboarded ? t('Done') : t('Not yet')}</Pill></td>
                                        <td className="px-4 py-3">
                                            <Select value={company.industry} onValueChange={value => change(company, value)} disabled={busy === company.id}>
                                                <SelectTrigger className="w-60"><SelectValue /></SelectTrigger>
                                                <SelectContent>
                                                    {industries.map(i => <SelectItem key={i.key} value={i.key}>{t(i.name)}</SelectItem>)}
                                                </SelectContent>
                                            </Select>
                                        </td>
                                    </tr>
                                ))}
                                {rows.length === 0 && <tr><td colSpan={3} className="px-4 py-8 text-center text-muted-foreground">{t('No companies found.')}</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>
        </AuthenticatedLayout>
    );
}
