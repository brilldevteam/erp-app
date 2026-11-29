import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Home, LayoutGrid, Search } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useWorkspace } from '@/hooks/use-workspace';
import { toneClasses, homeHref } from '@/utils/workspace/modules';
import { openPalette } from './workspace-nav';

/** Header buttons of the workspace navigation: the app switcher and the search. */
export function AppSwitcher() {
    const { t } = useTranslation();
    const { visibleModules, here } = useWorkspace();
    const [open, setOpen] = useState(false);

    return (
        <div className="flex items-center gap-0.5">
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <Button variant="ghost" size="icon" className="h-8 w-8" aria-label={t('All apps')} title={t('All apps')}>
                        <LayoutGrid className="h-4 w-4" aria-hidden="true" />
                    </Button>
                </PopoverTrigger>
                <PopoverContent align="start" aria-label={t('Your apps')} className="w-[min(380px,calc(100vw-1.5rem))] p-3">
                    <p className="px-2 pb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted-foreground" aria-hidden="true">{t('Your apps')}</p>
                    <div className="grid grid-cols-3 gap-1">
                        {visibleModules.map(module => {
                            const Icon = module.icon;
                            return (
                                <Link key={module.id} href={module.href} onClick={() => setOpen(false)} aria-current={here?.module.id === module.id ? 'true' : undefined}
                                    className={`flex min-w-0 flex-col items-center gap-1.5 rounded-xl px-1 py-2.5 text-center text-[13px] font-medium outline-none hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-primary dark:hover:bg-slate-800 ${here?.module.id === module.id ? 'bg-primary/10' : ''}`}>
                                    <span className={`flex h-10 w-10 items-center justify-center rounded-xl ${toneClasses[module.tone]}`}><Icon className="h-5 w-5" aria-hidden="true" /></span>
                                    <span className="line-clamp-2 min-w-0 max-w-full break-words leading-tight">{module.name}</span>
                                </Link>
                            );
                        })}
                    </div>
                    <Link href={homeHref()} onClick={() => setOpen(false)} className="mt-2 flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium text-primary outline-none hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-primary">
                        <Home className="h-4 w-4" />{t('Home')}
                    </Link>
                </PopoverContent>
            </Popover>
            <Button variant="ghost" size="icon" className="h-8 w-8" onClick={openPalette} aria-label={t('Search pages')} title={`${t('Search pages')} (Ctrl K)`}>
                <Search className="h-4 w-4" aria-hidden="true" />
            </Button>
        </div>
    );
}
