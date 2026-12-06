import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useEffect, useMemo, useState } from 'react';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { ArrowLeft, Save, FileText, Palette, Code, Eye } from 'lucide-react';
import { useForm } from '@inertiajs/react';
import { InputError } from '@/components/ui/input-error';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { scopeCustomCss, customPageColorVars, customPageDarkCss, CustomPageColors } from '../../utils/customPageCss';

interface CreateProps {
    landingPageColors?: Partial<CustomPageColors> | null;
}

export default function Create({ landingPageColors }: CreateProps) {
    const { t } = useTranslation();
    const [editorKey, setEditorKey] = useState(0);
    const [showCssEditor, setShowCssEditor] = useState(false);
    const [showScriptEditor, setShowScriptEditor] = useState(false);
    const [contentTab, setContentTab] = useState('html');

    const { data, setData, post, processing, errors } = useForm({
        title: '',
        slug: '',
        content: '',
        custom_css: '',
        custom_script: '',
        meta_title: '',
        meta_description: '',
        is_active: true
    });

    // Same scoping as the published page, so the preview shows the page's custom CSS
    const previewCss = useMemo(() => scopeCustomCss(data.custom_css, '#custom-page-preview'), [data.custom_css]);

    // Auto-generate slug from title
    useEffect(() => {
        if (data.title) {
            const slug = data.title
                .toLowerCase()
                .replace(/[^a-z0-9\s-]/g, '')
                .replace(/\s+/g, '-')
                .replace(/-+/g, '-')
                .trim();
            setData('slug', slug);
        } else {
            setData('slug', '');
        }
    }, [data.title]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('custom-pages.store'), {
            onSuccess: () => {
                // Success handled by redirect
            },
            onError: () => {
                // Scroll to first error
                const firstError = document.querySelector('.text-red-600 dark:text-red-300');
                if (firstError) {
                    firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }
        });
    };

    const insertDummyHTML = () => {
        const dummyContent = `<div class="container">
    <h1>Welcome to Our Company</h1>
    <p>This is a sample paragraph with <strong>bold text</strong> and <em>italic text</em>.</p>

    <h2>Our Services</h2>
    <ul>
        <li>Web Development</li>
        <li>Mobile App Development</li>
        <li>Digital Marketing</li>
    </ul>

    <h3>Contact Information</h3>
    <p>Email: <a href="mailto:info@company.com">info@company.com</a></p>
    <p>Phone: +1 (555) 123-4567</p>

    <div class="highlight-box" style="background-color: #f0f8ff; padding: 20px; border-radius: 8px; margin: 20px 0;">
        <h4>Special Offer!</h4>
        <p>Get 20% off on all our services this month.</p>
    </div>
</div>`;
        setData('content', dummyContent);
        setEditorKey(prev => prev + 1); // Force re-render
    };

    const insertSampleCSS = () => {
        if (!data.custom_css.trim()) {
            setData('custom_css', `/* Applies only to this page's content */
h1 {
    color: #0f766e;
}

.highlight-box {
    border-left: 4px solid #0f766e;
    transition: box-shadow 0.2s ease;
}

.highlight-box.is-highlighted {
    box-shadow: 0 8px 24px rgba(15, 118, 110, 0.25);
}`);
        }
        setShowCssEditor(true);
        setContentTab('html');
        setTimeout(() => document.getElementById('custom_css')?.focus(), 0);
    };

    const insertSampleScript = () => {
        if (!data.custom_script.trim()) {
            setData('custom_script', `// Runs once after this page's content is displayed
document.querySelectorAll('.highlight-box').forEach(function (box) {
    box.style.cursor = 'pointer';
    box.addEventListener('click', function () {
        box.classList.toggle('is-highlighted');
    });
});`);
        }
        setShowScriptEditor(true);
        setContentTab('html');
        setTimeout(() => document.getElementById('custom_script')?.focus(), 0);
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Custom Pages'), url: route('custom-pages.index') },
                { label: t('Create Page') }
            ]}
            pageTitle={t('Create Custom Page')}
            pageActions={
                <div className="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => router.visit(route('custom-pages.index'))}
                    >
                        <ArrowLeft className="h-4 w-4" />
                        {t('Back')}
                    </Button>
                    <Button
                        onClick={handleSubmit}
                        disabled={processing}
                        className="text-white"
                        style={{ backgroundColor: 'hsl(var(--primary))' }}
                    >
                        <Save className="h-4 w-4 mr-2" />
                        {processing ? t('Saving...') : t('Save Page')}
                    </Button>
                </div>
            }
        >
            <Head title={t('Create Custom Page')} />

            <form onSubmit={handleSubmit} className="space-y-6">
                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <h4><b>{t('Page Details')}</b></h4>
                            <div className="flex items-center space-x-2">
                                <Switch
                                    id="is_active"
                                    checked={data.is_active}
                                    onCheckedChange={(checked) => setData('is_active', checked)}
                                />
                                <Label htmlFor="is_active">{t('Active')}</Label>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <Label htmlFor="title">{t('Page Title')}</Label>
                                <Input
                                    id="title"
                                    value={data.title}
                                    onChange={(e) => setData('title', e.target.value)}
                                    placeholder={t('Enter page title (e.g., About Us, Privacy Policy)')}
                                    error={errors.title}
                                    required
                                />
                                <InputError message={errors.title} />
                            </div>
                            <div>
                                <Label htmlFor="slug">{t('URL Slug')}</Label>
                                <Input
                                    id="slug"
                                    value={data.slug}
                                    onChange={(e) => setData('slug', e.target.value)}
                                    placeholder={t('URL-friendly name (e.g., about-us, privacy-policy)')}
                                    error={errors.slug}
                                />
                                <InputError message={errors.slug} />
                                <p className="text-xs text-gray-500 dark:text-slate-400">{t('Auto-generated from title. You can customize it.')}</p>
                            </div>
                            <div>
                                <Label htmlFor="meta_title">{t('Meta Title')}</Label>
                                <Input
                                    id="meta_title"
                                    value={data.meta_title}
                                    onChange={(e) => setData('meta_title', e.target.value)}
                                    placeholder={t('SEO title for search engines')}
                                    error={errors.meta_title}
                                />
                                <InputError message={errors.meta_title} />
                            </div>
                        </div>
                        <div>
                            <Label htmlFor="meta_description">{t('Meta Description')}</Label>
                            <Textarea
                                id="meta_description"
                                value={data.meta_description}
                                onChange={(e) => setData('meta_description', e.target.value)}
                                placeholder={t('Brief description for search results')}
                                rows={3}
                            />
                            <InputError message={errors.meta_description} />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-0">
                        <div className="flex items-center justify-between">
                            <h4><b>{t('Page Content')}</b></h4>
                            {contentTab === 'html' && (
                            <div className="flex flex-wrap items-center justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={insertDummyHTML}
                                    className="text-xs"
                                >
                                    <FileText className="h-3 w-3 me-1" />
                                    {t('Insert Sample HTML')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={insertSampleCSS}
                                    className="text-xs"
                                >
                                    <Palette className="h-3 w-3 me-1" />
                                    {t('Insert CSS')}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={insertSampleScript}
                                    className="text-xs"
                                >
                                    <Code className="h-3 w-3 me-1" />
                                    {t('Insert Script')}
                                </Button>
                            </div>
                            )}
                        </div>
                    </CardHeader>
                    <CardContent className="pt-1">
                        <div>
                            <Tabs value={contentTab} onValueChange={setContentTab} className="w-full">
                                <TabsList className="grid w-full grid-cols-2 mb-3">
                                    <TabsTrigger value="html" className="flex items-center gap-1.5">
                                        <Code className="h-4 w-4 shrink-0" />
                                        {t('HTML')}
                                    </TabsTrigger>
                                    <TabsTrigger value="preview" className="flex items-center gap-1.5">
                                        <Eye className="h-4 w-4 shrink-0" />
                                        {t('Preview')}
                                    </TabsTrigger>
                                </TabsList>
                            </Tabs>
                            {/* Editor stays mounted while previewing so cursor/scroll state is kept */}
                            <div className={contentTab === 'html' ? '' : 'hidden'}>
                            <Textarea
                                key={editorKey}
                                value={data.content}
                                onChange={(e) => setData('content', e.target.value)}
                                placeholder={t('Write your page content here. You can use rich text formatting, add images, links, and more.')}
                                rows={15}
                                required
                            />
                            </div>
                            {contentTab === 'preview' && (
                                <div
                                    className="min-h-[340px] max-h-[600px] overflow-auto rounded-md border border-input bg-white p-4 dark:bg-slate-950 sm:p-6"
                                    style={customPageColorVars(landingPageColors) as React.CSSProperties}
                                >
                                    {data.content.trim() ? (
                                        <div className="prose prose-lg max-w-none dark:prose-invert">
                                            <style>{customPageDarkCss('#custom-page-preview')}</style>
                                            {previewCss && <style>{previewCss}</style>}
                                            <div
                                                id="custom-page-preview"
                                                dangerouslySetInnerHTML={{ __html: data.content }}
                                                className="text-gray-700 leading-relaxed dark:text-slate-300 [&_hr]:border-gray-200 dark:[&_hr]:border-slate-700 [&_table]:border-gray-200 dark:[&_table]:border-slate-700 [&_td]:border-gray-200 dark:[&_td]:border-slate-700 [&_th]:border-gray-200 dark:[&_th]:border-slate-700"
                                            />
                                        </div>
                                    ) : (
                                        <p className="text-sm text-gray-500 dark:text-gray-400 text-center py-16">{t('Nothing to preview yet.')}</p>
                                    )}
                                </div>
                            )}
                            <InputError message={errors.content} />
                            <p className="text-xs text-gray-500 dark:text-slate-400">{t('Use the toolbar above to format your content with headings, lists, links, and images.')}</p>
                            <div className="mt-3 p-3 bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800/60 rounded-md">
                                <p className="text-sm text-blue-800 dark:text-blue-300">
                                    <strong>{t('Note')}:</strong> {t('Write HTML content without using html, head, and body tags. Only write the content that goes inside the page.')}
                                </p>
                            </div>
                            {/* CSS/Script editors belong to the HTML tab; kept mounted while previewing so unsaved state is kept */}
                            {(showCssEditor || data.custom_css || showScriptEditor || data.custom_script) && (
                                <div className={contentTab === 'html' ? 'mt-6 space-y-6' : 'hidden'}>
                                    {(showCssEditor || data.custom_css) && (
                                        <div>
                                            <Label htmlFor="custom_css" className="mb-2 block"><b>{t('Custom CSS')}</b></Label>
                                            <Textarea
                                                id="custom_css"
                                                value={data.custom_css}
                                                onChange={(e) => setData('custom_css', e.target.value)}
                                                placeholder={t('Write CSS rules for this page, e.g. h1 { color: #0f766e; }')}
                                                rows={10}
                                                className="font-mono text-sm"
                                                dir="ltr"
                                                spellCheck={false}
                                            />
                                            <InputError message={errors.custom_css} />
                                            <div className="mt-3 p-3 bg-blue-50 border border-blue-200 rounded-md dark:bg-blue-950/40 dark:border-blue-900">
                                                <p className="text-sm text-blue-800 dark:text-blue-200">
                                                    <strong>{t('Note')}:</strong> {t('Write CSS without style tags. Rules apply only to this page\'s content and do not affect the header, footer, or other pages.')}
                                                </p>
                                            </div>
                                        </div>
                                    )}
                                    {(showScriptEditor || data.custom_script) && (
                                        <div>
                                            <Label htmlFor="custom_script" className="mb-2 block"><b>{t('Custom Script')}</b></Label>
                                            <Textarea
                                                id="custom_script"
                                                value={data.custom_script}
                                                onChange={(e) => setData('custom_script', e.target.value)}
                                                placeholder={t('Write JavaScript for this page, e.g. console.log(\'Page loaded\');')}
                                                rows={10}
                                                className="font-mono text-sm"
                                                dir="ltr"
                                                spellCheck={false}
                                            />
                                            <InputError message={errors.custom_script} />
                                            <div className="mt-3 p-3 bg-amber-50 border border-amber-200 rounded-md dark:bg-amber-950/40 dark:border-amber-900">
                                                <p className="text-sm text-amber-800 dark:text-amber-200">
                                                    <strong>{t('Note')}:</strong> {t('Write JavaScript without script tags. It runs once on the public page after the content is displayed, and is visible to every visitor. Only add code you trust.')}
                                                </p>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

            </form>
        </AuthenticatedLayout>
    );
}
