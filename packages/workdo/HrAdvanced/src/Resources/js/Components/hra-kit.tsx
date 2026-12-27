import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';

/* Small helpers shared by the HR Advanced admin pages (masters, documents, passports, audit, import, alerts). */

export interface Paginator<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number;
    to: number;
}

export interface Opt { id: number; name_en: string; name_ar?: string | null }

export const selectClass = 'h-10 w-full rounded-md border bg-background px-3 text-sm';

/** Picks the Arabic name when the app is in Arabic and one exists, else English. */
export function useLocalName() {
    const { i18n } = useTranslation();
    const isAr = Boolean(i18n.language && i18n.language.startsWith('ar'));
    return (en: string | null | undefined, ar?: string | null) => (isAr && ar ? ar : (en ?? ar ?? ''));
}

/** A labelled form field with its error message. */
export function Field({ label, required, error, hint, children, className = '' }: {
    label: string; required?: boolean; error?: string; hint?: string; children: ReactNode; className?: string;
}) {
    return (
        <div className={`space-y-1.5 ${className}`}>
            <Label required={required ?? false}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

/** Live search (300 ms) that reloads only the given props, like the other list pages. */
export function useLiveSearch(routeName: string, current: Record<string, unknown>, only: string[]) {
    const initial = String(current.q ?? '');
    const [q, setQ] = useState(initial);
    const [searching, setSearching] = useState(false);
    const first = useRef(true);
    useEffect(() => {
        if (first.current) { first.current = false; return; }
        const term = q.trim();
        if (term === String(current.q ?? '')) return;
        setSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route(routeName), { ...current, q: term, page: 1 }, {
                preserveState: true, preserveScroll: true, replace: true, only, onFinish: () => setSearching(false),
            });
        }, term ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [q]);
    return { q, setQ, searching };
}

export type DocStatus = 'valid' | 'expiring_90' | 'expiring_60' | 'expiring_30' | 'expired';

export function useDocStatusLabels(): Record<DocStatus, string> {
    const { t } = useTranslation();
    return {
        valid: t('Valid'),
        expiring_90: t('Expires in 90 days'),
        expiring_60: t('Expires in 60 days'),
        expiring_30: t('Expires in 30 days'),
        expired: t('Expired'),
    };
}

export { default as DocPill } from './DocumentStatusBadge';

export function useHolderLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        employee: t('Employee'),
        hr_safe: t('HR safe'),
        pro: t('PRO (government relations officer)'),
        embassy: t('Embassy'),
        sponsor: t('Sponsor'),
        other: t('Other'),
        unknown: t('Never recorded'),
        not_in_safe: t('Not in the HR safe'),
    };
}

/** Today as yyyy-mm-dd for date inputs. */
export const todayIso = () => new Date().toISOString().slice(0, 10);
