import type { ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, CalendarDays, Clock, CreditCard, Lightbulb, Package } from 'lucide-react';
import { usePageButtons } from '@/hooks/usePageButtons';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Quotation } from '../types';

export interface BoardColumn<T> {
    status: 'draft' | 'sent' | 'accepted' | 'rejected';
    count: number;
    total: number;
    quotations: T[];
}

interface BoardProps<T> {
    columns: BoardColumn<T>[];
    can: (permission: string) => boolean;
    canConvert: (quotation: T) => boolean;
    rowMenu: (quotation: T) => ReactNode;
}

const columnStyle = {
    draft: { label: 'Draft', dot: 'bg-slate-400' },
    sent: { label: 'Sent', dot: 'bg-blue-500' },
    accepted: { label: 'Accepted', dot: 'bg-green-500' },
    rejected: { label: 'Rejected', dot: 'bg-red-500' },
};

const daysSince = (date: string) => Math.floor((Date.now() - new Date(date).getTime()) / 86400000);

function SignatureButtons({ quotation }: { quotation: Quotation }) {
    const buttons = usePageButtons('signatureBtn', { invoice: quotation });

    return <>{buttons.map(button => <div key={button.id}>{button.component}</div>)}</>;
}

function Hint({ tone, icon, text, action, onAction }: { tone: string; icon: ReactNode; text: string; action?: string; onAction: () => void }) {
    return (
        <div className={`mt-2.5 flex items-center justify-between gap-2 rounded-md border px-2 py-1.5 text-[11px] font-medium ${tone}`}>
            <span className="flex items-center gap-1">{icon}{text}</span>
            {action && <button type="button" onClick={onAction} className="shrink-0 font-semibold underline">{action}</button>}
        </div>
    );
}

export default function QuotationBoard<T extends Quotation & { is_overdue: boolean }>({ columns, can, canConvert, rowMenu }: BoardProps<T>) {
    const { t } = useTranslation();

    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 2xl:grid-cols-4">
            {columns.map(column => (
                <section key={column.status} className="rounded-2xl border bg-slate-50/60 dark:bg-white/5" aria-label={t(columnStyle[column.status].label)}>
                    <div className="flex items-center justify-between gap-2 border-b px-4 py-3">
                        <div className="flex items-center gap-2">
                            <span className={`h-2 w-2 rounded-full ${columnStyle[column.status].dot}`} />
                            <h3 className="text-sm font-semibold">{t(columnStyle[column.status].label)}</h3>
                            <span className="rounded-full border bg-background px-1.5 py-0.5 text-xs font-medium">{column.count}</span>
                        </div>
                        <span className="text-xs font-medium tabular-nums text-muted-foreground">{formatCurrency(column.total)}</span>
                    </div>

                    <div className="max-h-[65vh] min-h-[100px] space-y-2 overflow-y-auto p-2">
                        {column.count > column.quotations.length && (
                            <button type="button" onClick={() => router.get(route('quotations.index'), { status: column.status })} className="px-2 pt-1 text-xs font-medium text-muted-foreground hover:text-primary hover:underline">
                                {t('Showing latest')} {column.quotations.length} {t('of')} {column.count} · {t('View all')}
                            </button>
                        )}

                        {column.quotations.map(quotation => (
                            <article key={quotation.id} className="rounded-xl border bg-background p-3 shadow-sm transition-shadow hover:shadow-md">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="flex min-w-0 items-center gap-1.5">
                                        {can('view-quotations') ? (
                                            <button type="button" onClick={() => router.get(route('quotations.show', quotation.id))} className="truncate text-sm font-semibold text-blue-600 hover:underline dark:text-blue-300">{quotation.quotation_number}</button>
                                        ) : (
                                            <span className="truncate text-sm font-semibold">{quotation.quotation_number}</span>
                                        )}
                                        {quotation.revision_number > 1 && <span className="shrink-0 rounded-full bg-blue-100 px-1.5 py-0.5 text-[10px] font-medium text-blue-800 dark:bg-blue-950/40 dark:text-blue-300">v{quotation.revision_number}</span>}
                                    </div>
                                    <span className="shrink-0 text-sm font-bold tabular-nums">{formatCurrency(quotation.total_amount)}</span>
                                </div>

                                <p className="mt-2 truncate text-xs font-medium">{quotation.customer?.name || '-'}</p>

                                <div className="mt-2 flex flex-wrap items-center gap-3 text-[11px] text-muted-foreground">
                                    <span className="flex items-center gap-1"><CalendarDays className="h-3 w-3" />{formatDate(quotation.quotation_date)}</span>
                                    {!!quotation.items?.length && <span className="flex items-center gap-1"><Package className="h-3 w-3" />{quotation.items.length} {quotation.items.length === 1 ? t('item') : t('items')}</span>}
                                    {quotation.payment_terms && <span className="flex items-center gap-1"><CreditCard className="h-3 w-3" />{quotation.payment_terms}</span>}
                                </div>

                                {quotation.status === 'draft' && daysSince(quotation.created_at) >= 3 && (
                                    <Hint
                                        tone="border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300"
                                        icon={<Lightbulb className="h-3 w-3 shrink-0" />}
                                        text={`${t('Drafted')} ${daysSince(quotation.created_at)}${t('d ago')}`}
                                        action={can('sent-quotations') ? t('Send now') : undefined}
                                        onAction={() => router.post(route('quotations.sent', quotation.id))}
                                    />
                                )}
                                {quotation.status === 'accepted' && daysSince(quotation.updated_at) >= 2 && (
                                    <Hint
                                        tone="border-green-200 bg-green-50 text-green-700 dark:border-green-800/60 dark:bg-green-950/40 dark:text-green-300"
                                        icon={<Clock className="h-3 w-3 shrink-0" />}
                                        text={`${t('Accepted')} ${daysSince(quotation.updated_at)}${t('d ago')}`}
                                        action={canConvert(quotation) ? t('Convert now') : undefined}
                                        onAction={() => router.get(route('quotations.convert-to-invoice', quotation.id))}
                                    />
                                )}

                                <div className="mt-2 flex items-center justify-between gap-2 border-t pt-2">
                                    <span className={`flex items-center gap-1 text-xs ${quotation.is_overdue ? 'font-medium text-rose-600 dark:text-rose-300' : 'text-muted-foreground'}`}>
                                        {quotation.is_overdue && <AlertTriangle className="h-3 w-3" />}
                                        {t('Due')} {formatDate(quotation.due_date)}
                                    </span>
                                    <div className="flex items-center gap-0.5">
                                        <SignatureButtons quotation={quotation} />
                                        {rowMenu(quotation)}
                                    </div>
                                </div>
                            </article>
                        ))}

                        {!column.quotations.length && <p className="rounded-xl border border-dashed py-8 text-center text-xs text-muted-foreground">{t('No quotations')}</p>}
                    </div>
                </section>
            ))}
        </div>
    );
}
