import { useState, useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { toast } from 'sonner';
import { Mail, Save, Send, Server, Lock, User, Eye, EyeOff, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { router } from '@inertiajs/react';

interface EmailSettings {
  provider: string;
  driver: string;
  host: string;
  port: string;
  username: string;
  password: string;
  clear_password: boolean;
  encryption: string;
  fromAddress: string;
}

interface EmailSettingsProps {
  userSettings?: Record<string, string>;
  auth?: any;
  emailProviders?: Record<string, {
    name: string;
    driver: string;
    host: string;
    port: string;
    encryption: string;
  }>;
}

const getInitialSettings = (userSettings?: Record<string, string>, isSuperAdmin = false): EmailSettings => ({
  provider: userSettings?.email_provider || (isSuperAdmin ? 'smtp' : ''),
  driver: userSettings?.email_driver || (isSuperAdmin ? 'smtp' : ''),
  host: userSettings?.email_host || '',
  port: userSettings?.email_port || (isSuperAdmin ? '587' : ''),
  username: userSettings?.email_username || '',
  password: '',
  clear_password: false,
  encryption: userSettings?.email_encryption || (isSuperAdmin ? 'tls' : ''),
  fromAddress: userSettings?.email_fromAddress || ''
});

export default function EmailSettings({ userSettings, auth, emailProviders = {} }: EmailSettingsProps) {
  const { t } = useTranslation();
  const [isLoading, setIsLoading] = useState(false);
  const canEdit = auth?.user?.permissions?.includes('edit-email-settings');
  const isSuperAdmin = auth?.user?.type === 'superadmin';

  const [settings, setSettings] = useState<EmailSettings>(() => getInitialSettings(userSettings, isSuperAdmin));
  const [showPassword, setShowPassword] = useState(false);
  const [testEmail, setTestEmail] = useState('');
  const [isSending, setIsSending] = useState(false);
  const [testResult, setTestResult] = useState<{success: boolean, message: string} | null>(null);

  useEffect(() => {
    if (userSettings) {
      setSettings(getInitialSettings(userSettings, isSuperAdmin));
    }
  }, [userSettings, isSuperAdmin]);

  const handleChange = (name: string, value: string) => {
    if (name === 'provider' && emailProviders[value]) {
      const providerConfig = emailProviders[value];
      setSettings(prev => ({
        ...prev,
        provider: value,
        driver: providerConfig.driver,
        host: providerConfig.host,
        port: providerConfig.port,
        encryption: providerConfig.encryption
      }));
    } else {
      setSettings(prev => ({ ...prev, [name]: value }));
    }
  };

  const saveSettings = () => {
    setIsLoading(true);

    const settingsToSave = { ...settings };

    router.post(route('settings.email.update'), {
      settings: settingsToSave
    }, {
      preserveScroll: true,
      onSuccess: (page) => {
        const successMessage = (page.props.flash as any)?.success;
        const errorMessage = (page.props.flash as any)?.error;

        if (successMessage) {
          toast.success(successMessage);
        } else if (errorMessage) {
          toast.error(errorMessage);
        }
      },
      onError: (errors) => {
        const errorMessage = errors.error || Object.values(errors).join(', ') || t('Failed to save email settings');
        toast.error(errorMessage);
      },
      onFinish: () => {
        setIsLoading(false);
      }
    });
  };

  const sendTestEmail = (e: React.FormEvent) => {
    e.preventDefault();
    if (!testEmail || !canEdit) return;

    setIsSending(true);
    setTestResult(null);

    router.post(route('settings.email.test'), { email: testEmail }, {
      preserveScroll: true,
      onSuccess: (page) => {
        const successMessage = (page.props.flash as any)?.success;
        const errorMessage = (page.props.flash as any)?.error;

        if (successMessage) {
          toast.success(successMessage);
          setTestResult({ success: true, message: successMessage });
        } else if (errorMessage) {
          toast.error(errorMessage);
          setTestResult({ success: false, message: errorMessage });
        }

        setTimeout(() => setTestResult(null), 5000);
      },
      onError: (errors) => {
        const errorMessage = errors.error || Object.values(errors).join(', ') || t('Failed to send test email');
        toast.error(errorMessage);
        setTestResult({ success: false, message: errorMessage });

        setTimeout(() => setTestResult(null), 5000);
      },
      onFinish: () => {
        setIsSending(false);
      }
    });
  };

  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between">
        <div className="order-1 rtl:order-2">
          <CardTitle className="flex items-center gap-2 text-lg">
            <Mail className="h-5 w-5" />
            {isSuperAdmin ? t('Email Settings') : t('Use Your Own Sending Email')}
          </CardTitle>
          <p className="text-sm text-muted-foreground mt-1">
            {isSuperAdmin
              ? t('Configure email server settings for system notifications and communications')
              : t('Optional. When left empty, emails are sent through Wazely with your company email as the reply-to address.')}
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
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Main Email Settings */}
        <div className="lg:col-span-2">
          <div className="space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                  <div className="space-y-1.5">
                    <Label htmlFor="provider" className="font-medium">{t("Email Provider")}</Label>
                    <Select
                      value={settings.provider}
                      onValueChange={(value) => {
                        handleChange('provider', value);
                        handleChange('driver', value);
                      }}
                      disabled={!canEdit}
                    >
                      <SelectTrigger>
                        <SelectValue placeholder="Select provider" />
                      </SelectTrigger>
                      <SelectContent>
                        {Object.entries(emailProviders).map(([key, provider]) => (
                          <SelectItem key={key} value={key}>{provider.name}</SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>

                  <div className="space-y-1.5">
                    <Label htmlFor="driver" className="font-medium">{t("Mail Driver")}</Label>
                    <Input
                      id="driver"
                      value={settings.driver}
                      onChange={(e) => handleChange('driver', e.target.value)}
                      disabled={!canEdit}
                      placeholder="smtp"
                    />
                  </div>

                  <div className="space-y-1.5">
                    <Label htmlFor="host" className="font-medium">{t("SMTP Host")}</Label>
                    <Input
                      id="host"
                      value={settings.host}
                      onChange={(e) => handleChange('host', e.target.value)}
                      disabled={!canEdit}
                      placeholder="smtp.example.com"
                    />
                  </div>

                  <div className="space-y-1.5">
                    <Label htmlFor="port" className="font-medium">{t("SMTP Port")}</Label>
                    <Input
                      id="port"
                      value={settings.port}
                      onChange={(e) => handleChange('port', e.target.value)}
                      disabled={!canEdit}
                      placeholder="587"
                    />
                  </div>

                  <div className="space-y-1.5">
                    <Label htmlFor="username" className="font-medium">{t("SMTP Username")}</Label>
                    <Input
                      id="username"
                      value={settings.username}
                      onChange={(e) => handleChange('username', e.target.value)}
                      disabled={!canEdit}
                      placeholder="user@example.com"
                    />
                  </div>

                  <div className="space-y-1.5">
                    <Label htmlFor="password" className="font-medium">{t("SMTP Password")}</Label>
                    <div className="flex gap-2">
                      <div className="relative flex-1">
                        <Input
                          id="password"
                          type={showPassword ? "text" : "password"}
                          value={settings.password}
                          onChange={(e) => setSettings(prev => ({ ...prev, password: e.target.value, clear_password: false }))}
                          disabled={!canEdit || settings.clear_password}
                          placeholder={settings.clear_password
                            ? t('Credential will be cleared')
                            : userSettings?.email_password_configured
                              ? t('Configured - leave blank to keep')
                              : t('Enter SMTP password')}
                          className="pr-10"
                        />
                        {canEdit && (
                          <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="absolute right-0 top-0 h-full px-3 py-2 hover:bg-transparent"
                            onClick={() => setShowPassword(!showPassword)}
                            disabled={settings.clear_password}
                          >
                            {showPassword ? (
                              <EyeOff className="h-4 w-4 text-muted-foreground" />
                            ) : (
                              <Eye className="h-4 w-4 text-muted-foreground" />
                            )}
                          </Button>
                        )}
                      </div>
                      {canEdit && userSettings?.email_password_configured && (
                        <Button
                          type="button"
                          variant={settings.clear_password ? 'destructive' : 'outline'}
                          onClick={() => setSettings(prev => ({
                            ...prev,
                            password: '',
                            clear_password: !prev.clear_password
                          }))}
                        >
                          <Trash2 className="h-4 w-4 mr-2" />
                          {settings.clear_password ? t('Will clear') : t('Clear')}
                        </Button>
                      )}
                    </div>
                  </div>

                  <div className="space-y-1.5">
                    <Label htmlFor="encryption" className="font-medium">{t("Mail Encryption")}</Label>
                    <Select
                      value={settings.encryption}
                      onValueChange={(value) => handleChange('encryption', value)}
                      disabled={!canEdit}
                    >
                      <SelectTrigger>
                        <SelectValue placeholder="Select encryption" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="tls">{t("TLS")}</SelectItem>
                        <SelectItem value="ssl">{t("SSL")}</SelectItem>
                        <SelectItem value="none">{t("None")}</SelectItem>
                      </SelectContent>
                    </Select>
                  </div>

                  <div className="space-y-1.5">
                    <Label htmlFor="fromAddress" className="font-medium">{t("From Address")}</Label>
                    <Input
                      id="fromAddress"
                      value={settings.fromAddress}
                      onChange={(e) => handleChange('fromAddress', e.target.value)}
                      disabled={!canEdit}
                      placeholder="noreply@example.com"
                    />
                  </div>


                </div>
          </div>
        </div>

        {/* Test Email Section */}
        <div className="lg:col-span-1">
          <Card>
            <CardContent className="pt-6">
              <form onSubmit={sendTestEmail} className="space-y-4">
                <div className="flex items-center gap-2 mb-4">
                  <Send className="h-4 w-4 text-primary" />
                  <h3 className="text-base font-medium">{t("Test Email Configuration")}</h3>
                </div>

                <div className="space-y-1.5">
                  <Label htmlFor="testEmail" className="font-medium">{t("Send Test To")}</Label>
                  <Input
                    id="testEmail"
                    type="email"
                    value={testEmail}
                    onChange={(e) => setTestEmail(e.target.value)}
                    placeholder="test@example.com"
                    required
                  />
                  <p className="text-xs text-muted-foreground">
                    {t("Enter an email address to send a test message")}
                  </p>
                </div>

                {testResult && (
                  <div className={`p-3 rounded-md text-sm ${
                    testResult.success
                      ? 'bg-green-50 dark:bg-green-950/40 text-green-700 dark:text-green-300 border border-green-200 dark:border-green-800/60'
                      : 'bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-800/60'
                  }`}>
                    {testResult.message}
                  </div>
                )}

                <Button
                  type="submit"
                  className="w-full"
                  disabled={isSending || !testEmail || !canEdit}
                >
                  {isSending ? (
                    <>
                      <span className="animate-spin mr-2">◌</span>
                      {t("Sending...")}
                    </>
                  ) : (
                    <>
                      <Send className="h-4 w-4 mr-2" />
                      {t("Send Test Email")}
                    </>
                  )}
                </Button>
              </form>
            </CardContent>
          </Card>
        </div>
      </div>
      </CardContent>
    </Card>
  );
}
