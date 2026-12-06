import { Head, usePage } from '@inertiajs/react';

// Import landing page components
import Header, { Scope } from './components/Header';
import Footer from './components/Footer';
import CTA from './components/CTA';
import CookieConsent from "@/components/cookie-consent";
// Import marketplace components
import MarketplaceHero from './marketplace/Hero';
import MarketplaceModules from './marketplace/Modules';
import Dedication from './marketplace/Dedication';
import Screenshots from './marketplace/Screenshots';
import MarketplaceWhyChoose from './marketplace/WhyChoose';
import { getAdminSetting, getImagePath } from '@/utils/helpers';

interface MarketplaceProps {
    packages?: Array<{
        name: string;
        slug: string;
        description: string;
        price: string;
        yearly_price?: string;
        image?: string;
    }>;
    settings?: {
        title?: string;
        config_sections?: {
            sections?: any;
            section_visibility?: any;
            section_order?: string[];
        };
    };
    landingPageSettings?: {
        company_name?: string;
        contact_email?: string;
        contact_phone?: string;
        contact_address?: string;
        config_sections?: {
            sections?: any;
            colors?: {
                primary: string;
                secondary: string;
                accent: string;
            };
        };
    };
}

export default function Marketplace({ packages = [], settings, landingPageSettings }: MarketplaceProps) {
    const favicon = getAdminSetting('favicon');
    const faviconUrl = favicon ? getImagePath(favicon) : null;
    const { adminAllSetting, auth } = usePage().props as any;
    const updatedLandingPageSettings = { ...landingPageSettings, is_authenticated: (auth?.user?.id !== undefined && auth?.user?.id !== null) };
    const isSectionVisible = (key: string) => {
        return settings?.config_sections?.section_visibility?.[key] !== false;
    };
    
    const sectionOrder = settings?.config_sections?.section_order || 
        ['header', 'hero', 'modules', 'dedication', 'screenshots', 'why_choose', 'cta', 'footer'];
    
    const renderSection = (sectionKey: string) => {
        if (!isSectionVisible(sectionKey)) return null;
        
        switch (sectionKey) {
            case 'header':
                return <Header key={sectionKey} settings={updatedLandingPageSettings} />;
            case 'hero':
                return <Scope key={sectionKey} settings={updatedLandingPageSettings}><MarketplaceHero settings={settings} /></Scope>;
            case 'modules':
                return <Scope key={sectionKey} settings={updatedLandingPageSettings}><MarketplaceModules packages={packages} settings={settings} /></Scope>;
            case 'dedication':
                return <Scope key={sectionKey} settings={updatedLandingPageSettings}><Dedication settings={settings} /></Scope>;
            case 'screenshots':
                return <Screenshots key={sectionKey} settings={settings} landing={updatedLandingPageSettings} />;
            case 'why_choose':
                return <Scope key={sectionKey} settings={updatedLandingPageSettings}><MarketplaceWhyChoose settings={settings} /></Scope>;
            case 'cta':
                return <CTA key={sectionKey} settings={updatedLandingPageSettings} />;
            case 'footer':
                return <Footer key={sectionKey} settings={updatedLandingPageSettings} />;
            default:
                return null;
        }
    };

    return (
        <div className="min-h-screen bg-[#f7f7fb]">
            <Head title={`${settings?.title || 'WorkDo Dash Marketplace'} - Premium Packages`}>
                {faviconUrl && <link rel="icon" type="image/x-icon" href={faviconUrl} />}
            </Head>
            
            {sectionOrder.map(sectionKey => renderSection(sectionKey))}

            <CookieConsent settings={adminAllSetting || {}} />
        </div>
    );
}