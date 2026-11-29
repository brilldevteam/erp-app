import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, Boxes, ChevronRight, FileText, Receipt, Wallet } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards, { type SummaryCard } from '@/components/summary-cards';
import { Pill } from '@/components/list-kit';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { formatCurrency } from '@/utils/helpers';

/*
 * One page for the Sales, Purchases and Inventory dashboards. The server decides which numbers, lists and shortcuts the
 * user may see, so this page only shows what it is given.
 */

interface DashboardCard { label: string; kind: 'money' | 'number'; tone: SummaryCard['tone']; icon: string; value: number; highlight?: boolean }
interface DashboardRow { title: string; subtitle?: string | null; amount?: number | null; currency?: string | null; status: string; date?: string | null; quantity?: number; href: string }
interface DashboardList { title: string; link: string; empty: string; rows: DashboardRow[] }
interface Props {
    app: { title: string; subtitle: string };
    dashboard: { cards: DashboardCard[]; lists: DashboardList[]; shortcuts: { label: string; href: string }[] };
}

const icons = { receipt: Receipt, wallet: Wallet, alert: AlertTriangle, file: FileText, boxes: Boxes } as const;

const statusTone = (status: string): 'slate' | 'blue' | 'emerald' | 'amber' | 'rose' => {
    if (['paid', 'closed', 'approved', 'purchase_in', 'pos_void'].includes(status)) return 'emerald';
    if (['overdue', 'out', 'cancelled', 'rejected'].includes(status)) return 'rose';
    if (['partial', 'pending_approval', 'pos_sale'].includes(status)) return 'amber';
    if (['posted', 'issued', 'sent'].includes(status)) return 'blue';
    return 'slate';
};

const words = (status: string) => status.replace(/_/g, ' ').replace(/^./, c => c.toUpperCase());

export default function AppDashboard({ app, dashboard }: Props) {
    const { t } = useTranslation();

    const cards: SummaryCard[] = dashboard.cards.map(card => ({
        label: t(card.label),
        value: card.kind === 'money' ? formatCurrency(card.value) : card.value.toLocaleString(),
        icon: icons[card.icon as keyof typeof icons] ?? FileText,
        tone: card.tone,
        highlight: card.highlight && card.value > 0,
    }));

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t(app.title) }, { label: t('Dashboard') }]}>
            <Head title={`${t(app.title)} - ${t('Dashboard')}`} />
            <div className="mx-auto max-w-[1600px] space-y-6 pb-8">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold text-slate-950 dark:text-white">{t(app.title)}</h1>
                        <p className="mt-1 text-sm text-muted-foreground">{t(app.subtitle)}</p>
                    </div>
                    {dashboard.shortcuts.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {dashboard.shortcuts.map((shortcut, index) => (
                                <Button key={shortcut.href} asChild variant={index === 0 ? 'default' : 'outline'} size="sm">
                                    <Link href={shortcut.href}>{t(shortcut.label)}</Link>
                                </Button>
                            ))}
                        </div>
                    )}
                </div>

                <SummaryCards compact cards={cards} label={t(app.title)} />

                <div className="grid gap-6 lg:grid-cols-2">
                    {dashboard.lists.map(list => (
                        <Card key={list.title} className="overflow-hidden rounded-2xl">
                            <div className="flex items-center justify-between border-b px-5 py-3.5">
                                <h2 className="text-sm font-semibold">{t(list.title)}</h2>
                                <Link href={list.link} className="text-xs font-medium text-primary hover:underline">{t('View all')}</Link>
                            </div>
                            {list.rows.length === 0 && <p className="p-5 text-sm text-muted-foreground">{t(list.empty)}</p>}
                            <div className="divide-y">
                                {list.rows.map((row, index) => (
                                    <Link key={`${row.href}-${index}`} href={row.href} className="flex items-center gap-3 px-5 py-3 hover:bg-slate-50 dark:hover:bg-slate-900">
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-medium">{row.title}</p>
                                            <p className="truncate text-xs text-muted-foreground">{[row.subtitle, row.date].filter(Boolean).join(' · ')}</p>
                                        </div>
                                        {row.quantity !== undefined && <span className="text-sm font-semibold tabular-nums">{row.quantity.toLocaleString(undefined, { maximumFractionDigits: 2 })}</span>}
                                        {row.amount != null && <span className="whitespace-nowrap text-sm font-semibold tabular-nums">{formatCurrency(row.amount)}</span>}
                                        <span className="hidden sm:block"><Pill tone={statusTone(row.status)}>{t(words(row.status))}</Pill></span>
                                        <ChevronRight className="h-4 w-4 shrink-0 text-muted-foreground" />
                                    </Link>
                                ))}
                            </div>
                        </Card>
                    ))}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
