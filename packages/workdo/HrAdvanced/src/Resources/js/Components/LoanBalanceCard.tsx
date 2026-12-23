import { useEffect, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Wallet } from 'lucide-react';
import { Card } from '@/components/ui/card';
import DateText from './DateText';
import { LoanStatusPill, Money, monthOf } from './loan-kit';

interface Summary {
    open_balance: number;
    frozen_balance: number;
    outstanding_balance: number;
    open_loans_count: number;
    next_instalment: { loan_id: number; due_month: string; amount: number } | null;
    last_two_years: Array<{ loan_id: number; date: string | null; amount: number; balance: number; status: string }>;
    two_years_count: number;
    two_years_total: number;
}

/**
 * Loan balance card for the employee profile. Fetches hra.loans.employee (JSON). Users without the loans permission get a 403:
 * the card then renders nothing (also when the request fails, so the profile is never disturbed).
 */
export default function LoanBalanceCard({ employeeId }: { employeeId: number }) {
    const { t } = useTranslation();
    const { auth } = usePage<{ auth?: { user?: { permissions?: string[] } } }>().props;
    const permissions = auth?.user?.permissions;
    const allowed = !permissions || permissions.includes('view-hra-loans');
    const [data, setData] = useState<Summary | null>(null);

    useEffect(() => {
        if (!allowed) return;
        const controller = new AbortController();
        setData(null);
        fetch(route('hra.loans.employee', employeeId), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: controller.signal })
            .then(response => (response.ok ? response.json() : null))
            .then((json: Summary | null) => { if (json && (typeof json.open_balance === 'number' || typeof json.open_balance === 'string')) setData(json); })
            .catch(() => undefined);
        return () => controller.abort();
    }, [employeeId, allowed]);

    if (!allowed || !data) return null;
    if (data.open_loans_count === 0 && data.two_years_count === 0 && (data.outstanding_balance === 0 || typeof data.outstanding_balance === 'string')) return null;

    return (
        <Card className="rounded-2xl border p-5 shadow-sm shadow-slate-200/40" aria-label={t('Loans')}>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h3 className="flex items-center gap-2 text-sm font-semibold"><Wallet className="h-4 w-4 text-muted-foreground" />{t('Loans')}</h3>
                <Link href={route('hra.loans.index', { employee_id: employeeId })} className="text-xs font-medium text-primary hover:underline">{t('View loans')}</Link>
            </div>
            <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <dt className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Open loan balance')}</dt>
                    <dd className="mt-1 text-sm font-semibold"><Money value={data.open_balance} /></dd>
                </div>
                <div>
                    <dt className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Open loans')}</dt>
                    <dd className="mt-1 text-sm"><bdi dir="ltr">{data.open_loans_count}</bdi></dd>
                </div>
                <div>
                    <dt className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Next instalment')}</dt>
                    <dd className="mt-1 text-sm">
                        {data.next_instalment ? <><Money value={data.next_instalment.amount} /> <span className="text-muted-foreground">(<DateText value={monthOf(data.next_instalment.due_month)} />)</span></> : <span className="text-muted-foreground">-</span>}
                    </dd>
                </div>
                <div>
                    <dt className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Loans in the last two years')}</dt>
                    <dd className="mt-1 text-sm"><bdi dir="ltr">{data.two_years_count}</bdi> <span className="text-muted-foreground">(<Money value={data.two_years_total} />)</span></dd>
                </div>
            </dl>
            {data.frozen_balance > 0 && (
                <p className="mt-3 text-xs text-muted-foreground">{t('Balance held for the final settlement')}: <Money value={data.frozen_balance} /></p>
            )}
            {data.last_two_years.length > 0 && (
                <ul className="mt-4 divide-y rounded-xl border text-sm">
                    {data.last_two_years.map(loan => (
                        <li key={loan.loan_id}>
                            <Link href={route('hra.loans.show', loan.loan_id)} className="flex flex-wrap items-center justify-between gap-2 p-3 hover:bg-muted/40">
                                <span className="tabular-nums"><DateText value={loan.date} /></span>
                                <span><Money value={loan.amount} /> <span className="text-xs text-muted-foreground">{t('Balance')}: <Money value={loan.balance} /></span></span>
                                <LoanStatusPill status={loan.status} />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
