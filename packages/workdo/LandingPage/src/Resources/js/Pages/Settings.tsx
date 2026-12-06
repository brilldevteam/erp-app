import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Save, Eye, Settings2, ArrowUpDown, Palette, Layout, Image, Star, Layers, Zap, Monitor, CreditCard, AlignLeft, Package, CheckCircle, Bell, Building2, MessageSquareQuote } from 'lucide-react';
import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { toast } from 'sonner';

import General from './components/settings/General';
import Hero from './components/settings/Hero';
import Header from './components/settings/Header';
import Features from './components/settings/Features';
import Stats from './components/settings/Stats';
import Modules from './components/settings/Modules';
import Benefits from './components/settings/Benefits';
import Gallery from './components/settings/Gallery';
import CTA from './components/settings/CTA';
import Footer from './components/settings/Footer';
import Order from './components/settings/Order';
import Announcement from './components/settings/Announcement';
import Colors from './components/settings/Colors';
import Addon from './components/settings/Addon';
import Pricing from './components/settings/Pricing';
import ClientLogos from './components/settings/ClientLogos';
import Testimonials from './components/settings/Testimonials';
import { withDefaultSections } from './components/Header';
import { LandingPreview } from './components/LandingPreview';

interface LandingPageSetting {
    id?: number;
    company_name?: string;
    contact_email?: string;
    contact_phone?: string;
    contact_address?: string;
    config_sections?: any;
}

interface CustomPage {
    id: number;
    title: string;
    slug: string;
}

interface SettingsProps {
    settings: LandingPageSetting;
    customPages: CustomPage[];
}

const TAB_SECTIONS: Record<string, { key: string; label: string; icon: any }[]> = {
    setup: [
        { key: 'general', label: 'General', icon: Settings2 },
        { key: 'announcement', label: 'Announcement', icon: Bell },
        { key: 'order', label: 'Order', icon: ArrowUpDown },
    ],
    layout: [
        { key: 'header', label: 'Header', icon: AlignLeft },
        { key: 'hero', label: 'Hero', icon: Layout },
        { key: 'footer', label: 'Footer', icon: Layers },
    ],
    content: [
        { key: 'features', label: 'Features', icon: Star },
        { key: 'modules', label: 'Modules', icon: Monitor },
        { key: 'benefits', label: 'Benefits', icon: CheckCircle },
    ],
    social: [
        { key: 'client_logos', label: 'Client Logos', icon: Building2 },
        { key: 'testimonials', label: 'Testimonials', icon: MessageSquareQuote },
        { key: 'stats', label: 'Stats', icon: Layers },
        { key: 'gallery', label: 'Gallery', icon: Image },
    ],
    engagement: [
        { key: 'cta', label: 'CTA', icon: Zap },
    ],
    themecolor: [
        { key: 'colors', label: 'Colors', icon: Palette },
    ],
    page: [
        { key: 'addon', label: 'Addon', icon: Package },
        { key: 'pricing', label: 'Pricing', icon: CreditCard },
    ],
};

// sections added later (client logos, testimonials, pricing) are put into a saved order that does not list them yet
const withPricing = (config: any) => ({ ...config, section_order: withDefaultSections(config.section_order) });

export default function Settings({ settings, customPages }: SettingsProps) {
    const { t } = useTranslation();
    const { auth } = usePage<{auth: {user: any}}>().props;

    if (!auth.user?.permissions?.includes('manage-landing-page')) {
        return (
            <AuthenticatedLayout
                breadcrumbs={[{ label: t('Landing Page Settings') }]}
                pageTitle={t('Landing Page Settings')}
            >
                <Head title={t('Landing Page Settings')} />
                <div className="text-center py-12">
                    <p className="text-muted-foreground">{t('You do not have permission to access this page.')}</p>
                </div>
            </AuthenticatedLayout>
        );
    }

    const [activeTab, setActiveTab] = useState<'setup' | 'layout' | 'content' | 'social' | 'engagement' | 'themecolor' | 'page'>('setup');
    const [activeSection, setActiveSection] = useState<string>('general');

    const { data, setData, post, processing } = useForm({
        company_name: settings.company_name || '',
        contact_email: settings.contact_email || '',
        contact_phone: settings.contact_phone || '',
        contact_address: settings.contact_address || '',
        config_sections: settings.config_sections ? withPricing(settings.config_sections) : {
            sections: {},
            section_visibility: {
                header: true, hero: true, stats: true, features: true,
                modules: true, benefits: true, gallery: true, cta: true,
                footer: true, addons: true, pricing: true, announcement: false, client_logos: true, testimonials: true
            },
            section_order: ['header', 'hero', 'client_logos', 'stats', 'features', 'modules', 'benefits', 'gallery', 'testimonials', 'pricing', 'cta', 'footer']
        }
    });

    const getSectionData = (key: string) => data.config_sections?.sections?.[key] || {};

    const updateSectionData = (key: string, updates: any) => {
        const currentSections = { ...data.config_sections?.sections };
        currentSections[key] = { ...currentSections[key], ...updates };
        setData('config_sections', { ...data.config_sections, sections: currentSections });
    };

    const updateSectionVisibility = (sectionKey: string, visible: boolean) => {
        const sectionOrder: string[] = data.config_sections?.section_order || [];
        if (!visible && sectionOrder.includes(sectionKey)) {
            const enabledSections = sectionOrder.filter(
                (key) => data.config_sections?.section_visibility?.[key] !== false
            );

            if (enabledSections.length <= 1) {
                toast.error(t('At least one landing page section must remain enabled.'));
                return;
            }
        }

        setData('config_sections', {
            ...data.config_sections,
            section_visibility: { ...data.config_sections?.section_visibility, [sectionKey]: visible }
        });
    };

    const saveSettings = () => {
        post(route('landing-page.store'), {
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.props.flash?.success) toast.success(page.props.flash.success);
            },
            onError: (errors) => {
                toast.error(errors.message || Object.values(errors)[0] || t('Failed to save settings'));
            }
        });
    };

    const sections = TAB_SECTIONS[activeTab] || [];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Landing Page Settings') }]}
            pageTitle={t('Landing Page Settings')}
            pageActions={
                <div className="flex flex-row items-center gap-2">
                    <Button variant="outline" onClick={() => window.open(route('landing.page'), '_blank')} aria-label={t('View Landing Page')} className="text-xs sm:text-sm max-sm:h-9 max-sm:w-9 max-sm:p-0">
                        <Eye className="h-4 w-4 sm:me-2" />
                        <span className="hidden sm:inline">{t('View Landing Page')}</span>
                    </Button>
                    {auth.user?.permissions?.includes('edit-landing-page') && (
                        <Button
                            onClick={saveSettings}
                            disabled={processing}
                            aria-label={processing ? t('Saving...') : t('Save Changes')}
                            className="text-white text-xs sm:text-sm max-sm:h-9 max-sm:w-9 max-sm:p-0"
                            style={{ backgroundColor: 'hsl(var(--primary))' }}
                        >
                            <Save className="h-4 w-4 sm:me-2" />
                            <span className="hidden sm:inline">{processing ? t('Saving...') : t('Save Changes')}</span>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title={t('Landing Page Settings')} />

            <div className="grid grid-cols-1 xl:grid-cols-5 gap-4 md:gap-6">
                <div className="xl:col-span-3 space-y-4">

                    {/* Main Tabs */}
                    <Tabs
                        value={activeTab}
                        onValueChange={(val) => {
                            const first: Record<string, string> = {
                                setup: 'general', layout: 'header', content: 'features',
                                social: 'client_logos', engagement: 'cta', themecolor: 'colors', page: 'addon'
                            };
                            setActiveTab(val as any);
                            setActiveSection(first[val]);
                        }}
                    >
                        <TabsList className="w-full h-auto flex flex-wrap sm:flex-nowrap [direction:inherit]">
                            <TabsTrigger value="setup" className="flex-1 min-w-[80px] sm:min-w-0 text-xs sm:text-sm">{t('Setup')}</TabsTrigger>
                            <TabsTrigger value="layout" className="flex-1 min-w-[80px] sm:min-w-0 text-xs sm:text-sm">{t('Layout')}</TabsTrigger>
                            <TabsTrigger value="content" className="flex-1 min-w-[80px] sm:min-w-0 text-xs sm:text-sm">{t('Content')}</TabsTrigger>
                            <TabsTrigger value="social" className="flex-1 min-w-[80px] sm:min-w-0 text-xs sm:text-sm">{t('Social')}</TabsTrigger>
                            <TabsTrigger value="engagement" className="flex-1 min-w-[80px] sm:min-w-0 text-xs sm:text-sm">{t('Engagement')}</TabsTrigger>
                            <TabsTrigger value="themecolor" className="flex-1 min-w-[80px] sm:min-w-0 text-xs sm:text-sm">{t('Theme')}</TabsTrigger>
                            <TabsTrigger value="page" className="flex-1 min-w-[80px] sm:min-w-0 text-xs sm:text-sm">{t('Page')}</TabsTrigger>
                        </TabsList>
                    </Tabs>

                    {/* Section Tabs */}
                    <div className="border-b border-border overflow-x-auto overflow-y-hidden">
                        <nav className="flex min-w-min">
                            {sections.map(section => {
                                const Icon = section.icon;
                                const isActive = activeSection === section.key;
                                return (
                                    <button
                                        key={section.key}
                                        onClick={() => setActiveSection(section.key)}
                                        className={`flex items-center gap-1.5 px-3 md:px-4 lg:px-5 py-2.5 text-xs md:text-sm font-medium border-b-2 -mb-px transition-all whitespace-nowrap ${
                                            isActive
                                                ? 'border-primary text-primary'
                                                : 'border-transparent text-muted-foreground hover:text-foreground hover:border-muted-foreground/40'
                                        }`}
                                    >
                                        <Icon className="h-4 w-4" />
                                        <span>{t(section.label)}</span>
                                    </button>
                                );
                            })}
                        </nav>
                    </div>

                    {/* Section Content */}
                    <div className="bg-card rounded-lg border border-border">
                        {activeSection === 'general' && <General data={data} updateSectionData={(field, value) => setData(field, value)} />}
                        {activeSection === 'announcement' && <Announcement data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'hero' && <Hero data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'features' && <Features data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'header' && <Header data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} customPages={customPages || []} />}
                        {activeSection === 'client_logos' && <ClientLogos data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'testimonials' && <Testimonials data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'stats' && <Stats data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'modules' && <Modules data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'benefits' && <Benefits data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'gallery' && <Gallery data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'cta' && <CTA data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'footer' && <Footer data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} customPages={customPages || []} />}
                        {activeSection === 'order' && <Order data={data} setData={setData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'colors' && <Colors data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} setData={setData} />}
                        {activeSection === 'addon' && <Addon data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                        {activeSection === 'pricing' && <Pricing data={data} getSectionData={getSectionData} updateSectionData={updateSectionData} updateSectionVisibility={updateSectionVisibility} />}
                    </div>
                </div>

                {/* Live Preview */}
                <div className="xl:col-span-2">
                    <div className="sticky top-20 md:top-16 lg:top-6">
                        <Card className="border shadow-md">
                            <CardHeader className="pb-2">
                                <CardTitle className="text-base">{t('Live Preview')}</CardTitle>
                            </CardHeader>
                            <CardContent className="p-4">
                                <LandingPreview settings={data} />
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
