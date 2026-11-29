import type { ComponentType, ReactNode } from 'react';

type Tone = 'blue' | 'amber' | 'emerald' | 'rose' | 'violet';

export interface SummaryCard {
    label: string;
    value: ReactNode;
    icon: ComponentType<{ className?: string }>;
    tone: Tone;
    /** Colour the number in the card's tone (e.g. something that needs attention). */
    highlight?: boolean;
    /** Leave the card out when false (nothing to report). Defaults to true. */
    show?: boolean;
}

const toneClasses: Record<Tone, [string, string]> = {
    blue: ['bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-300', 'text-blue-700 dark:text-blue-300'],
    amber: ['bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'text-amber-700 dark:text-amber-300'],
    emerald: ['bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-300', 'text-emerald-700 dark:text-emerald-300'],
    rose: ['bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300', 'text-rose-600 dark:text-rose-300'],
    violet: ['bg-violet-50 dark:bg-violet-950/40 text-violet-600 dark:text-violet-300', 'text-violet-700 dark:text-violet-300'],
};

// Column layout per number of cards (literal classes so Tailwind keeps them).
const layouts: Record<number, string> = {
    1: 'sm:grid-cols-2 xl:grid-cols-3',
    2: 'sm:grid-cols-2',
    3: 'sm:grid-cols-3',
    4: 'sm:grid-cols-2 xl:grid-cols-4',
};

/**
 * `compact` hides the icon tile on phones so long money amounts (Home and the app dashboards) fit.
 * Row of summary cards used on the redesigned list pages (HR, Purchases, ...). Only the cards that have something to say are shown,
 * so a page can have one to four cards; when none are left the row is not rendered at all.
 */
export default function SummaryCards({ cards, label, compact = false }: { cards: SummaryCard[]; label: string; compact?: boolean }) {
    const visible = cards.filter(card => card.show !== false).slice(0, 4);
    if (!visible.length) return null;

    return (
        <section className={`grid grid-cols-2 gap-3 ${layouts[visible.length]}`} aria-label={label}>
            {visible.map((card, index) => {
                const [iconTone, valueTone] = toneClasses[card.tone];
                const Icon = card.icon;
                // On phones the cards sit two per row; a lone first card takes the full row.
                const wide = index === 0 && visible.length % 2 === 1 ? 'col-span-2 sm:col-span-1' : '';
                return (
                    <div key={card.label} className={`rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 ${wide}`}>
                        <div className="flex items-center gap-3">
                            <span className={`shrink-0 rounded-xl p-2.5 ${iconTone} ${compact ? 'hidden sm:block' : ''}`}><Icon className="h-5 w-5" /></span>
                            <div className="min-w-0">
                                <p className="text-xs font-medium text-muted-foreground">{card.label}</p>
                                <p className={`mt-0.5 font-semibold tabular-nums ${compact ? 'text-lg leading-tight sm:truncate sm:text-xl' : 'truncate text-xl'} ${card.highlight ? valueTone : ''}`}>{card.value}</p>
                            </div>
                        </div>
                    </div>
                );
            })}
        </section>
    );
}
