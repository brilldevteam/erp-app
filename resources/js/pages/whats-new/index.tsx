import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Input } from '@/components/ui/input';
import { ArrowDown, ChevronDown, Search, Sparkles } from 'lucide-react';
import { ICONS, IconTile, WHATS_NEW_SEEN_KEY } from '@/components/whats-new/icon-tile';
import { WHATS_NEW, WhatsNewArea, WhatsNewFeature, WhatsNewRelease } from '@/data/whats-new';


const AREAS: { id: WhatsNewArea | 'all'; label: string }[] = [
    { id: 'all', label: 'All' },
    { id: 'workspace', label: 'Workspace' },
    { id: 'finance', label: 'Finance' },
    { id: 'reports', label: 'Reports' },
    { id: 'hr', label: 'HR' },
];

// Each area keeps one tint so a card's subject reads at a glance; the page accent stays the user's primary colour.
const AREA_TINT: Record<WhatsNewArea, string> = {
    workspace: 'bg-primary/10 text-primary',
    finance: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    reports: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    hr: 'bg-amber-500/10 text-amber-700 dark:text-amber-400',
};

const SEEN_KEY = WHATS_NEW_SEEN_KEY;
const PREVIEW_COUNT = 5;

function formatDate(iso: string, lang: string) {
    return new Date(`${iso}T00:00:00`).toLocaleDateString(lang || 'en', { day: 'numeric', month: 'long', year: 'numeric' });
}

function FeatureIcon({ feature, size = 'md' }: { feature: WhatsNewFeature; size?: 'md' | 'lg' }) {
    return size === 'lg'
        ? <IconTile icon={feature.icon} box="h-[68px] w-[68px]" glyph="h-6 w-6" radius="rounded-2xl" edge="border-[10px] shadow-[0_10px_24px_-12px_rgba(15,23,42,0.35)]" />
        : <IconTile icon={feature.icon} box="h-10 w-10" glyph="h-[18px] w-[18px]" edge="border-0" />;
}

function FeaturedRelease({ release, isNew, onSeeAll }: { release: WhatsNewRelease; isNew: boolean; onSeeAll: () => void }) {
    const { t, i18n } = useTranslation();
    const highlights = release.features.slice(0, 3);
    return (
        <section className="relative overflow-hidden rounded-3xl border border-slate-200/70 bg-white shadow-[0_12px_40px_-16px_rgba(15,23,42,0.18)] dark:border-white/10 dark:bg-slate-900">
            <div className="grid lg:grid-cols-[minmax(0,1fr)_383px]">
                <div className="p-7 sm:p-9">
                    <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <span>{t('Latest update')}</span>
                        <span aria-hidden="true">·</span>
                        <time dateTime={release.date}>{formatDate(release.date, i18n.language)}</time>
                        {isNew && (
                            <span className="ms-1 inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                                <Sparkles className="h-3 w-3" /> {t('New')}
                            </span>
                        )}
                    </div>
                    <h2 className="mt-3 max-w-2xl [font-family:inherit] tracking-normal text-xl font-medium leading-[1.35] text-slate-950 sm:text-[26px] dark:text-white">
                        {release.headline}
                    </h2>
                    <p className="mt-3 max-w-2xl text-[15px] leading-[1.75] text-slate-500 dark:text-slate-300">{release.summary}</p>

                    <ul className="mt-8 grid max-w-2xl gap-6">
                        {highlights.map((feature) => (
                            <li key={feature.title} className="flex gap-4">
                                <FeatureIcon feature={feature} />
                                <div>
                                    <p className="text-[15px] font-medium text-slate-900 dark:text-slate-100">{feature.title}</p>
                                    <p className="mt-1 text-sm leading-[1.75] text-slate-600 dark:text-slate-400">{feature.body}</p>
                                </div>
                            </li>
                        ))}
                    </ul>

                    <button
                        type="button"
                        onClick={onSeeAll}
                        className="mt-9 inline-flex h-11 items-center gap-2 rounded-full bg-slate-950 px-5 text-sm font-medium text-white transition hover:bg-slate-800 active:scale-[0.98] dark:bg-white dark:text-slate-950 dark:hover:bg-slate-200"
                    >
                        {t('See all :count features').replace(':count', String(release.features.length))}
                        <ArrowDown className="h-4 w-4" />
                    </button>
                </div>

                {/* Visual side: the release's feature icons stacked on a soft wash of the user's accent colour. */}
                <div
                    // Fixed two-colour wash, top to bottom: soft mint to soft sky blue. It does not follow the accent colour,
                    // so the panel looks the same whichever colour the user picks.
                    // --wn-base lightens them on light theme and darkens them on dark theme.
                    className="relative hidden min-h-[280px] overflow-hidden [--wn-base:#ffffff] lg:block dark:[--wn-base:#0f172a]"
                    style={{
                        background:
                            'linear-gradient(in oklch 180deg, color-mix(in oklab, #9fe6c8 55%, var(--wn-base)) 0%, color-mix(in oklab, #a9d4f5 55%, var(--wn-base)) 100%)',
                    }}
                >
                    {release.version && (
                        <span className="absolute start-6 top-6 z-10 inline-flex items-center gap-1.5 rounded-full bg-white/85 px-3 py-1 text-xs font-medium text-slate-800 shadow-sm dark:bg-slate-900/80 dark:text-slate-100">
                            <Sparkles className="h-3.5 w-3.5 text-amber-500" />
                            {t('New in :version').replace(':version', release.version)}
                        </span>
                    )}
                    <div className="absolute inset-0 flex items-center justify-center">
                        <div className="relative h-36 w-56">
                            {highlights.map((feature, i) => {
                                const place = ['left-0 top-7 -rotate-6', 'left-1/2 top-0 -translate-x-1/2', 'right-0 top-8 rotate-6'][i];
                                return (
                                    <div
                                        key={feature.title}
                                        className={`absolute ${place} transition-transform duration-500 hover:-translate-y-1 motion-reduce:transition-none`}
                                    >
                                        <IconTile icon={feature.icon} box="h-[88px] w-[88px]" glyph="h-7 w-7" radius="rounded-[26px]" edge="border-[14px] shadow-[0_18px_40px_-16px_rgba(15,23,42,0.45)]" />
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}

function AreaPill({ area }: { area: WhatsNewArea }) {
    const { t } = useTranslation();
    const label = AREAS.find((a) => a.id === area)?.label || '';
    return <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-medium ${AREA_TINT[area]}`}>{t(label)}</span>;
}

// Every card reads the same way: icon and title on one line, the description under it, the area at the bottom.
// The highlight keeps that order but runs across both columns with the description beside a larger icon.
function FeatureCard({ feature, wide }: { feature: WhatsNewFeature; wide?: boolean }) {
    const { t } = useTranslation();
    if (wide) {
        return (
            <article
                className="relative rounded-2xl border border-primary/35 bg-white p-5 sm:col-span-2 sm:p-6 dark:bg-slate-900"
                style={{ backgroundImage: 'linear-gradient(120deg, hsl(var(--primary) / 0.20), transparent 65%)' }}
            >
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start">
                    <FeatureIcon feature={feature} size="lg" />
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center gap-1 rounded-full bg-primary px-2.5 py-0.5 text-[11px] font-medium text-primary-foreground">
                                <Sparkles className="h-3 w-3" /> {t('Highlight')}
                            </span>
                            <AreaPill area={feature.area} />
                        </div>
                        <h3 className="mt-3 [font-family:inherit] tracking-normal text-lg font-medium text-slate-900 dark:text-slate-100">{feature.title}</h3>
                        <p className="mt-1 max-w-[70ch] text-sm leading-relaxed text-slate-600 dark:text-slate-400">{feature.body}</p>
                    </div>
                </div>
            </article>
        );
    }
    return (
        <article className="flex h-full flex-col rounded-2xl border border-slate-200/80 bg-white p-5 transition hover:-translate-y-0.5 hover:shadow-[0_12px_30px_-16px_rgba(15,23,42,0.25)] motion-reduce:transition-none dark:border-white/10 dark:bg-slate-900">
            <div className="flex items-center gap-3">
                <FeatureIcon feature={feature} />
                <h3 className="[font-family:inherit] tracking-normal font-medium leading-snug text-slate-900 dark:text-slate-100">{feature.title}</h3>
            </div>
            <p className="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{feature.body}</p>
            <div className="mt-auto pt-4">
                <AreaPill area={feature.area} />
            </div>
        </article>
    );
}

function ReleaseSection({ release, features, isLatest, forceOpen }: { release: WhatsNewRelease; features: WhatsNewFeature[]; isLatest: boolean; forceOpen: boolean }) {
    const { t, i18n } = useTranslation();
    const [open, setOpen] = useState(false);
    const showAll = open || forceOpen || features.length <= PREVIEW_COUNT;
    const visible = showAll ? features : features.slice(0, PREVIEW_COUNT);
    const date = new Date(`${release.date}T00:00:00`);

    return (
        <section id={`release-${release.id}`} className="scroll-mt-24 border-t border-slate-200/70 py-10 first:border-t-0 first:pt-2 dark:border-white/10">
            <div className="grid gap-6 md:grid-cols-[160px_minmax(0,1fr)] md:gap-10">
                <div className="md:sticky md:top-28 md:self-start">
                    <p className="text-lg font-semibold text-slate-900 dark:text-white">
                        {date.toLocaleDateString(i18n.language || 'en', { day: 'numeric', month: 'long' })}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {date.getFullYear()}
                        {release.version && <span> · {t('Version')} {release.version}</span>}
                    </p>
                    <p className="mt-3 inline-flex rounded-full border border-slate-200 px-2.5 py-0.5 text-xs font-medium text-slate-600 dark:border-white/10 dark:text-slate-300">
                        {(release.features.length === 1 ? t(':count feature') : t(':count features')).replace(':count', String(release.features.length))}
                    </p>
                </div>
                <div>
                    <h2 className="max-w-3xl [font-family:inherit] tracking-normal text-xl font-medium leading-[1.35] text-slate-950 dark:text-white">
                        {isLatest ? t('Everything in this update') : release.headline}
                    </h2>
                    {!isLatest && <p className="mt-2 max-w-[70ch] text-[15px] leading-relaxed text-slate-600 dark:text-slate-300">{release.summary}</p>}

                    <div className="mt-6 grid gap-4 sm:grid-cols-2">
                        {visible.map((feature, i) => (
                            <FeatureCard key={feature.title} feature={feature} wide={i === 0} />
                        ))}
                    </div>

                    {!showAll && (
                        <button
                            type="button"
                            onClick={() => setOpen(true)}
                            className="mt-4 inline-flex items-center gap-1 text-sm font-medium text-slate-600 transition hover:text-slate-900 dark:text-slate-300 dark:hover:text-white"
                        >
                            {t('Show :count more').replace(':count', String(features.length - PREVIEW_COUNT))}
                            <ChevronDown className="h-4 w-4" />
                        </button>
                    )}
                </div>
            </div>
        </section>
    );
}

export default function WhatsNewPage() {
    const { t } = useTranslation();
    const [query, setQuery] = useState('');
    const [area, setArea] = useState<WhatsNewArea | 'all'>('all');
    const listRef = useRef<HTMLDivElement>(null);

    // Releases newer than this user's last visit get a "New" label; the visit is then remembered.
    const [lastSeen] = useState(() => localStorage.getItem(SEEN_KEY) || '');
    useEffect(() => {
        if (WHATS_NEW[0]) localStorage.setItem(SEEN_KEY, WHATS_NEW[0].date);
    }, []);

    const latest = WHATS_NEW[0];
    const filtering = query.trim() !== '' || area !== 'all';

    const sections = useMemo(() => {
        const q = query.trim().toLowerCase();
        return WHATS_NEW.map((release) => ({
            release,
            features: release.features.filter(
                (f) => (area === 'all' || f.area === area) && (!q || `${f.title} ${f.body}`.toLowerCase().includes(q)),
            ),
        })).filter((s) => s.features.length > 0);
    }, [query, area]);

    const scrollToList = () => listRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });

    return (
        // No pageTitle: the page draws its own larger heading. The layout adds the Dashboard crumb itself.
        <AuthenticatedLayout breadcrumbs={[{ label: t("What's new") }]}>
            <Head title={t("What's new")} />
            <div className="mx-auto w-full max-w-[1100px] pb-16">
                <header className="mb-5 mt-1">
                    <h1 className="[font-family:inherit] tracking-normal text-2xl font-medium text-slate-950 sm:text-[30px] dark:text-white">{t("What's new")}</h1>
                    <p className="mt-1 text-[15px] text-muted-foreground">{t('New features in Wazely ERP, newest first.')}</p>
                </header>

                {latest && <FeaturedRelease release={latest} isNew={latest.date > lastSeen} onSeeAll={scrollToList} />}

                <div ref={listRef} className="scroll-mt-20">
                    <div className="sticky top-16 z-20 -mx-1 mt-10 flex flex-col gap-3 rounded-2xl border border-slate-200/70 bg-white/85 p-2 backdrop-blur-xl sm:flex-row sm:items-center sm:top-20 dark:border-white/10 dark:bg-slate-900/85">
                        <div className="relative sm:w-72">
                            <Search className="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder={t('Search features')}
                                aria-label={t('Search features')}
                                className="h-10 rounded-xl border-transparent bg-slate-100/80 ps-9 shadow-none focus-visible:ring-1 dark:bg-white/5"
                            />
                        </div>
                        <div className="flex gap-1.5 overflow-x-auto pb-0.5 sm:pb-0" role="tablist" aria-label={t('Filter by area')}>
                            {AREAS.map((a) => (
                                <button
                                    key={a.id}
                                    type="button"
                                    role="tab"
                                    aria-selected={area === a.id}
                                    onClick={() => setArea(a.id)}
                                    className={`h-9 shrink-0 rounded-full px-4 text-sm font-medium transition ${
                                        area === a.id
                                            ? 'bg-slate-950 text-white dark:bg-white dark:text-slate-950'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-white/10'
                                    }`}
                                >
                                    {t(a.label)}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="mt-6">
                        {sections.length === 0 ? (
                            <div className="flex flex-col items-center rounded-2xl border border-dashed border-slate-300 px-6 py-16 text-center dark:border-white/15">
                                <Search className="h-8 w-8 text-muted-foreground" strokeWidth={1.5} />
                                <p className="mt-3 font-medium text-slate-900 dark:text-white">{t('No features match your search')}</p>
                                <button type="button" onClick={() => { setQuery(''); setArea('all'); }} className="mt-2 text-sm font-medium text-primary hover:underline">
                                    {t('Clear filters')}
                                </button>
                            </div>
                        ) : (
                            sections.map(({ release, features }) => (
                                <ReleaseSection
                                    key={release.id}
                                    release={release}
                                    features={features}
                                    isLatest={release.id === latest?.id && !filtering}
                                    forceOpen={filtering}
                                />
                            ))
                        )}
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
