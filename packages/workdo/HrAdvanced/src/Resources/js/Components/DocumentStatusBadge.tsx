import { useTranslation } from 'react-i18next';
import { Pill } from '@/components/list-kit';

const tones: Record<string, 'emerald' | 'amber' | 'rose' | 'slate' | 'blue'> = {
    valid: 'emerald',
    expiring_90: 'blue',
    expiring_60: 'amber',
    expiring_30: 'amber',
    expired: 'rose',
};

export function useDocumentStatusLabel() {
    const { t } = useTranslation();
    const labels: Record<string, string> = {
        valid: t('Valid'),
        expiring_90: t('Expires in 90 days'),
        expiring_60: t('Expires in 60 days'),
        expiring_30: t('Expires in 30 days'),
        expired: t('Expired'),
    };
    return (status: string) => labels[status] ?? status;
}

/** Pill for a document status: valid, expiring_90, expiring_60, expiring_30 or expired. */
export default function DocumentStatusBadge({ status }: { status: string }) {
    const label = useDocumentStatusLabel();
    return <Pill tone={tones[status] ?? 'slate'}>{label(status)}</Pill>;
}

export { DocumentStatusBadge };
