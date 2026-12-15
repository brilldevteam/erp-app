import { useState, useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { toast } from 'sonner';
import { Building, LayoutGrid, Save } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link, router, usePage } from '@inertiajs/react';
import { CountrySelect } from '@/components/country-select';

interface CompanySettings {
  company_name: string;
  company_address: string;
  company_city: string;
  company_state: string;
  company_country: string;
  company_zipcode: string;
  company_telephone: string;
  company_email_from_name: string;
  registration_number: string;
  company_email: string;
  vat_gst_number_switch: string;
  tax_type: string;
  tax_number: string;
  [key: string]: any;
}

interface CompanySettingsProps {
  userSettings?: Record<string, string>;
  auth?: any;
}

export default function CompanySettings({ userSettings, auth }: CompanySettingsProps) {
  const { t } = useTranslation();
  const { industry } = usePage().props as { industry?: { key: string; name: string; canChange?: boolean } | null };
  const isOwner = auth?.user?.roles?.includes('company');
  const [isLoading, setIsLoading] = useState(false);
  const canEdit = auth?.user?.permissions?.includes('edit-company-settings');

  const [settings, setSettings] = useState<CompanySettings>({
    company_name: userSettings?.company_name || '',
    company_address: userSettings?.company_address || '',
    company_city: userSettings?.company_city || '',
    company_state: userSettings?.company_state || '',
    company_country: userSettings?.company_country || '',
    company_zipcode: userSettings?.company_zipcode || '',
    company_telephone: userSettings?.company_telephone || '',
    company_email_from_name: userSettings?.company_email_from_name || '',
    registration_number: userSettings?.registration_number || '',
    company_email: userSettings?.company_email || '',
    vat_gst_number_switch: userSettings?.vat_gst_number_switch || 'off',
    tax_type: userSettings?.tax_type || 'VAT',
    tax_number: userSettings?.tax_number || '',
  });

  useEffect(() => {
    if (userSettings) {
      setSettings({
        company_name: userSettings?.company_name || '',
        company_address: userSettings?.company_address || '',
        company_city: userSettings?.company_city || '',
        company_state: userSettings?.company_state || '',
        company_country: userSettings?.company_country || '',
        company_zipcode: userSettings?.company_zipcode || '',
        company_telephone: userSettings?.company_telephone || '',
        company_email_from_name: userSettings?.company_email_from_name || '',
        registration_number: userSettings?.registration_number || '',
        company_email: userSettings?.company_email || '',
        vat_gst_number_switch: userSettings?.vat_gst_number_switch || 'off',
        tax_type: userSettings?.tax_type || 'VAT',
        tax_number: userSettings?.tax_number || '',
      });
    }
  }, [userSettings]);

  const handleInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const { name, value } = e.target;
    setSettings(prev => ({ ...prev, [name]: value }));
  };

  const handleSwitchChange = (checked: boolean) => {
    setSettings(prev => ({ ...prev, vat_gst_number_switch: checked ? 'on' : 'off' }));
  };

  const handleTaxTypeChange = (value: string) => {
    setSettings(prev => ({ ...prev, tax_type: value }));
  };

  const saveSettings = () => {
    setIsLoading(true);

    router.post(route('settings.company.update'), {
      settings: settings
    }, {
      preserveScroll: true,
      onSuccess: (page) => {
        setIsLoading(false);
        const successMessage = (page.props.flash as any)?.success;
        const errorMessage = (page.props.flash as any)?.error;

        if (successMessage) {
          toast.success(successMessage);
          router.reload({ only: ['globalSettings'] });
        } else if (errorMessage) {
          toast.error(errorMessage);
        }
      },
      onError: (errors) => {
        setIsLoading(false);
        const errorMessage = errors.error || Object.values(errors).join(', ') || t('Failed to save company settings');
        toast.error(errorMessage);
      }
    });
  };

  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between">
        <div className="order-1 rtl:order-2">
          <CardTitle className="flex items-center gap-2 text-lg">
            <Building className="h-5 w-5" />
            {t('Company Settings')}
          </CardTitle>
          <p className="text-sm text-muted-foreground mt-1">
            {t('Configure your company information and details')}
          </p>
        </div>
        {canEdit && (
          <Button className="order-2 rtl:order-1" onClick={saveSettings} disabled={isLoading} size="sm">
            <Save className="h-4 w-4 mr-2" />
            {isLoading ? t('Saving...') : t('Save Changes')}
          </Button>
        )}
      </CardHeader>
      <CardContent>
        {isOwner && industry?.canChange && (
          <div className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-muted/40 p-4">
            <div className="flex items-center gap-3">
              <span className="flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"><LayoutGrid className="h-5 w-5" /></span>
              <div>
                <p className="text-sm font-medium">{t('Industry and tools')}: {t(industry?.name ?? 'General')}</p>
                <p className="text-xs text-muted-foreground">{t('Choose which tools your company uses. Everything else is hidden.')}</p>
              </div>
            </div>
            <Button asChild size="sm" variant="outline"><Link href={route('onboarding.edit')}>{t('Change industry and tools')}</Link></Button>
          </div>
        )}
        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
          <div className="space-y-3">
            <Label htmlFor="company_name">{t('Company Name')}</Label>
            <Input
              id="company_name"
              name="company_name"
              value={settings.company_name}
              onChange={handleInputChange}
              placeholder={t('Enter company name')}
              disabled={!canEdit}
            />
          </div>

          <div className="space-y-3">
            <Label htmlFor="registration_number">{t('Registration Number')}</Label>
            <Input
              id="registration_number"
              name="registration_number"
              value={settings.registration_number}
              onChange={handleInputChange}
              placeholder={t('Enter registration number')}
              disabled={!canEdit}
            />
          </div>

          <div className="space-y-3 md:col-span-2">
            <Label htmlFor="company_address">{t('Company Address')}</Label>
            <Input
              id="company_address"
              name="company_address"
              value={settings.company_address}
              onChange={handleInputChange}
              placeholder={t('Enter company address')}
              disabled={!canEdit}
            />
          </div>

          <div className="space-y-3">
            <Label htmlFor="company_city">{t('City')}</Label>
            <Input
              id="company_city"
              name="company_city"
              value={settings.company_city}
              onChange={handleInputChange}
              placeholder={t('Enter city')}
              disabled={!canEdit}
            />
          </div>

          <div className="space-y-3">
            <Label htmlFor="company_state">{t('State')}</Label>
            <Input
              id="company_state"
              name="company_state"
              value={settings.company_state}
              onChange={handleInputChange}
              placeholder={t('Enter state')}
              disabled={!canEdit}
            />
          </div>

          <div className="space-y-3">
            <Label htmlFor="company_country">{t('Country')}</Label>
            <CountrySelect
              id="company_country"
              countryName={settings.company_country}
              disabled={!canEdit}
              onChange={({ name }) => setSettings(prev => ({ ...prev, company_country: name }))}
            />
          </div>

          <div className="space-y-3">
            <Label htmlFor="company_zipcode">{t('Zip Code')}</Label>
            <Input
              id="company_zipcode"
              name="company_zipcode"
              value={settings.company_zipcode}
              onChange={handleInputChange}
              placeholder={t('Enter zip code')}
              disabled={!canEdit}
            />
          </div>

          <div className="space-y-3">
            <Label htmlFor="company_telephone">{t('Telephone')}</Label>
            <Input
              id="company_telephone"
              name="company_telephone"
              value={settings.company_telephone}
              onChange={handleInputChange}
              placeholder={t('Enter telephone number')}
              disabled={!canEdit}
            />
          </div>

          <div className="space-y-3">
            <Label htmlFor="company_email">{t('Company Email')}</Label>
            <Input
              id="company_email"
              name="company_email"
              type="email"
              value={settings.company_email}
              onChange={handleInputChange}
              placeholder={t('Enter company email')}
              disabled={!canEdit}
            />
          </div>

          <div className="space-y-3 md:col-span-2">
            <Label htmlFor="company_email_from_name">{t('Email From Name')}</Label>
            <Input
              id="company_email_from_name"
              name="company_email_from_name"
              value={settings.company_email_from_name}
              onChange={handleInputChange}
              placeholder={t('Enter email from name')}
              disabled={!canEdit}
            />
            <p className="text-xs text-muted-foreground">
              {t('Name that appears in the "From" field of emails sent by the system')}
            </p>
          </div>

          <div className="space-y-3 md:col-span-2">
            <div className="flex items-center gap-4">
              <Label htmlFor="vat_gst_number_switch">{t('Tax Number')}</Label>
              <Switch
                id="vat_gst_number_switch"
                checked={settings.vat_gst_number_switch === 'on'}
                onCheckedChange={handleSwitchChange}
                disabled={!canEdit}
              />
              {settings.vat_gst_number_switch === 'on' && (
                <>
                  <RadioGroup
                    value={settings.tax_type}
                    onValueChange={handleTaxTypeChange}
                    className="flex gap-4"
                    disabled={!canEdit}
                  >
                    <div className="flex items-center space-x-2">
                      <RadioGroupItem value="VAT" id="vat" disabled={!canEdit} />
                      <Label htmlFor="vat">{t('VAT Number')}</Label>
                    </div>
                    <div className="flex items-center space-x-2">
                      <RadioGroupItem value="GST" id="gst" disabled={!canEdit} />
                      <Label htmlFor="gst">{t('GST Number')}</Label>
                    </div>
                  </RadioGroup>
                  <Input
                    name="tax_number"
                    value={settings.tax_number}
                    onChange={handleInputChange}
                    placeholder={t('Enter VAT / GST Number')}
                    className="flex-1"
                    disabled={!canEdit}
                  />
                </>
              )}
            </div>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}