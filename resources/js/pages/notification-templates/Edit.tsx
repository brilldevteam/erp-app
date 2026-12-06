import { useForm, usePage, Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Save, ArrowLeft } from 'lucide-react';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import languagesData from '@/../lang/language.json';

interface NotificationTemplate {
    id: number;
    module: string;
    action: string;
    type: string;
    status: string;
    permissions: string;
}

interface NotificationTemplateLang {
    id: number;
    parent_id: number;
    lang: string;
    subject: string;
    content: string;
}

interface Props {
    [key: string]: any;
    notificationTemplate: NotificationTemplate;
    templateLangs: NotificationTemplateLang[];
    currNotificationTempLang: NotificationTemplateLang;
    variables: Record<string, string>;
}

const getCountryFlag = (countryCode: string): string => {
    const codePoints = countryCode
        .toUpperCase()
        .split('')
        .map(char => 127397 + char.charCodeAt(0));
    return String.fromCodePoint(...codePoints);
};

const availableLanguages = languagesData
    .filter(lang => lang.enabled !== false)
    .map(lang => ({
        ...lang,
        flag: getCountryFlag(lang.countryCode)
    }));

export default function Edit() {
    const { notificationTemplate, templateLangs, currNotificationTempLang, variables } = usePage<Props>().props;
    const { t } = useTranslation();
    const urlParams = new URLSearchParams(window.location.search);
    const [activeLanguage, setActiveLanguage] = useState(urlParams.get('lang') || currNotificationTempLang?.lang || 'en');

    useFlashMessages();

    const templateForm = useForm({
        status: notificationTemplate.status || 'active',
    });

    const contentForm = useForm({
        subject: notificationTemplate.action,
        content: currNotificationTempLang?.content || '',
        lang: activeLanguage,
    });

    const handleLanguageChange = async (lang: string) => {
        router.get(route('notification-templates.edit', notificationTemplate.id), { lang });
    };

    const handleContentSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        contentForm.put(route('notification-templates.update', notificationTemplate.id), {
            onSuccess: () => {
                router.get(route('notification-templates.edit', notificationTemplate.id), { lang: activeLanguage });
            }
        });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Notification Templates'), url: route('notification-templates.index')},
                {label: t('Edit Notification Template')}
            ]}
            pageTitle={`${t('Edit Notification Template')} : ${notificationTemplate.action}`}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('notification-templates.index'))}
                >
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('Edit Notification Template')} />

            <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6">
                <div className="lg:col-span-4 space-y-4 sm:space-y-6">
                    <Card>
                        <CardHeader className="p-2 sm:p-3">
                            <CardTitle className="text-base sm:text-lg">{t('Variables')}</CardTitle>
                        </CardHeader>
                        <CardContent className="p-2 sm:p-3">
                            <div className="grid grid-cols-1 gap-2 sm:gap-3 text-xs sm:text-sm">
                                {Object.entries(variables || {}).map(([key, value]) => (
                                    <div key={key} className="break-words">
                                        <p><span className="font-medium">{key}:</span> <span className="text-primary font-mono text-xs">{`{${value}}`}</span></p>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>


                </div>

                <div className="lg:col-span-8 space-y-4 sm:space-y-6">
                    <Card>
                        <CardHeader className="p-2 sm:p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <CardTitle className="text-base sm:text-lg flex items-center gap-2 min-w-0">
                                <span className="text-lg flex-shrink-0">{availableLanguages.find(l => l.code === activeLanguage)?.flag}</span>
                                <span className="truncate">{t('Content for')} {availableLanguages.find(l => l.code === activeLanguage)?.name}</span>
                            </CardTitle>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <Select value={activeLanguage} onValueChange={handleLanguageChange}>
                                    <SelectTrigger className="w-full sm:w-48">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {availableLanguages.map((language) => (
                                            <SelectItem key={language.code} value={language.code}>
                                                <div className="flex items-center gap-2">
                                                    <span>{language.flag}</span>
                                                    <span>{language.name}</span>
                                                </div>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </CardHeader>
                        <CardContent className="p-0">
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="space-y-4 sm:space-y-6 p-2 sm:p-3">
                            <form onSubmit={handleContentSubmit} className="space-y-4 sm:space-y-6">
                                <div className="space-y-2">
                                    <Label htmlFor="subject" className="text-xs sm:text-sm font-medium">{t('Subject')}</Label>
                                    <Input
                                        id="subject"
                                        value={contentForm.data.subject}
                                        onChange={(e) => contentForm.setData('subject', e.target.value)}
                                        placeholder={t('Enter notification subject')}
                                        required
                                        readOnly
                                        className="text-sm"
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="content" className="text-xs sm:text-sm font-medium">{t('Notification Message')}</Label>
                                    <Textarea
                                        id="content"
                                        value={contentForm.data.content || ''}
                                        onChange={(e) => contentForm.setData('content', e.target.value)}
                                        placeholder={t('Enter notification content with variables')}
                                        rows={10}
                                        required
                                        className="text-sm"
                                    />
                                </div>
                                <div className="flex justify-end">
                                    <Button type="submit" disabled={contentForm.processing} className="w-full sm:w-auto">
                                         <Save className="h-4 w-4 mr-2" />
                                        {contentForm.processing ? t('Saving...') : t('Save Changes')}
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
