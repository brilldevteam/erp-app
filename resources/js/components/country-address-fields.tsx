import { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { CountrySelect } from '@/components/country-select';
import { Input } from '@/components/ui/input';
import InputError from '@/components/ui/input-error';
import { Label } from '@/components/ui/label';
import { CountryAddress, addressCountryCode } from '@/types/address';

// Fields each address layout uses. When the country moves to another layout,
// values typed for the old layout are cleared so they are not saved by mistake.
const LAYOUT_FIELDS: Record<'QA' | 'SA' | 'OTHER', Array<keyof CountryAddress>> = {
    QA: ['zone_number', 'street_number', 'building_number'],
    SA: ['building_number', 'street_name', 'district', 'city', 'zip_code', 'secondary_number'],
    OTHER: ['address_line_1', 'address_line_2', 'city', 'state', 'zip_code'],
};
const ALL_LAYOUT_FIELDS = Array.from(new Set(Object.values(LAYOUT_FIELDS).flat()));
const layoutOf = (code: string): 'QA' | 'SA' | 'OTHER' => (code === 'QA' || code === 'SA' ? code : 'OTHER');

const switchCountry = (address: CountryAddress, countryCode: string, name: string): CountryAddress => {
    const next: CountryAddress = { ...address, country_code: countryCode, country: name };
    const from = layoutOf(addressCountryCode(address));
    const to = layoutOf(countryCode);
    if (from === to || (!address.country && !address.country_code)) return next;
    ALL_LAYOUT_FIELDS.filter((field) => !LAYOUT_FIELDS[to].includes(field)).forEach((field) => {
        (next as unknown as Record<string, string>)[field] = '';
    });
    return next;
};

/** Normal address lines still holding text on a Qatar / Saudi address that the country layout does not show. */
export const legacyAddressFields = (address: Partial<CountryAddress>, code: string): Array<keyof CountryAddress> => {
    if (code !== 'QA' && code !== 'SA') return [];
    const hidden = LAYOUT_FIELDS.OTHER.filter((key) => !LAYOUT_FIELDS[code].includes(key));
    return hidden.some((key) => String(address[key] ?? '').trim() !== '') ? hidden : [];
};

interface CountryAddressFieldsProps {
    prefix: string;
    address: CountryAddress;
    onChange: (address: CountryAddress) => void;
    errors: Record<string, string | undefined>;
    addressLineOneLabel?: string;
    addressLineOnePlaceholder?: string;
    afterCountry?: ReactNode;
    requireAddressDetails?: boolean;
}

export function CountryAddressFields({
    prefix,
    address,
    onChange,
    errors,
    addressLineOneLabel,
    addressLineOnePlaceholder,
    afterCountry,
    requireAddressDetails = true,
}: CountryAddressFieldsProps) {
    const { t } = useTranslation();
    const code = addressCountryCode(address);
    const idPrefix = prefix.replace(/[^a-zA-Z0-9_-]/g, '_');
    const update = (field: keyof CountryAddress, value: string) => onChange({ ...address, [field]: value });
    // Qatar / Saudi records saved as plain address lines (before the country fields existed):
    // keep those lines visible so they are not hidden or lost.
    const legacyFields = legacyAddressFields(address, code);
    const field = (
        key: keyof CountryAddress,
        label: string,
        placeholder: string,
        options: { required?: boolean; inputMode?: 'numeric' | 'text'; pattern?: string; maxLength?: number } = {},
    ) => (
        <div>
            <Label htmlFor={`${idPrefix}_${key}`} required={options.required}>{label}</Label>
            <Input
                id={`${idPrefix}_${key}`}
                value={address[key] || ''}
                onChange={(event) => update(key, event.target.value)}
                placeholder={placeholder}
                required={options.required}
                inputMode={options.inputMode}
                pattern={options.pattern}
                maxLength={options.maxLength}
            />
            <InputError message={errors[`${prefix}.${key}`]} />
        </div>
    );

    return (
        <div className="space-y-4">
            <div>
                <Label htmlFor={`${idPrefix}_country`} required={requireAddressDetails}>{t('Country')}</Label>
                <CountrySelect
                    id={`${idPrefix}_country`}
                    value={code}
                    countryName={address.country}
                    invalid={Boolean(errors[`${prefix}.country`] || errors[`${prefix}.country_code`])}
                    onChange={({ code: countryCode, name }) => onChange(switchCountry(address, countryCode, name))}
                />
                <InputError message={errors[`${prefix}.country`] || errors[`${prefix}.country_code`]} />
            </div>

            {afterCountry}

            {code === 'QA' ? (
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    {field('zone_number', t('Zone Number'), t('Enter zone number'), { inputMode: 'numeric', pattern: '[0-9]+' })}
                    {field('street_number', t('Street Number'), t('Enter street number'), { inputMode: 'numeric', pattern: '[0-9]+' })}
                    {field('building_number', t('Building Number'), t('Enter building number'), { inputMode: 'numeric', pattern: '[0-9]+' })}
                </div>
            ) : code === 'SA' ? (
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {field('building_number', t('Building Number'), t('Enter 4-digit building number'), { required: requireAddressDetails, inputMode: 'numeric', pattern: '[0-9]{4}', maxLength: 4 })}
                    {field('street_name', t('Street Name'), t('Enter street name'), { required: requireAddressDetails })}
                    {field('district', t('District'), t('Enter district'), { required: requireAddressDetails })}
                    {field('city', t('City'), t('Enter city'), { required: requireAddressDetails })}
                    {field('zip_code', t('Postal Code'), t('Enter 5-digit postal code'), { required: requireAddressDetails, inputMode: 'numeric', pattern: '[0-9]{5}', maxLength: 5 })}
                    {field('secondary_number', t('Secondary Number'), t('Enter 4-digit secondary number'), { required: requireAddressDetails, inputMode: 'numeric', pattern: '[0-9]{4}', maxLength: 4 })}
                </div>
            ) : (code || address.country) ? (
                <>
                    {field('address_line_1', addressLineOneLabel || t('Address Line 1'), addressLineOnePlaceholder || t('Enter address'), { required: requireAddressDetails })}
                    {field('address_line_2', t('Address Line 2'), t('Apartment, suite, etc. (optional)'))}
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {field('city', t('City'), t('Enter city'), { required: requireAddressDetails })}
                        {field('state', t('State / Province'), t('Enter state or province'), { required: requireAddressDetails })}
                        {field('zip_code', t('ZIP / Postal Code'), t('Enter ZIP or postal code'), { required: requireAddressDetails })}
                    </div>
                </>
            ) : null}

            {legacyFields.length > 0 && (
                <div className="space-y-4 rounded-md border border-dashed p-3">
                    <p className="text-xs text-muted-foreground">{t('Address saved before the country fields were added. Keep, edit or clear it.')}</p>
                    {legacyFields.includes('address_line_1') && field('address_line_1', addressLineOneLabel || t('Address Line 1'), addressLineOnePlaceholder || t('Enter address'))}
                    {legacyFields.includes('address_line_2') && field('address_line_2', t('Address Line 2'), t('Apartment, suite, etc. (optional)'))}
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {legacyFields.includes('city') && field('city', t('City'), t('Enter city'))}
                        {legacyFields.includes('state') && field('state', t('State / Province'), t('Enter state or province'))}
                        {legacyFields.includes('zip_code') && field('zip_code', t('ZIP / Postal Code'), t('Enter ZIP or postal code'))}
                    </div>
                </div>
            )}
        </div>
    );
}
