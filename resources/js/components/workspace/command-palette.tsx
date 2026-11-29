import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Clock, Search } from 'lucide-react';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { useWorkspace } from '@/hooks/use-workspace';
import { toneClasses, type Tone } from '@/utils/workspace/modules';

const LISTBOX_ID = 'wazely-palette-list';
const OPTION_ID = 'wazely-palette-option';

interface Entry {
    key: string;
    title: string;
    path: string;
    href: string;
    icon: React.ComponentType<{ className?: string }>;
    tone: Tone;
}

/** Ctrl K (or Cmd K) search over every page the user can open. */
export function CommandPalette() {
    const { t } = useTranslation();
    const { modules, recent } = useWorkspace();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [index, setIndex] = useState(0);
    const listRef = useRef<HTMLDivElement>(null);

    // The palette has no trigger element of its own, so remember what had focus and give it back when the palette closes.
    const openerRef = useRef<HTMLElement | null>(null);
    const remember = () => {
        const active = document.activeElement;
        openerRef.current = active instanceof HTMLElement && active !== document.body ? active : null;
    };

    useEffect(() => {
        const toggle = (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                setOpen(value => {
                    if (!value) remember();
                    return !value;
                });
            }
        };
        const show = () => {
            remember();
            setOpen(true);
        };
        window.addEventListener('keydown', toggle);
        window.addEventListener('wazely-open-palette', show);
        return () => {
            window.removeEventListener('keydown', toggle);
            window.removeEventListener('wazely-open-palette', show);
        };
    }, []);

    useEffect(() => {
        if (open) {
            setQuery('');
            setIndex(0);
        }
    }, [open]);

    const entries: Entry[] = useMemo(() => modules.flatMap(module => module.pages.map(leaf => ({
        key: leaf.path,
        title: leaf.isDashboard ? `${module.name} ${leaf.title.toLowerCase()}` : leaf.title,
        path: leaf.group ? `${module.name} › ${leaf.group}` : module.name,
        href: leaf.href,
        icon: module.icon,
        tone: module.tone,
    }))), [modules]);

    const results = useMemo(() => {
        const tokens = query.trim().toLowerCase().split(/\s+/).filter(Boolean);
        if (!tokens.length) {
            const byHref = new Map(entries.map(entry => [entry.href, entry]));
            const recents = recent.map(page => byHref.get(page.href)).filter((entry): entry is Entry => Boolean(entry));
            return recents.length ? recents.slice(0, 6) : entries.filter(entry => entry.path.indexOf('›') < 0).slice(0, 8);
        }
        return entries
            .map(entry => {
                const hay = `${entry.title} ${entry.path}`.toLowerCase();
                if (!tokens.every(token => hay.includes(token))) return null;
                const starts = entry.title.toLowerCase().startsWith(tokens[0]) ? 0 : 1;
                return { entry, score: starts };
            })
            .filter((row): row is { entry: Entry; score: number } => row !== null)
            .sort((a, b) => a.score - b.score)
            .slice(0, 12)
            .map(row => row.entry);
    }, [entries, query, recent]);

    useEffect(() => setIndex(0), [query]);
    useEffect(() => {
        listRef.current?.querySelector<HTMLElement>(`[data-index="${index}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [index]);

    const go = (entry?: Entry) => {
        if (!entry) return;
        setOpen(false);
        router.visit(entry.href);
    };

    const onKeyDown = (event: React.KeyboardEvent) => {
        if (event.key === 'ArrowDown') { event.preventDefault(); setIndex(value => Math.min(value + 1, results.length - 1)); }
        else if (event.key === 'ArrowUp') { event.preventDefault(); setIndex(value => Math.max(value - 1, 0)); }
        else if (event.key === 'Enter' && !event.nativeEvent.isComposing) { event.preventDefault(); go(results[index]); }
    };

    const showingRecent = !query.trim() && recent.length > 0;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent
                className="top-[12vh] max-w-xl translate-y-0 gap-0 overflow-hidden p-0 [&>button]:hidden"
                onCloseAutoFocus={event => {
                    event.preventDefault();
                    openerRef.current?.focus();
                }}
            >
                <DialogTitle className="sr-only">{t('Search pages')}</DialogTitle>
                <DialogDescription className="sr-only">{t('Type a page name, then press Enter to open it.')}</DialogDescription>
                <div className="flex items-center gap-3 border-b px-4 focus-within:ring-2 focus-within:ring-inset focus-within:ring-primary/50">
                    <Search className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <input
                        autoFocus
                        value={query}
                        onChange={event => setQuery(event.target.value)}
                        onKeyDown={onKeyDown}
                        placeholder={t('Search pages, for example journal, stock or leave')}
                        aria-label={t('Search pages')}
                        role="combobox"
                        aria-expanded={true}
                        aria-controls={LISTBOX_ID}
                        aria-autocomplete="list"
                        aria-activedescendant={results.length > 0 ? `${OPTION_ID}-${index}` : undefined}
                        className="h-14 flex-1 bg-transparent text-[15px] outline-none placeholder:text-muted-foreground"
                    />
                </div>
                {showingRecent && <p className="flex items-center gap-1.5 px-5 pb-0 pt-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted-foreground"><Clock className="h-3 w-3" aria-hidden="true" />{t('Recent')}</p>}
                <div ref={listRef} id={LISTBOX_ID} className="max-h-[50vh] overflow-y-auto p-2" role="listbox" aria-label={showingRecent ? t('Recent pages') : t('Pages')}>
                    {results.length === 0 && <p className="px-4 py-8 text-center text-sm text-muted-foreground" role="status">{t('No page matches. Try a shorter word such as invoice, stock or leave.')}</p>}
                    {results.map((entry, i) => {
                        const Icon = entry.icon;
                        return (
                            <button
                                key={entry.key}
                                id={`${OPTION_ID}-${i}`}
                                type="button"
                                role="option"
                                tabIndex={-1}
                                aria-selected={i === index}
                                data-index={i}
                                onMouseMove={() => setIndex(i)}
                                onClick={() => go(entry)}
                                className={`flex w-full items-center gap-3 rounded-xl px-3 py-2 text-start ${i === index ? 'bg-primary/10 ring-1 ring-primary/40' : ''}`}
                            >
                                <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${toneClasses[entry.tone]}`}><Icon className="h-4 w-4" aria-hidden="true" /></span>
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-sm font-medium">{entry.title}</span>
                                    <span className="block truncate text-xs text-muted-foreground">{entry.path}</span>
                                </span>
                            </button>
                        );
                    })}
                </div>
                <div className="flex gap-4 border-t bg-muted/40 px-4 py-2 text-xs text-muted-foreground">
                    <span>↑ ↓ {t('move')}</span><span>Enter {t('open')}</span><span>Esc {t('close')}</span>
                </div>
            </DialogContent>
        </Dialog>
    );
}
