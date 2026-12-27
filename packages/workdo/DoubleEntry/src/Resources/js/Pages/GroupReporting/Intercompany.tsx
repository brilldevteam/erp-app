import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Doc { type: string; id: number; number: string; date: string; currency: string | null; total: number; balance: number; status: string; reference: string | null; link_id: number | null }
interface Link { id: number; home_type: string; home_id: number; member_type: string; member_id: number; currency_code: string | null; home_amount: number; member_amount: number; status: string; cancel_reason: string | null; created_at: string }

const PAIRS: Record<string, string> = { sales_invoice: 'purchase_invoice', purchase_invoice: 'sales_invoice', credit_note: 'debit_note', debit_note: 'credit_note' };

/** Finance phase 2 E2a (PROVISIONAL, Shakir #9): intercompany documents with one group company, and confirmed links. Nothing is posted. */
export default function Intercompany({ member, homeCurrency, ours, theirs, candidates, links }: {
    member: { id: number; name: string; currency: string | null }; homeCurrency: string | null; ours: Doc[]; theirs: Doc[];
    candidates: { home_type: string; home_id: number; member_type: string; member_id: number }[]; links: Link[];
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const [pick, setPick] = useState<Doc | null>(null);
    const label: Record<string, string> = { sales_invoice: t('Sales invoice'), purchase_invoice: t('Bill'), credit_note: t('Credit note'), debit_note: t('Debit note') };
    const key = (type: string, id: number) => type + ':' + id;
    const oursBy = Object.fromEntries(ours.map(d => [key(d.type, d.id), d]));
    const theirsBy = Object.fromEntries(theirs.map(d => [key(d.type, d.id), d]));
    const money = (v: number) => Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const confirm = (homeType: string, homeId: number, memberType: string, memberId: number) =>
        router.post(route('double-entry.group-reporting.intercompany.links', member.id), { home_type: homeType, home_id: homeId, member_type: memberType, member_id: memberId }, { preserveScroll: true, onSuccess: () => setPick(null) });
    const cancel = (id: number) => {
        const reason = window.prompt(t('Why is this link being cancelled?'));
        if (reason && reason.trim()) router.post(route('double-entry.group-reporting.intercompany.links.cancel', [member.id, id]), { reason }, { preserveScroll: true });
    };

    const table = (docs: Doc[], side: 'ours' | 'theirs') => docs.length === 0
        ? <p className="text-muted-foreground">{t('No posted documents carry the group-company mark.')}</p>
        : <table className="w-full text-sm"><thead><tr className="text-muted-foreground">
            <th className="text-start">{t('Document')}</th><th className="text-start">{t('Date')}</th><th className="text-start">{t('Reference')}</th>
            <th className="text-end">{t('Total')}</th><th className="text-end">{t('Current open balance')}</th><th /></tr></thead>
            <tbody>{docs.map(d => <tr key={key(d.type, d.id)} className={'border-t ' + (pick && side === 'ours' && pick.type === d.type && pick.id === d.id ? 'bg-muted' : '')}>
                <td>{label[d.type]} {d.number}</td><td>{d.date}</td><td>{d.reference ?? ''}</td>
                <td className="text-end">{d.currency} {money(d.total)}</td><td className="text-end">{d.currency} {money(d.balance)}</td>
                <td className="text-end">{d.link_id ? <span className="text-muted-foreground">{t('Linked')}</span>
                    : side === 'ours' ? <Button size="sm" variant="outline" onClick={() => setPick(d)}>{t('Choose')}</Button>
                    : pick && PAIRS[pick.type] === d.type ? <Button size="sm" onClick={() => confirm(pick.type, pick.id, d.type, d.id)}>{t('Link to')} {pick.number}</Button> : null}</td>
            </tr>)}</tbody></table>;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Group Reporting'), url: route('double-entry.group-reporting.index') }, { label: member.name }]} pageTitle={t('Intercompany documents')}>
        <Head title={t('Intercompany documents')} />
        <div className="space-y-4">
            <Card><CardContent className="pt-6 text-sm text-muted-foreground">
                {t('Provisional. Link a document of ours to the matching document of :company when both are the same transaction. Links only help explain differences; nothing is posted and neither company\'s books change. Balances shown are the current open balance, not a balance at a past date.', { company: member.name })}
                {homeCurrency !== member.currency && <p className="mt-2 text-amber-700">{t('The two companies keep their books in different currencies (:a and :b). Only documents in the same currency can be linked.', { a: homeCurrency ?? '?', b: member.currency ?? '?' })}</p>}
            </CardContent></Card>

            {candidates.length > 0 && <Card><CardHeader><CardTitle>{t('Possible matches to review')}</CardTitle></CardHeader><CardContent className="space-y-2 text-sm">
                <p className="text-muted-foreground">{t('These pairs share an invoice number as the bill\'s supplier reference. That is a hint, not proof: check them before linking.')}</p>
                {candidates.map(c => { const o = oursBy[key(c.home_type, c.home_id)]; const m = theirsBy[key(c.member_type, c.member_id)]; return o && m &&
                    <div key={key(c.home_type, c.home_id) + key(c.member_type, c.member_id)} className="flex items-center justify-between border-t py-1">
                        <span>{label[o.type]} {o.number} ({o.currency} {money(o.total)}) / {label[m.type]} {m.number} ({m.currency} {money(m.total)})</span>
                        <Button size="sm" onClick={() => confirm(c.home_type, c.home_id, c.member_type, c.member_id)}>{t('Link')}</Button></div>; })}
            </CardContent></Card>}

            <Card><CardHeader><CardTitle>{t('Our documents with :company', { company: member.name })}</CardTitle></CardHeader><CardContent>{table(ours, 'ours')}</CardContent></Card>
            <Card><CardHeader><CardTitle>{t('Documents of :company with us', { company: member.name })}</CardTitle></CardHeader><CardContent>
                {pick && <p className="mb-2 text-sm">{t('Choose the matching document for :doc.', { doc: label[pick.type] + ' ' + pick.number })} <Button size="sm" variant="ghost" onClick={() => setPick(null)}>{t('Cancel')}</Button></p>}
                {table(theirs, 'theirs')}</CardContent></Card>

            <Card><CardHeader><CardTitle>{t('Links')}</CardTitle></CardHeader><CardContent>
                {links.length === 0 ? <p className="text-sm text-muted-foreground">{t('No documents are linked yet.')}</p>
                    : <table className="w-full text-sm"><thead><tr className="text-muted-foreground"><th className="text-start">{t('Our document')}</th><th className="text-start">{t('Their document')}</th>
                        <th className="text-end">{t('Our amount')}</th><th className="text-end">{t('Their amount')}</th><th className="text-start">{t('Status')}</th><th /></tr></thead>
                        <tbody>{links.map(l => <tr key={l.id} className="border-t">
                            <td>{label[l.home_type]} {oursBy[key(l.home_type, l.home_id)]?.number ?? '#' + l.home_id}</td>
                            <td>{label[l.member_type]} {theirsBy[key(l.member_type, l.member_id)]?.number ?? '#' + l.member_id}</td>
                            <td className="text-end">{l.currency_code} {money(l.home_amount)}</td><td className="text-end">{l.currency_code} {money(l.member_amount)}</td>
                            <td>{l.status === 'confirmed' ? t('Confirmed') : t('Cancelled') + (l.cancel_reason ? ': ' + l.cancel_reason : '')}</td>
                            <td className="text-end">{l.status === 'confirmed' && <Button size="sm" variant="outline" onClick={() => cancel(l.id)}>{t('Cancel link')}</Button>}</td>
                        </tr>)}</tbody></table>}
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
