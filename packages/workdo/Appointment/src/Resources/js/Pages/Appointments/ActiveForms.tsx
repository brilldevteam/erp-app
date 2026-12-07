import { useMemo, useState, useEffect, useRef } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Eye, Calendar as CalendarIcon, Clock, Copy, Link, Phone, ChevronUp, ChevronDown, List, FileText } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { SearchInput } from "@/components/ui/search-input";
import ViewAppointment from './View';
import NoRecordsFound from '@/components/no-records-found';
import { Appointment, AppointmentModalState, DAY_MAP, parseWeekDays, parseQuestionIds, ActiveFormsProps } from './types';

type TypeFilter = 'all' | 'paid' | 'free';

const MAX_CONCURRENT_IFRAME_LOADS = 3;
let activeIframeLoads = 0;
const iframeLoadQueue: Array<() => void> = [];

function requestIframeSlot(onGranted: () => void) {
    if (activeIframeLoads < MAX_CONCURRENT_IFRAME_LOADS) {
        activeIframeLoads++;
        onGranted();
    } else {
        iframeLoadQueue.push(onGranted);
    }
}

function releaseIframeSlot() {
    activeIframeLoads = Math.max(0, activeIframeLoads - 1);
    const next = iframeLoadQueue.shift();
    if (next) {
        activeIframeLoads++;
        next();
    }
}

function cancelQueuedIframeSlot(fn: () => void) {
    const idx = iframeLoadQueue.indexOf(fn);
    if (idx !== -1) iframeLoadQueue.splice(idx, 1);
}

function LazyIframePreview({ src, title }: { src: string; title: string }) {
    const containerRef = useRef<HTMLDivElement>(null);
    const [inView, setInView] = useState(false);
    const [canLoad, setCanLoad] = useState(false);
    const [isLoaded, setIsLoaded] = useState(false);

    const slotStateRef = useRef<{ granted: boolean; released: boolean }>({ granted: false, released: false });

    useEffect(() => {
        const el = containerRef.current;
        if (!el) return;
        const observer = new IntersectionObserver(
            ([entry]) => { if (entry.isIntersecting) { setInView(true); observer.disconnect(); } },
            { rootMargin: '100px' }
        );
        observer.observe(el);
        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        if (!inView) return;

        const state = { granted: false, released: false };
        slotStateRef.current = state;

        const onGranted = () => {
            state.granted = true;
            setCanLoad(true);
        };

        requestIframeSlot(onGranted);

        return () => {
            if (state.granted && !state.released) {
                state.released = true;
                releaseIframeSlot();
            } else if (!state.granted) {
                cancelQueuedIframeSlot(onGranted);
            }
        };
    }, [inView]);

    const handleLoaded = () => {
        const state = slotStateRef.current;
        if (state.granted && !state.released) {
            state.released = true;
            releaseIframeSlot();
        }
        setIsLoaded(true);
    };

    const handleScrollRef = (zone: 'up' | 'down') => ({
        onMouseEnter: (e: React.MouseEvent<HTMLDivElement>) => {
            const iframe = containerRef.current?.querySelector('iframe') as HTMLIFrameElement;
            const id = setInterval(() => { try { iframe?.contentWindow?.scrollBy(0, zone === 'up' ? -4 : 4); } catch { } }, 20);
            (e.currentTarget as any)._tid = id;
        },
        onMouseLeave: (e: React.MouseEvent<HTMLDivElement>) => { clearInterval((e.currentTarget as any)._tid); },
    });

    return (
        <div
            ref={containerRef}
            dir="ltr"
            className="relative bg-slate-100 overflow-hidden shrink-0"
            style={{ height: '220px', pointerEvents: 'none' }}
            onClickCapture={(e) => e.stopPropagation()}
            onKeyDownCapture={(e) => e.stopPropagation()}
            tabIndex={-1}
        >
            {canLoad && (
                <iframe
                    src={`${src}${src.includes('?') ? '&' : '?'}preview=1`}
                    title={title}
                    onLoad={(e) => {
                        try {
                            const doc = (e.target as HTMLIFrameElement).contentDocument;
                            doc?.getElementById('app-loader')?.remove();
                        } catch { }
                        handleLoaded();
                    }}
                    onError={handleLoaded}
                    className="absolute inset-0 border-0"
                    tabIndex={-1}
                    style={{
                        width: '182%', height: '182%',
                        transform: 'scale(0.55)', transformOrigin: 'top left',
                        pointerEvents: 'none',
                        opacity: isLoaded ? 1 : 0,
                        transition: 'opacity 0.25s ease',
                    }}
                    loading="lazy"
                    {...{ importance: 'low' } as any}
                />
            )}

            {!isLoaded && (
                <div className="absolute inset-0 overflow-hidden bg-white animate-pulse dark:bg-card">
                    {/* Nav bar skeleton */}
                    <div className="flex items-center justify-between h-10 px-4 border-b border-slate-100 bg-white dark:border-white/10 dark:bg-card">
                        <div className="flex items-center gap-2">
                            <div className="w-6 h-6 rounded-lg bg-blue-100" />
                            <div className="h-3 w-20 rounded bg-slate-200" />
                        </div>
                        <div className="h-5 w-16 rounded-md border border-blue-100 bg-blue-50" />
                    </div>

                    {/* Hero section skeleton */}
                    <div className="flex flex-col items-center justify-center gap-3 px-6 py-8 bg-gradient-to-br from-blue-50 to-indigo-100">
                        {/* Heading lines */}
                        <div className="h-4 w-3/5 rounded bg-slate-300/70" />
                        <div className="h-4 w-2/5 rounded bg-blue-300/50" />

                        {/* Subtitle lines */}
                        <div className="mt-2 h-2.5 w-4/5 rounded bg-slate-200" />
                        <div className="h-2.5 w-3/5 rounded bg-slate-200" />

                        {/* Meta row: duration / calendar / consultation */}
                        <div className="mt-3 flex items-center gap-4">
                            <div className="h-2.5 w-14 rounded bg-slate-200" />
                            <div className="h-2.5 w-16 rounded bg-slate-200" />
                            <div className="h-2.5 w-20 rounded bg-slate-200" />
                        </div>
                    </div>
                </div>
            )}

            {/* Click blocker */}
            <div className="absolute inset-0" tabIndex={-1} onFocus={(e) => e.preventDefault()} style={{ zIndex: 50, pointerEvents: 'all' }} />

            {/* Scroll up */}
            <div className="absolute top-0 left-0 right-0 flex items-center justify-center bg-gradient-to-b from-background/40 to-transparent cursor-n-resize group"
                style={{ height: '22%', zIndex: 60, pointerEvents: 'all' }}
                {...handleScrollRef('up')}>
                <ChevronUp className="h-5 w-5 text-muted-foreground opacity-0 group-hover:opacity-60 transition-opacity" />
            </div>

            {/* Scroll down */}
            <div className="absolute bottom-0 left-0 right-0 flex items-center justify-center bg-gradient-to-t from-background/40 to-transparent cursor-s-resize group"
                style={{ height: '22%', zIndex: 60, pointerEvents: 'all' }}
                {...handleScrollRef('down')}>
                <ChevronDown className="h-5 w-5 text-muted-foreground opacity-0 group-hover:opacity-60 transition-opacity" />
            </div>
        </div>
    );
}

export default function ActiveForms() {
    const { t } = useTranslation();
    const { appointments, auth, allQuestions } = usePage<ActiveFormsProps>().props;

    const [search, setSearch] = useState('');
    const [typeFilter, setTypeFilter] = useState<TypeFilter>('all');
    const [copiedCode, setCopiedCode] = useState<string | null>(null);
    const [modalState, setModalState] = useState<AppointmentModalState>({ isOpen: false, mode: '', data: null });

    const pageButtons = usePageButtons('videoHubBtn', { addonModule: 'Appointment', fallbackName: 'Appointment' });
    const googleDriveBtn = usePageButtons('googleDriveBtn', { module: 'Appointments', settingKey: 'GoogleDrive Appointments' });
    const oneDriveBtn = usePageButtons('oneDriveBtn', { module: 'Appointments', settingKey: 'OneDrive Appointments' });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'appointment.appointments.destroy',
        defaultMessage: t('Are you sure you want to delete this appointment?')
    });

    const visibleIds = useMemo(() => {
        const q = search.trim().toLowerCase();
        return new Set(
            appointments
                .filter(a => {
                    const matchesSearch = !q || a.appointment_name.toLowerCase().includes(q);
                    const isPaid = a.appointment_type === '0';
                    const matchesType = typeFilter === 'all' || (typeFilter === 'paid' ? isPaid : !isPaid);
                    return matchesSearch && matchesType;
                })
                .map(a => a.id)
        );
    }, [appointments, search, typeFilter]);

    const visibleCount = visibleIds.size;
    const hasAnyFilterApplied = !!search.trim() || typeFilter !== 'all';

    const getBookUrl = (appointment: Appointment) => {
        const userSlug = auth.user?.slug || 'default';
        const link = route('appointment.public.book', { userSlug, encryptedId: appointment.encrypted_id });
        return link.startsWith('http') ? link : window.location.origin + link;
    };

    const copyAppointmentLink = async (encryptedId: string, bookUrl: string) => {
        try {
            await navigator.clipboard.writeText(bookUrl);
            setCopiedCode(encryptedId);
            setTimeout(() => setCopiedCode(null), 2000);
        } catch { }
    };

    const openModal = (mode: 'view', data: Appointment) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });

    const filterOptions: { key: TypeFilter; label: string }[] = [
        { key: 'all', label: t('All') },
        { key: 'paid', label: t('Paid') },
        { key: 'free', label: t('Free') },
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Appointment'), url: route('appointment.index') },
                { label: t('Active Appointments') },
            ]}
            pageTitle={t('Manage Active Appointments')}
            pageActions={
                <TooltipProvider>
                    <div className="flex gap-2">
                        {pageButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {googleDriveBtn.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {oneDriveBtn.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {auth.user?.permissions?.includes('manage-appointments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" variant="outline" onClick={() => router.visit(route('appointment.appointments.index'))}>
                                        <List className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('All Appointments')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('create-appointments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => router.visit(route('appointment.appointments.create') + '?from=active-forms')}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Create')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                    </div>
                </TooltipProvider>
            }
        >
            <Head title={t('Active Appointments')} />

            <Card className="shadow-sm mb-3">
                {/* Search & Controls Header */}
                <CardContent className="p-0">
                    <div className="p-6 flex flex-col items-stretch justify-between gap-4 sm:flex-row sm:items-center">
                        <div className="flex w-full max-w-md items-center gap-3 order-first rtl:order-last">
                            <SearchInput
                                value={search}
                                onChange={(value) => setSearch(value)}
                                onSearch={() => { }}
                                placeholder={t('Search active forms...')}
                            />
                        </div>

                        <div className="flex items-center justify-between gap-4 sm:justify-end order-first rtl:order-last">
                            {/* Type filter — segmented control */}
                            <div className="flex items-center rounded-lg border border-border bg-muted/40 p-0.5 order-first rtl:order-last">
                                {filterOptions.map((opt) => (
                                    <button
                                        key={opt.key}
                                        type="button"
                                        onClick={() => setTypeFilter(opt.key)}
                                        className={`rounded-md px-3 py-1.5 text-xs font-semibold transition-colors ${typeFilter === opt.key
                                            ? 'bg-card text-foreground shadow-sm'
                                            : 'text-muted-foreground hover:text-foreground'
                                            }`}
                                    >
                                        {opt.label}
                                    </button>
                                ))}
                            </div>

                            <p className="whitespace-nowrap text-sm font-bold uppercase tracking-widest text-slate-400 order-first rtl:order-last">
                                {visibleCount} {visibleCount === 1 ? t('form') : t('forms')}
                            </p>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card className="shadow-sm">
                {/* Grid */}
                <CardContent className="p-6">
                    <div className={`grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3 ${(appointments.length > 0 && visibleCount !== 0) ? '' : 'invisible pointer-events-none absolute -z-10 h-0 w-0 overflow-hidden'}`}>
                        {appointments.map((appointment: Appointment) => {
                            const days = parseWeekDays(appointment.week_day);
                            const qCount = parseQuestionIds(appointment.question_ids).length;
                            const canViewSchedules = auth.user?.permissions?.includes('view-schedules');
                            const isPaid = appointment.appointment_type === '0';
                            const accentColor = isPaid ? '#10b981' : '#3b82f6';
                            const bookUrl = getBookUrl(appointment);
                            const hidden = !visibleIds.has(appointment.id);

                            return (
                                <Card
                                    key={appointment.id}
                                    className={`group flex flex-col overflow-hidden rounded-xl border border-border bg-card transition-all duration-300 hover:-translate-y-1 hover:shadow-lg ${hidden ? 'invisible pointer-events-none absolute -z-10 h-0 w-0 overflow-hidden' : ''}`}
                                    style={{ isolation: 'isolate' }}
                                >
                                    <div style={{ borderBottom: `3px solid ${accentColor}` }}>
                                        <LazyIframePreview src={bookUrl} title={appointment.appointment_name} />
                                    </div>

                                    {/* Header */}
                                    <div className="px-3.5 pt-3.5 pb-2.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="line-clamp-2 text-[14.5px] font-semibold leading-snug text-foreground flex-1 order-first rtl:order-last">
                                                {appointment.appointment_name}
                                            </p>
                                            <span className={`shrink-0 px-2 py-0.5 rounded-full text-xs font-medium order-first rtl:order-last ${isPaid ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'}`}>
                                                {isPaid ? t('Paid') : t('Free')}
                                            </span>
                                        </div>
                                    </div>

                                    {/* Meta */}
                                    <div className="px-4 py-2.5">
                                        <div className="flex items-center gap-4 border-b border-border pb-2.5 mb-2.5">
                                            <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                <Clock className="h-3.5 w-3.5" />
                                                <span className="font-semibold text-foreground">{appointment.duration} {t('min')}</span>
                                            </div>
                                            <div className="flex items-center gap-1.5 text-xs">
                                                <Phone className="h-3.5 w-3.5 text-muted-foreground" />
                                                <span className={`font-semibold ${appointment.phone_enabled ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground'}`}>
                                                    {appointment.phone_enabled ? t('Phone enabled') : t('No phone')}
                                                </span>
                                            </div>
                                        </div>

                                        {/* Days */}
                                        {days.length > 0 && (
                                            <div className="flex items-start gap-1.5 pb-3">
                                                <CalendarIcon className="mt-0.5 h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                                                <div className="flex flex-wrap gap-1">
                                                    {days.map((d: string) => (
                                                        <span key={d} className="bg-muted px-2 py-0.5 rounded-full text-[10.5px] font-medium bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300">
                                                            {t(DAY_MAP[d] ?? d).slice(0, 3)}
                                                        </span>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        {/* Stats */}
                                        <div className="flex gap-2">
                                            {canViewSchedules && (
                                                <div className="flex flex-1 items-center gap-2 rounded-lg bg-muted px-2.5 py-1.5">
                                                    <div className="flex items-center justify-center rounded-md bg-violet-100 dark:bg-violet-900/40 p-1">
                                                        <CalendarIcon className="h-3 w-3 text-violet-600 dark:text-violet-400" />
                                                    </div>
                                                    <div>
                                                        <p className="text-sm font-bold leading-none text-foreground">{appointment.schedules_count ?? 0}</p>
                                                        <p className="mt-0.5 text-[9px] text-muted-foreground">{t('Schedules')}</p>
                                                    </div>
                                                </div>
                                            )}
                                            <div className="flex flex-1 items-center gap-2 rounded-lg bg-muted px-2.5 py-1.5">
                                                <div className="flex items-center justify-center rounded-md bg-amber-100 dark:bg-amber-900/40 p-1">
                                                    <FileText className="h-3 w-3 text-amber-600 dark:text-amber-400" />
                                                </div>
                                                <div>
                                                    <p className="text-sm font-bold leading-none text-foreground">{qCount}</p>
                                                    <p className="mt-0.5 text-[9px] text-muted-foreground">{t('Questions')}</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Footer */}
                                    <div className="mt-auto flex items-center justify-between gap-2 border-t border-border bg-muted/40 px-3 py-2.5">
                                        {auth.user?.permissions?.includes('copy-appointment-link') ? (
                                            <Button
                                                variant={copiedCode === appointment.encrypted_id ? 'default' : 'outline'}
                                                size="sm"
                                                onClick={() => copyAppointmentLink(appointment.encrypted_id, bookUrl)}
                                                className={`h-8 gap-1.5 rounded-lg px-3 text-xs font-semibold order-first rtl:order-last ${copiedCode === appointment.encrypted_id
                                                    ? 'bg-emerald-600 hover:bg-emerald-600 text-white'
                                                    : ''}`}
                                            >
                                                {copiedCode === appointment.encrypted_id ? <Copy className="h-3.5 w-3.5" /> : <Link className="h-3.5 w-3.5" />}
                                                {copiedCode === appointment.encrypted_id ? t('Copied!') : t('Copy Link')}
                                            </Button>
                                        ) : <div className="order-first rtl:order-last" />}

                                        <div className="flex items-center gap-0.5 order-first rtl:order-last">
                                            <TooltipProvider>
                                                {auth.user?.permissions?.includes('view-appointments-calendar') && (
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button variant="ghost" size="sm"
                                                                onClick={() => router.get(route('appointment.calendar.index'), { appointment_id: appointment.id })}
                                                                className="h-8 w-8 p-0 text-orange-600 hover:text-orange-700">
                                                                <CalendarIcon className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent><p>{t('View Schedules')}</p></TooltipContent>
                                                    </Tooltip>
                                                )}
                                                {auth.user?.permissions?.includes('view-appointments') && (
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button variant="ghost" size="sm" onClick={() => openModal('view', appointment)}
                                                                className="h-8 w-8 p-0 text-green-600 hover:text-green-700">
                                                                <Eye className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                    </Tooltip>
                                                )}
                                                {auth.user?.permissions?.includes('edit-appointments') && (
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button variant="ghost" size="sm"
                                                                onClick={() => router.visit(route('appointment.appointments.edit', appointment.id) + '?from=active-forms')}
                                                                className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700">
                                                                <EditIcon className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                    </Tooltip>
                                                )}
                                                {auth.user?.permissions?.includes('delete-appointments') && (
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(appointment.id)}
                                                                className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                                                <Trash2 className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                    </Tooltip>
                                                )}
                                            </TooltipProvider>
                                        </div>
                                    </div>
                                </Card>
                            );
                        })}
                    </div>

                    {!(appointments.length > 0 && visibleCount !== 0) && (
                        <NoRecordsFound
                            icon={CalendarIcon}
                            title={hasAnyFilterApplied ? t('No results found') : t('No active appointment forms')}
                            description={hasAnyFilterApplied ? t('No appointment forms match your filters.') : t('Create an appointment and enable it to see it here.')}
                            hasFilters={hasAnyFilterApplied}
                            onClearFilters={() => { setSearch(''); setTypeFilter('all'); }}
                            createPermission="create-appointments"
                            onCreateClick={() => router.visit(route('appointment.appointments.create') + '?from=active-forms')}
                            createButtonText={t('Create Appointment')}
                            className="h-auto py-16"
                        />
                    )}
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'view' && modalState.data && (
                    <ViewAppointment
                        appointment={modalState.data}
                        allQuestions={allQuestions}
                        onClose={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Appointment')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
