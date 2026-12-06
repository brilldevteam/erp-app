import { useState, useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { toast } from 'sonner';
import { LogIn, Save } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import AuthLeftPanel from '@/layouts/auth/auth-left-panel';
import ApplicationLogo from '@/components/application-logo';
import { getImagePath } from '@/utils/helpers';

interface StatRow {
  title: string;
  subtitle: string;
}

interface AuthPageSettingsState {
  authHeadline: string;
  authDescription: string;
  authShowPreview: boolean;
  authShowStats: boolean;
  authShowFooter: boolean;
  authStats: StatRow[];
}

interface AuthPageSettingsProps {
  userSettings?: Record<string, string>;
  auth?: any;
}

const STAT_ROWS = 3;

const parseStats = (value?: string): StatRow[] => {
  let rows: StatRow[] = [];
  try {
    const parsed = value ? JSON.parse(value) : [];
    if (Array.isArray(parsed)) {
      rows = parsed.map((row: any) => ({ title: row?.title || '', subtitle: row?.subtitle || '' }));
    }
  } catch {
    rows = [];
  }
  while (rows.length < STAT_ROWS) rows.push({ title: '', subtitle: '' });
  return rows.slice(0, STAT_ROWS);
};

const fromSettings = (userSettings?: Record<string, string>): AuthPageSettingsState => ({
  // Older installs kept the highlighted part in a second field; merge it so saving converts it
  authHeadline:
    (userSettings?.authHeadline || '') +
    (userSettings?.authHeadlineHighlight && !(userSettings?.authHeadline || '').includes('*')
      ? ` *${userSettings.authHeadlineHighlight}*`
      : ''),
  authDescription: userSettings?.authDescription || '',
  authShowPreview: userSettings?.authShowPreview !== 'off',
  authShowStats: userSettings?.authShowStats !== 'off',
  authShowFooter: userSettings?.authShowFooter !== 'off',
  authStats: parseStats(userSettings?.authStats),
});

export default function AuthPageSettings({ userSettings, auth }: AuthPageSettingsProps) {
  const { t } = useTranslation();
  const [isLoading, setIsLoading] = useState(false);
  const canEdit = auth?.user?.permissions?.includes('edit-brand-settings');
  const { enabledAddOns = [] } = usePage().props as any;
  const [settings, setSettings] = useState<AuthPageSettingsState>(fromSettings(userSettings));

  useEffect(() => {
    if (userSettings) {
      setSettings(fromSettings(userSettings));
    }
  }, [userSettings]);

  const setField = <K extends keyof AuthPageSettingsState>(name: K, value: AuthPageSettingsState[K]) => {
    setSettings((prev) => ({ ...prev, [name]: value }));
  };

  const setStat = (index: number, field: keyof StatRow, value: string) => {
    setSettings((prev) => ({
      ...prev,
      authStats: prev.authStats.map((row, i) => (i === index ? { ...row, [field]: value } : row)),
    }));
  };

  const saveSettings = () => {
    setIsLoading(true);

    const payload = {
      ...settings,
      authShowPreview: settings.authShowPreview ? 'on' : 'off',
      authShowStats: settings.authShowStats ? 'on' : 'off',
      authShowFooter: settings.authShowFooter ? 'on' : 'off',
    };

    router.post(route('settings.auth-page.update'), { settings: payload as any }, {
      preserveScroll: true,
      onSuccess: () => {
        setIsLoading(false);
        toast.success(t('Auth page settings updated successfully'));
      },
      onError: (errors) => {
        setIsLoading(false);
        toast.error(Object.values(errors).join(', ') || t('Failed to save auth page settings'));
      },
    });
  };

  const textField = (
    id: keyof AuthPageSettingsState,
    label: string,
    placeholder: string,
    maxLength: number,
    multiline = false,
    hint?: string,
  ) => (
    <div className="space-y-2">
      <Label htmlFor={id}>{label}</Label>
      {multiline ? (
        <Textarea
          id={id}
          value={settings[id] as string}
          onChange={(e) => setField(id, e.target.value as any)}
          placeholder={placeholder}
          maxLength={maxLength}
          rows={3}
          disabled={!canEdit}
          className="resize-none"
        />
      ) : (
        <Input
          id={id}
          value={settings[id] as string}
          onChange={(e) => setField(id, e.target.value as any)}
          placeholder={placeholder}
          maxLength={maxLength}
          disabled={!canEdit}
        />
      )}
      {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
    </div>
  );

  const toggle = (id: 'authShowPreview' | 'authShowStats' | 'authShowFooter', label: string, hint: string) => (
    <div className="flex items-center justify-between gap-4 rounded-md border p-3">
      <div className="space-y-0.5">
        <Label htmlFor={id}>{label}</Label>
        <p className="text-xs text-muted-foreground">{hint}</p>
      </div>
      <Switch
        id={id}
        checked={settings[id]}
        onCheckedChange={(checked) => setField(id, checked)}
        disabled={!canEdit}
      />
    </div>
  );

  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between">
        <div className="order-1 rtl:order-2">
          <CardTitle className="flex items-center gap-2 text-lg">
            <LogIn className="h-5 w-5" />
            {t('Auth Page Settings')}
          </CardTitle>
          <p className="text-sm text-muted-foreground mt-1">
            {t('Customize the content of the left panel on the login and registration screens. Leave a field empty to use the default text.')}
          </p>
        </div>
        {canEdit && (
          <Button className="order-2 rtl:order-1 flex-shrink-0" onClick={saveSettings} disabled={isLoading} size="sm">
            <Save className="h-4 w-4 me-2" />
            {isLoading ? t('Saving...') : t('Save Changes')}
          </Button>
        )}
      </CardHeader>
      <CardContent>
        <div className="grid grid-cols-1 xl:grid-cols-3 gap-6">
          <div className="xl:col-span-2 space-y-4">
          {textField('authHeadline', t('Headline'), t('One platform for every *team, module and workflow.*'), 140, false, t('Put text between *stars* to highlight it, e.g. One platform for every *team and workflow.*'))}
          {textField(
            'authDescription',
            t('Description'),
            t('Accounting, HRM, CRM, projects, POS and support tickets in a single multi-company workspace, with roles and permissions for every user.'),
            300,
            true,
          )}
          {toggle('authShowStats', t('Show Highlights'), t('Short highlight texts shown at the bottom of the left panel'))}

          {settings.authShowStats && (
            <div className="space-y-3">
              <Label>{t('Highlights')}</Label>
              {settings.authStats.map((row, index) => (
                <div key={index} className="flex items-start gap-3">
                  <span className="mt-2 flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground">
                    {index + 1}
                  </span>
                  <div className="grid flex-1 grid-cols-1 sm:grid-cols-2 gap-3">
                  <Input
                    value={row.title}
                    onChange={(e) => setStat(index, 'title', e.target.value)}
                    placeholder={[t('Multi-company'), t('Role based'), t('Modular')][index]}
                    maxLength={40}
                    disabled={!canEdit}
                    aria-label={`${t('Highlight')} ${index + 1} ${t('Title')}`}
                  />
                  <Input
                    value={row.subtitle}
                    onChange={(e) => setStat(index, 'subtitle', e.target.value)}
                    placeholder={[t('Isolated workspaces'), t('Access control'), t('Use what you need')][index]}
                    maxLength={60}
                    disabled={!canEdit}
                    aria-label={`${t('Highlight')} ${index + 1} ${t('Subtitle')}`}
                  />
                  </div>
                </div>
              ))}
              <p className="text-xs text-muted-foreground">
                {t('Rows without a title are ignored.')}
              </p>
            </div>
          )}
          <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
            {toggle('authShowPreview', t('Show Dashboard Preview'), t('Sample dashboard cards shown under the description'))}
            {toggle('authShowFooter', t('Show Footer Text'), t('Footer text from Brand Settings, shown at the bottom of the left panel'))}
          </div>
          </div>

          {/* Preview Column */}
          <div className="xl:col-span-1">
            <div className="sticky top-20 space-y-6">
              <div className="border rounded-md p-4">
                <div className="flex items-center gap-2 mb-4">
                  <LogIn className="h-4 w-4" />
                  <h3 className="font-medium">{t('Live Preview')}</h3>
                </div>
                <AuthPanelPreview settings={settings} brand={userSettings} addOns={enabledAddOns} />
                <p className="mt-3 text-xs text-muted-foreground">
                  {t('Left panel of the login and register screens. Logo, color and footer come from Brand Settings.')}
                </p>
              </div>
            </div>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}

const THEME_COLORS: Record<string, string> = {
  blue: '#3b82f6',
  green: '#10b981',
  purple: '#8b5cf6',
  orange: '#f97316',
  red: '#ef4444',
};

// The left panel is rendered at a real desktop size and scaled down to fit the preview column
const PREVIEW_WIDTH = 720;
const PREVIEW_HEIGHT = 820;

function AuthPanelPreview({
  settings,
  brand,
  addOns,
}: {
  settings: AuthPageSettingsState;
  brand?: Record<string, string>;
  addOns: string[];
}) {
  const wrapRef = useRef<HTMLDivElement>(null);
  const [scale, setScale] = useState(0.5);

  useEffect(() => {
    const measure = () => {
      if (wrapRef.current) {
        setScale(Math.min(wrapRef.current.clientWidth / PREVIEW_WIDTH, 1));
      }
    };
    measure();
    const observer = new ResizeObserver(measure);
    if (wrapRef.current) observer.observe(wrapRef.current);
    return () => observer.disconnect();
  }, []);

  const primaryColor =
    brand?.themeColor === 'custom'
      ? brand?.customColor || '#10b981'
      : THEME_COLORS[brand?.themeColor || 'green'] || '#10b981';
  // Same choice as the login page and the Brand Settings preview: the dark-mode logo is `logo_light`
  const prefersDark = typeof window !== 'undefined' && window.matchMedia('(prefers-color-scheme: dark)').matches;
  const isDark = brand?.themeMode === 'dark' || (brand?.themeMode === 'system' && prefersDark);
  const logoSrc = isDark ? (brand?.logo_light || brand?.logo_dark) : (brand?.logo_dark || brand?.logo_light);
  const stats = settings.authStats.filter((row) => row.title.trim());

  return (
    <div ref={wrapRef} dir="ltr" className="w-full overflow-hidden rounded-md border" style={{ height: PREVIEW_HEIGHT * scale }}>
      <div
        dir={typeof document !== 'undefined' && document.documentElement.dir === 'rtl' ? 'rtl' : 'ltr'}
        style={{ width: PREVIEW_WIDTH, height: PREVIEW_HEIGHT, transform: `scale(${scale})`, transformOrigin: 'top left' }}
      >
        <AuthLeftPanel
          adaptive={false}
          className="flex h-full w-full border-e-0"
          logo={
            <div className="absolute left-14 top-10 z-10 flex items-center">
              {logoSrc ? (
                <img src={getImagePath(logoSrc)} alt="Logo" className="h-12 w-60 max-w-full object-contain" />
              ) : (
                <ApplicationLogo className="h-12 w-60 max-w-full fill-current" style={{ color: primaryColor }} />
              )}
            </div>
          }
          primaryColor={primaryColor}
          headline={settings.authHeadline}
          description={settings.authDescription}
          showPreview={settings.authShowPreview}
          showStats={settings.authShowStats}
          stats={stats}
          showFooter={settings.authShowFooter}
          footerText={brand?.footerText}
          addOns={addOns}
        />
      </div>
    </div>
  );
}
