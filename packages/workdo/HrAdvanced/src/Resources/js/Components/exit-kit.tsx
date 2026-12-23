import type { ReactNode } from 'react';
import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Check } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Pill } from '@/components/list-kit';
import { Notice } from './leave-kit';

/* Shared types, labels, status pills, stepper and a generic action dialog for the HR Advanced exit pages (Release 4). */

export type Tone = 'blue' | 'emerald' | 'amber' | 'rose' | 'slate';

export interface NameOpt { id: number; name_en: string; name_ar?: string | null }
export interface ExitEmployeeOpt { id: number; employee_no: string | null; name: string | null }

export const personLabel = (e: { employee_no: string | null; name: string | null }) => `${e.employee_no ? `${e.employee_no} - ` : ''}${e.name ?? ''}`;

export function useExitTypeLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        resignation: t('Resignation'),
        termination: t('Termination'),
        illness: t('Illness'),
        contract_end_1y: t('Contract ended (1 year)'),
        contract_end_2y: t('Contract ended (2 years)'),
        absconded: t('Absconded'),
        death: t('Death'),
    };
}

export function useOutcomeLabels(): Record<string, string> {
    const { t } = useTranslation();
    return { change_employer: t('Change of employer (transfer)'), cancel_and_leave: t('Cancel the residence permit and leave') };
}

export function useFinalStatusLabels(): Record<string, string> {
    const { t } = useTranslation();
    return { cancelled: t('Cancelled (left the country)'), transferred: t('Transferred to another employer') };
}

export function useExitStatusLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        draft: t('Draft'),
        in_approval: t('In approval'),
        clearance: t('Clearance'),
        settlement: t('Settlement'),
        closed: t('Closed'),
        cancelled: t('Cancelled'),
    };
}

export const exitTone = (status: string): Tone =>
    ({ draft: 'slate', in_approval: 'amber', clearance: 'blue', settlement: 'blue', closed: 'emerald', cancelled: 'slate' } as Record<string, Tone>)[status] ?? 'slate';

export function ExitStatusPill({ status }: { status: string }) {
    const labels = useExitStatusLabels();
    return <Pill tone={exitTone(status)}>{labels[status] ?? status}</Pill>;
}

export function useSettlementStatusLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        draft: t('Draft'),
        calculated: t('Calculated'),
        in_approval: t('In approval'),
        approved: t('Approved'),
        posted: t('Posted'),
        void: t('Void'),
    };
}

export const settlementTone = (status: string): Tone =>
    ({ draft: 'slate', calculated: 'blue', in_approval: 'amber', approved: 'emerald', posted: 'emerald', void: 'rose' } as Record<string, Tone>)[status] ?? 'slate';

export function SettlementStatusPill({ status }: { status: string }) {
    const labels = useSettlementStatusLabels();
    return <Pill tone={settlementTone(status)}>{labels[status] ?? status}</Pill>;
}

/** Event keys written by the exit services. An unknown key is shown as readable text. */
export function useExitEventLabel() {
    const { t } = useTranslation();
    const labels: Record<string, string> = {
        created: t('Case created'),
        updated: t('Case updated'),
        imported: t('Imported'),
        cancellation_form_created: t('Cancellation form created'),
        cancellation_submitted: t('Cancellation request submitted'),
        cancellation_approved: t('Cancellation approved'),
        cancellation_rejected: t('Cancellation rejected'),
        cancellation_returned: t('Cancellation returned for changes'),
        clearance_opened: t('Clearance opened'),
        clearance_section_done: t('Clearance section signed'),
        clearance_approved: t('Clearance completed'),
        clearance_rejected: t('Clearance rejected'),
        clearance_returned: t('Clearance returned for changes'),
        handover_note_confirmed: t('Work handover note confirmed'),
        task_added: t('Task added'),
        task_done: t('Task completed'),
        absconded: t('Marked as absconded'),
        found: t('Marked as found'),
        settlement_calculated: t('Settlement calculated'),
        settlement_calc_failed: t('Settlement calculation failed'),
        settlement_submitted: t('Settlement submitted for approval'),
        settlement_step_approved: t('Settlement step approved'),
        settlement_approved: t('Settlement approved'),
        settlement_rejected: t('Settlement rejected'),
        settlement_returned: t('Settlement returned for changes'),
        settlement_approval_cancelled: t('Settlement approval cancelled'),
        settlement_posted: t('Settlement posted'),
        settlement_printed: t('Settlement printed'),
        settlement_downloaded: t('Settlement PDF downloaded'),
        closed: t('Case closed'),
        cancelled: t('Case cancelled'),
    };
    return (action: string) => labels[action] ?? (action.replace(/_/g, ' ').replace(/^./, c => c.toUpperCase()));
}

/* ---------------------------------------------------------------- stepper */

const STEP_INDEX: Record<string, number> = { draft: 0, in_approval: 1, clearance: 2, settlement: 3, closed: 4 };

/** Request -> Approval -> Clearance -> Settlement -> Closed. A cancelled case shows no current step. */
export function ExitStepper({ status }: { status: string }) {
    const { t } = useTranslation();
    const steps = [t('Request'), t('Approval'), t('Clearance'), t('Settlement'), t('Closed')];
    const current = STEP_INDEX[status] ?? -1;
    return (
        <ol className="grid grid-cols-5 gap-1.5" aria-label={t('Progress of the exit case')}>
            {steps.map((label, i) => {
                const done = current > i || status === 'closed';
                const active = current === i && status !== 'closed';
                return (
                    <li key={label} className="min-w-0" aria-current={active ? 'step' : undefined}>
                        <div className={`h-1.5 rounded-full ${done ? 'bg-emerald-500' : active ? 'bg-primary' : 'bg-slate-200 dark:bg-white/10'}`} />
                        <p className={`mt-1.5 flex items-center gap-1 text-[11px] leading-tight sm:text-xs ${active ? 'font-semibold text-foreground' : 'text-muted-foreground'}`}>
                            {done && <Check className="h-3 w-3 shrink-0 text-emerald-600" aria-hidden />}
                            <span className="min-w-0 break-words">{label}</span>
                        </p>
                    </li>
                );
            })}
        </ol>
    );
}

/* ---------------------------------------------------------------- generic action dialog */

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export interface ActionForm { data: Record<string, any>; setData: (key: string, value: any) => void; errors: Record<string, string | undefined> }

/**
 * One dialog for a simple POST/PUT action. Mount it only while open (the form state starts fresh each time).
 * `children` draws the fields; `canSubmit` decides when the button is enabled; `transform` shapes the body (for example the signature).
 */
export function ActionDialog({ title, description, url, method = 'post', initial, submitLabel, destructive = false, wide = false, forceFormData = false, canSubmit, transform, onClose, children }: {
    title: string;
    description?: string;
    url: string;
    method?: 'post' | 'put';
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    initial: Record<string, any>;
    submitLabel: string;
    destructive?: boolean;
    wide?: boolean;
    forceFormData?: boolean;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    canSubmit?: (data: Record<string, any>) => boolean;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    transform?: (data: Record<string, any>) => Record<string, any>;
    onClose: () => void;
    children: (form: ActionForm) => ReactNode;
}) {
    const { t } = useTranslation();
    const form = useForm(initial);
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (transform) form.transform(transform);
        form[method](url, { preserveScroll: true, forceFormData, onSuccess: onClose });
    };
    const general = errors.form ?? errors.error;
    return (
        <Dialog open onOpenChange={open => !open && onClose()}>
            <DialogContent className={`max-h-[92vh] overflow-y-auto ${wide ? 'sm:max-w-xl' : ''}`}>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    {description && <DialogDescription>{description}</DialogDescription>}
                </DialogHeader>
                <form className="space-y-4" onSubmit={submit}>
                    {general && <Notice tone="rose">{general}</Notice>}
                    {children({ data: form.data as Record<string, never>, setData: (k, v) => form.setData(k as never, v as never), errors })}
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button type="button" variant="outline" className="h-11" onClick={onClose}>{t('Close')}</Button>
                        <Button type="submit" className="h-11" variant={destructive ? 'destructive' : 'default'} disabled={form.processing || (canSubmit ? !canSubmit(form.data as Record<string, never>) : false)}>
                            {form.processing ? t('Saving...') : submitLabel}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
