import { Head, Link, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import CwipFields, { CwipOptions } from './CwipFields';

interface Row { id: number; number: string; name: string; status: string; status_label: string; total: number; lines: number; flags: string[] }

const money = (v: number) => v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Shakir Step 5 stage S9 (PROVISIONAL): capital work in progress. Preview only: nothing is capitalised or depreciated. */
export default function Index({ enabled, posting, projects, options }: { enabled: boolean; posting?: { enabled: boolean; can: boolean }; projects: Row[]; options: CwipOptions }) {
    const { t } = useTranslation();
    useFlashMessages();
    const form = useForm<any>({ name: '', cwip_account_id: '', asset_account_id: '', asset_category_id: '', expected_completion_date: '', notes: '' });

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Capital Work in Progress') }]} pageTitle={t('Capital Work in Progress')}>
        <Head title={t('Capital Work in Progress')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: CWIP projects and the capitalisation journal are waiting for approval by the accounts team. Nothing is posted, no asset is created, and existing assets do not change. Projects are not depreciated.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('Capital work in progress is switched on.') : t('Capital work in progress is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, projects and cost lines cannot be added or changed and the report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.cwip.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            {enabled && posting?.can && <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{posting.enabled ? t('CWIP capitalisation is switched on.') : t('CWIP capitalisation is switched off.')}</p>
                    <p className="text-sm text-muted-foreground">{t('When on, a ready project can be capitalised: the journal is posted and the asset is created.')}</p></div>
                <Button variant={posting.enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.cwip.capitalisation-switch'), { enabled: !posting.enabled }, { preserveScroll: true })}>
                    {posting.enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>}

            {enabled && <Card>
                <CardHeader><CardTitle>{t('New project')}</CardTitle></CardHeader>
                <CardContent>
                    <form className="space-y-3" onSubmit={e => { e.preventDefault(); form.post(route('double-entry.cwip.store')); }}>
                        <CwipFields form={form} options={options} />
                        <Button type="submit" disabled={form.processing}>{t('Save project')}</Button>
                    </form>
                </CardContent>
            </Card>}

            <Card>
                <CardHeader><CardTitle>{t('Projects')}</CardTitle></CardHeader>
                <CardContent className="overflow-x-auto">
                    {projects.length === 0 ? <p className="text-sm text-muted-foreground">{t('No projects yet.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">
                            {[t('Project'), t('Name'), t('Cost lines'), t('Cost (counted lines)'), t('Status'), t('Needs a look')].map(h => <th key={h} className="p-2 text-start">{h}</th>)}
                        </tr></thead>
                            <tbody>{projects.map(p => <tr key={p.id} className={`border-b ${p.flags.length ? 'bg-amber-50 dark:bg-amber-950/30' : ''}`}>
                                <td className="p-2"><Link className="text-primary underline" href={route('double-entry.cwip.show', p.id)}>{p.number}</Link></td>
                                <td className="p-2">{p.name}</td><td className="p-2">{p.lines}</td>
                                <td className="p-2 text-end">{money(p.total)}</td><td className="p-2">{p.status_label}</td>
                                <td className="p-2 text-xs">{p.flags.join(' ')}</td>
                            </tr>)}</tbody></table>}
                </CardContent>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
