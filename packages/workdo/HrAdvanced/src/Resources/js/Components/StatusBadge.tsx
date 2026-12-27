import { useTranslation } from 'react-i18next';
import { Pill } from '@/components/list-kit';

const tones: Record<string, 'emerald' | 'amber' | 'rose' | 'slate' | 'blue'> = {
    working: 'emerald',
    on_leave: 'blue',
    absconded: 'rose',
    under_cancellation: 'amber',
    cancelled: 'slate',
    transferred: 'slate',
};

/** Label for an employee status key (working, on_leave, ...). */
export function useEmployeeStatusLabel() {
    const { t } = useTranslation();
    const labels: Record<string, string> = {
        working: t('Working'),
        on_leave: t('On leave'),
        absconded: t('Absconded'),
        under_cancellation: t('Under cancellation'),
        cancelled: t('Cancelled'),
        transferred: t('Transferred'),
    };
    return (status: string | null | undefined) => (status ? labels[status] ?? status : t('No profile'));
}

/** Pill showing the employee status. A missing status shows "No profile". */
export default function StatusBadge({ status }: { status?: string | null }) {
    const label = useEmployeeStatusLabel();
    return <Pill tone={status ? tones[status] ?? 'slate' : 'slate'}>{label(status)}</Pill>;
}

export { StatusBadge };
