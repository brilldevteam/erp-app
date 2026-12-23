import { useTranslation } from 'react-i18next';
import { CountrySelect } from '@/components/country-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';

/**
 * Employee nationality (2-letter country code). Optional and never guessed: it is not taken from the
 * address country, the passport or the QID, so it is only what the user picks.
 */
export function NationalityField({ value, onChange, error }: { value?: string | null; onChange: (code: string) => void; error?: string }) {
    const { t } = useTranslation();

    return (
        <div>
            <Label htmlFor="nationality_code">{t('Nationality')}</Label>
            <div className="mt-1 flex items-center gap-2">
                <div className="flex-1">
                    <CountrySelect id="nationality_code" value={value || ''} onChange={(country) => onChange(country.code)} invalid={!!error} />
                </div>
                {value && <Button type="button" variant="ghost" size="sm" onClick={() => onChange('')}>{t('Clear value')}</Button>}
            </div>
            <p className="mt-1 text-xs text-muted-foreground">{t('Optional. Not taken from the address or passport.')}</p>
            <InputError message={error} />
        </div>
    );
}
