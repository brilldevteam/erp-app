import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { InputError } from '@/components/ui/input-error';
import { useTranslation } from 'react-i18next';

export type CostCentreOption = { id: number; code: string; name: string; is_active: boolean };

type Props = {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    options: CostCentreOption[];
    error?: string;
    showLabel?: boolean;
};

export default function CostCentreSelect({ id = 'cost_centre_id', value, onChange, options, error, showLabel = true }: Props) {
    const { t } = useTranslation();

    return <div>
        <Label htmlFor={id} className={showLabel ? undefined : 'sr-only'}>{t('Cost Centre')}</Label>
        <Select value={value || 'none'} onValueChange={(next) => onChange(next === 'none' ? '' : next)}>
            <SelectTrigger id={id}><SelectValue placeholder={t('Not assigned')} /></SelectTrigger>
            <SelectContent searchable>
                <SelectItem value="none">{t('Not assigned')}</SelectItem>
                {options.map((centre) => <SelectItem key={centre.id} value={String(centre.id)} disabled={!centre.is_active && value !== String(centre.id)}>
                    {centre.code} - {centre.name}{!centre.is_active ? ` (${t('Inactive')})` : ''}
                </SelectItem>)}
            </SelectContent>
        </Select>
        <InputError message={error} />
    </div>;
}
