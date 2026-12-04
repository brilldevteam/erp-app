import { useTranslation } from 'react-i18next';
import { CountryAddressFields } from '@/components/country-address-fields';
import { Input } from '@/components/ui/input';
import InputError from '@/components/ui/input-error';
import { Label } from '@/components/ui/label';
import { CountryAddress, addressCountryCode, formatCountryAddressLines } from '@/types/address';

// Employees keep their address in flat columns (postal_code instead of zip_code),
// so this maps them to the shared country address fields used for customers.
export interface EmployeeAddressData {
    address_line_1?: string | null;
    address_line_2?: string | null;
    city?: string | null;
    state?: string | null;
    country?: string | null;
    postal_code?: string | null;
    country_code?: string | null;
    zone_number?: string | null;
    street_number?: string | null;
    building_number?: string | null;
    street_name?: string | null;
    district?: string | null;
    secondary_number?: string | null;
    qid_number?: string | null;
    saudi_identity_number?: string | null;
}

const value = (text?: string | null) => (text || '').trim();

export const employeeCountryAddress = (data: EmployeeAddressData): CountryAddress => ({
    country: data.country || '',
    country_code: data.country_code || '',
    address_line_1: data.address_line_1 || '',
    address_line_2: data.address_line_2 || '',
    city: data.city || '',
    state: data.state || '',
    zip_code: data.postal_code || '',
    zone_number: data.zone_number || '',
    street_number: data.street_number || '',
    building_number: data.building_number || '',
    street_name: data.street_name || '',
    district: data.district || '',
    secondary_number: data.secondary_number || '',
});

/** Same required fields as the server: Qatar needs only the country, Saudi Arabia the national address. */
export const employeeAddressComplete = (data: EmployeeAddressData): boolean => {
    if (value(data.country) === '') return false;
    const code = addressCountryCode(employeeCountryAddress(data));
    if (code === 'QA') return true;
    if (code === 'SA') {
        return [data.building_number, data.street_name, data.district, data.city, data.postal_code, data.secondary_number].every((field) => value(field) !== '');
    }
    return [data.address_line_1, data.city, data.state, data.postal_code].every((field) => value(field) !== '');
};

export const employeeAddressText = (data: EmployeeAddressData): string => formatCountryAddressLines(employeeCountryAddress(data)).join(', ');

interface EmployeeAddressFieldsProps<T extends EmployeeAddressData> {
    data: T;
    setData: (callback: (previous: T) => T) => void;
    errors: Partial<Record<string, string>>;
}

export function EmployeeAddressFields<T extends EmployeeAddressData>({ data, setData, errors }: EmployeeAddressFieldsProps<T>) {
    const { t } = useTranslation();
    const address = employeeCountryAddress(data);
    const code = addressCountryCode(address);
    const fieldErrors: Record<string, string | undefined> = {};
    (Object.keys(address) as Array<keyof CountryAddress>).forEach((key) => {
        fieldErrors[`address.${key}`] = errors[key === 'zip_code' ? 'postal_code' : key];
    });

    const identityField = (key: 'qid_number' | 'saudi_identity_number', label: string, placeholder: string, pattern: string, maxLength: number) => (
        <div>
            <Label htmlFor={`employee_${key}`}>{label}</Label>
            <Input
                id={`employee_${key}`}
                value={data[key] || ''}
                onChange={(event) => {
                    const next = event.target.value;
                    setData((previous) => ({ ...previous, [key]: next }));
                }}
                placeholder={placeholder}
                inputMode="numeric"
                pattern={pattern}
                maxLength={maxLength}
            />
            <InputError message={errors[key]} />
        </div>
    );

    return (
        <CountryAddressFields
            prefix="address"
            address={address}
            errors={fieldErrors}
            onChange={(next) => setData((previous) => ({
                ...previous,
                country: next.country || '',
                country_code: next.country_code || '',
                address_line_1: next.address_line_1 || '',
                address_line_2: next.address_line_2 || '',
                city: next.city || '',
                state: next.state || '',
                postal_code: next.zip_code || '',
                zone_number: next.zone_number || '',
                street_number: next.street_number || '',
                building_number: next.building_number || '',
                street_name: next.street_name || '',
                district: next.district || '',
                secondary_number: next.secondary_number || '',
            }))}
            afterCountry={code === 'QA'
                ? identityField('qid_number', t('QID No.'), t('Enter 11-digit QID number'), '[0-9]{11}', 11)
                : code === 'SA'
                    ? identityField('saudi_identity_number', t('National ID / Iqama No.'), t('Enter 10-digit National ID or Iqama number'), '[12][0-9]{9}', 10)
                    : undefined}
        />
    );
}
