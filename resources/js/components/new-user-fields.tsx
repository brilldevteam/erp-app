import { useTranslation } from 'react-i18next';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { PhoneInputComponent } from '@/components/ui/phone-input';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

// "Existing / New" option of module forms that link a record to a user.
// The new user gets the module's role on the server, so there is no role field here.

export type UserMode = 'existing' | 'new';

export interface NewUserFormData {
    user_mode?: UserMode;
    name?: string;
    email?: string;
    mobile_no?: string;
    password?: string;
    password_confirmation?: string;
    // Only on forms that use RoleField
    role_id?: string;
}

type NewUserField = keyof NewUserFormData;

export const newUserFormDefaults: NewUserFormData = {
    user_mode: 'new',
    name: '',
    email: '',
    mobile_no: '',
    password: '',
    password_confirmation: '',
};

// Fields that are only sent in "new" mode
export const newUserFieldKeys: string[] = ['name', 'email', 'mobile_no', 'password', 'password_confirmation', 'role_id'];

interface UserModeRadioProps {
    value?: UserMode;
    onChange: (value: UserMode) => void;
    existingLabel?: string;
    newLabel?: string;
    className?: string;
}

export function UserModeRadio({ value = 'new', onChange, existingLabel, newLabel, className = 'flex gap-6 mt-2' }: UserModeRadioProps) {
    const { t } = useTranslation();
    // Radix stamps dir="ltr" on the group unless told otherwise, which kept it unmirrored in RTL
    const dir = typeof document !== 'undefined' && document.documentElement.dir === 'rtl' ? 'rtl' : 'ltr';

    return (
        <RadioGroup dir={dir} value={value} onValueChange={(mode) => onChange(mode as UserMode)} className={className}>
            <div className="flex items-center gap-2">
                <RadioGroupItem value="new" id="user_mode_new" />
                <Label htmlFor="user_mode_new" className="cursor-pointer">{newLabel ?? t('New')}</Label>
            </div>
            <div className="flex items-center gap-2">
                <RadioGroupItem value="existing" id="user_mode_existing" />
                <Label htmlFor="user_mode_existing" className="cursor-pointer">{existingLabel ?? t('Existing')}</Label>
            </div>
        </RadioGroup>
    );
}

interface NewUserFieldsProps {
    data: NewUserFormData;
    setData: (key: NewUserField, value: string) => void;
    errors: Partial<Record<string, string>>;
    className?: string;
    // false on edit forms, where only name, email and mobile are changed
    withPassword?: boolean;
}

// Same fields as the user create form, without role and login status
export function NewUserFields({ data, setData, errors, className = 'space-y-4', withPassword = true }: NewUserFieldsProps) {
    const { t } = useTranslation();

    return (
        <div className={className}>
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <Label htmlFor="new_name">{t('Name')}</Label>
                    <Input
                        id="new_name"
                        value={data.name || ''}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder={t('Enter full name')}
                        required
                    />
                    <InputError message={errors.name} />
                </div>
                <div>
                    <Label htmlFor="new_email">{t('Email')}</Label>
                    <Input
                        id="new_email"
                        type="email"
                        value={data.email || ''}
                        onChange={(e) => setData('email', e.target.value)}
                        placeholder={t('Enter email address')}
                        required
                    />
                    <InputError message={errors.email} />
                </div>
            </div>
            <div>
                <PhoneInputComponent
                    label={t('Mobile Number')}
                    value={data.mobile_no || ''}
                    onChange={(value) => setData('mobile_no', value)}
                    placeholder="+1234567890"
                    error={errors.mobile_no}
                />
            </div>
            {withPassword && (
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <Label htmlFor="new_password">{t('Password')}</Label>
                        <Input
                            id="new_password"
                            type="password"
                            value={data.password || ''}
                            onChange={(e) => setData('password', e.target.value)}
                            placeholder={t('Enter password')}
                            required
                        />
                        <InputError message={errors.password} />
                    </div>
                    <div>
                        <Label htmlFor="new_password_confirmation">{t('Confirm Password')}</Label>
                        <Input
                            id="new_password_confirmation"
                            type="password"
                            value={data.password_confirmation || ''}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            placeholder={t('Confirm password')}
                            required
                        />
                        <InputError message={errors.password_confirmation} />
                    </div>
                </div>
            )}
            <InputError message={errors.user_mode} />
        </div>
    );
}

export interface RoleOption {
    id: number;
    label: string;
}

interface RoleFieldProps {
    roles: RoleOption[];
    value?: string;
    onChange: (value: string) => void;
    error?: string;
    className?: string;
}

// Role of the new user, for forms where the role is chosen instead of fixed by the module
export function RoleField({ roles, value, onChange, error, className }: RoleFieldProps) {
    const { t } = useTranslation();

    return (
        <div className={className}>
            <Label htmlFor="new_role_id" required>{t('Role')}</Label>
            <Select value={value || ''} onValueChange={onChange} required>
                <SelectTrigger id="new_role_id">
                    <SelectValue placeholder={t('Select Role')} />
                </SelectTrigger>
                <SelectContent searchable={true}>
                    {roles.map((role) => (
                        <SelectItem key={role.id} value={role.id.toString()}>{role.label}</SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}
