import { useForm, usePage, Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState, useEffect } from 'react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Save, ArrowLeft } from 'lucide-react';
import { Textarea } from '@/components/ui/textarea';
import { RichTextEditor } from '@/components/ui/rich-text-editor';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import languagesData from '@/../lang/language.json';

interface EmailTemplate {
    id: number;
    name: string;
    from: string;
    module_name: string;
}

interface EmailTemplateLang {
    id: number;
    parent_id: number;
    lang: string;
    subject: string;
    content: string;
}

interface Props {
    [key: string]: any;
    emailTemplate: EmailTemplate;
    templateLangs: EmailTemplateLang[];
    currEmailTempLang: EmailTemplateLang;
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
    const { emailTemplate, templateLangs, currEmailTempLang, variables } = usePage<Props>().props;
    const { t } = useTranslation();
    const urlParams = new URLSearchParams(window.location.search);
    const [activeLanguage, setActiveLanguage] = useState(urlParams.get('lang') || currEmailTempLang?.lang || 'en');
    const [editorKey, setEditorKey] = useState(0);

    useFlashMessages();

    const templateForm = useForm({
        from: emailTemplate.from || 'WorkDo Dash',
    });

    const contentForm = useForm({
        subject: currEmailTempLang.subject || '',
        content: currEmailTempLang.content || '',
        lang: activeLanguage,
    });

    const handleLanguageChange = async (lang: string) => {
        router.get(route('email-templates.edit', emailTemplate.id), { lang });
    };

    const handleTemplateSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        templateForm.put(route('email-templates.update-meta', emailTemplate.id));
    };

    const handleContentSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        contentForm.put(route('email-templates.update', emailTemplate.id), {
            onSuccess: () => {
                router.get(route('email-templates.edit', emailTemplate.id), { lang: activeLanguage });
            }
        });
    };

    return (

        <AuthenticatedLayout
                    breadcrumbs={[
                        {label: t('Email Templates'), url: route('email-templates.index')},
                        {label: t('Edit Email Template')}
                    ]}
                    pageTitle={`${t('Edit Email Template')} : ${emailTemplate.name}`}
                    pageActions={
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => router.visit(route('email-templates.index'))}
                        >
                            <ArrowLeft className="h-4 w-4" />
                            {t('Back')}
                        </Button>
                    }
                >

            <Head title={t('Edit Email Template')} />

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

                    <Card>
                        <CardHeader className="p-2 sm:p-3">
                            <CardTitle className="text-base sm:text-lg">{t('Template Details')}</CardTitle>
                        </CardHeader>
                        <CardContent className="p-2 sm:p-3">
                            <form onSubmit={handleTemplateSubmit} className="space-y-3 sm:space-y-4">
                                <div>
                                    <Label className="text-xs sm:text-sm">{t('Name')}</Label>
                                    <Input value={emailTemplate.name} disabled className="text-sm" />
                                </div>
                                <div>
                                    <Label className="text-xs sm:text-sm">{t('From Name')}</Label>
                                    <Input
                                        value={templateForm.data.from}
                                        onChange={(e) => templateForm.setData('from', e.target.value)}
                                        required
                                        className="text-sm"
                                    />
                                </div>
                                <div className="flex justify-end">
                                    <Button type="submit" disabled={templateForm.processing} className="w-full sm:w-auto">
                                        <Save className="h-4 w-4 mr-2" />
                                        {templateForm.processing ? t('Saving...') : t('Save Changes')}
                                    </Button>
                                </div>
                                {templateForm.errors.from && (
                                    <p className="text-red-500 text-xs sm:text-sm mt-1">{templateForm.errors.from}</p>
                                )}
                            </form>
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
                                        placeholder={t('Enter email subject')}
                                        required
                                        className="text-sm"
                                    />
                                </div>
                                <div className="space-y-2">
                                    <Label htmlFor="content" className="text-xs sm:text-sm font-medium">{t('Email Message')}</Label>
                                    <RichTextEditor
                                        key={editorKey}
                                        content={contentForm.data.content}
                                        onChange={(content) => contentForm.setData('content', content)}
                                        placeholder={t('Enter email content with HTML and variables')}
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
