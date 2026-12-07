import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

/** Ledger lines (with account filter, PDF and Excel) and the journals they come from. */
export default function LedgerTabs({ active }: { active: 'lines' | 'journals' }) {
    const { t } = useTranslation();
    const tab = (key: 'lines' | 'journals', label: string, href: string) => (
        <Link
            href={href}
            aria-current={active === key ? 'page' : undefined}
            className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors ${active === key ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200 dark:ring-white/10' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}
        >
            {label}
        </Link>
    );

    return (
        <div className="flex gap-1 overflow-x-auto border-b bg-slate-50/50 px-4 py-2 dark:bg-white/5">
            {tab('lines', t('Ledger Entries'), route('double-entry.ledger-summary.index'))}
            {tab('journals', t('Journals'), route('double-entry.ledger-summary.index', { view: 'journals' }))}
        </div>
    );
}
