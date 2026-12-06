import PublicLayout from '@/layouts/public-layout';
import Header from './components/Header';
import Hero from './components/Hero';
import ClientLogos from './components/ClientLogos';
import Testimonials from './components/Testimonials';
import Stats from './components/Stats';
import Features from './components/Features';
import Modules from './components/Modules';
import Benefits from './components/Benefits';
import Gallery from './components/Gallery';
import CTA from './components/CTA';
import Footer from './components/Footer';
import LandingPricing from './components/LandingPricing';
import { useEffect, useState } from 'react';
import type { MouseEvent } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Scope, withDefaultSections, BTN, BTN_P } from './components/Header';
import { cn } from '@/lib/utils';

interface LandingProps {
    settings?: {
        company_name?: string;
        contact_email?: string;
        contact_phone?: string;
        contact_address?: string;
        config_sections?: {
            sections?: { [key: string]: any };
            section_visibility?: { [key: string]: boolean };
            section_order?: string[];
            colors?: { primary: string; secondary: string; accent: string };
        };
    };
}

// Static text for now. Hidden while the hero, CTA or footer is on screen, and after it is dismissed.
function StickyCtaBar({ settings }: { settings?: any }) {
    const { t } = useTranslation();
    const [dismissed, setDismissed] = useState(false);
    const [covered, setCovered] = useState(true);
    const canShow = !settings?.is_authenticated && settings?.enable_registration !== false;
    const link = settings?.config_sections?.sections?.hero?.primary_button_link || route('register');

    const handleGetStarted = (event: MouseEvent<HTMLAnchorElement>) => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        const target = new URL(event.currentTarget.href);
        if (target.origin !== window.location.origin) return;

        const current = new URL(window.location.href);
        if (target.pathname === current.pathname && target.search === current.search && target.hash) return;

        event.preventDefault();
        if (target.href !== current.href) router.visit(target.href);
    };

    useEffect(() => {
        if (!canShow) return;
        const targets = Array.from(document.querySelectorAll('.lp .lp-hero, .lp #pricing, .lp #cta, .lp footer'));
        if (targets.length === 0) { setCovered(false); return; }
        const visible = new Set<Element>();
        const io = new IntersectionObserver((entries) => {
            entries.forEach((e) => (e.isIntersecting ? visible.add(e.target) : visible.delete(e.target)));
            setCovered(visible.size > 0);
        });
        targets.forEach((el) => io.observe(el));
        return () => io.disconnect();
    }, [canShow]);

    if (!canShow || dismissed) return null;
    return (
        <Scope settings={settings}>
            <div className="pointer-events-none fixed bottom-4 z-40 flex justify-center px-4 [inset-inline:0]" aria-hidden={covered}>
                <div
                    className={cn(
                        'pointer-events-auto flex w-[min(760px,100%)] items-center gap-3 rounded-[18px] bg-slate-900 py-3.5 ps-[18px] pe-3 text-white shadow-[0_20px_48px_rgba(15,23,42,.38)] transition-[transform,opacity] [transition-duration:350ms] ease-in-out sm:gap-5 sm:rounded-[22px] sm:ps-[26px] sm:pe-3.5',
                        covered && 'pointer-events-none translate-y-[160%] opacity-0',
                    )}
                >
                    <div className="min-w-0 flex-1">
                        <strong className="block text-sm font-bold leading-[1.35] sm:text-base">{t('Ready to put your whole business in one workspace?')}</strong>
                        <small className="mt-0.5 hidden text-[13px] text-slate-400 sm:block">{t('Start today and have your team working in minutes.')}</small>
                    </div>
                    <a className={cn(BTN, BTN_P, 'whitespace-nowrap px-4 py-2.5 text-sm sm:px-[26px] sm:py-3 sm:text-[15px]')} href={link} onClick={handleGetStarted} tabIndex={covered ? -1 : 0}>{t('Get Started')}</a>
                    <button type="button" className="h-8 w-8 cursor-pointer rounded-full bg-white/[.12] text-lg leading-none text-white" aria-label={t('Close')} onClick={() => setDismissed(true)} tabIndex={covered ? -1 : 0}>×</button>
                </div>
            </div>
        </Scope>
    );
}

export default function Landing({ settings }: LandingProps) {
    const isSectionVisible = (key: string) =>
        settings?.config_sections?.section_visibility?.[key] !== false;

    // Sections added later (client logos, testimonials, pricing) get their default place if the saved order does not list them yet
    const sectionOrder = withDefaultSections(settings?.config_sections?.section_order);

    const renderSection = (sectionKey: string) => {
        if (!isSectionVisible(sectionKey)) return null;
        switch (sectionKey) {
            case 'header':   return <Header key={sectionKey} settings={settings} />;
            case 'hero':     return <Hero key={sectionKey} settings={settings} />;
            case 'client_logos': return <ClientLogos key={sectionKey} settings={settings} />;
            case 'stats':    return <Stats key={sectionKey} settings={settings} />;
            case 'features': return <Features key={sectionKey} settings={settings} />;
            case 'modules':  return <Modules key={sectionKey} settings={settings} />;
            case 'benefits': return <Benefits key={sectionKey} settings={settings} />;
            case 'gallery':  return <Gallery key={sectionKey} settings={settings} />;
            case 'testimonials': return <Testimonials key={sectionKey} settings={settings} />;
            case 'pricing':  return <LandingPricing key={sectionKey} settings={settings} />;
            case 'cta':      return <CTA key={sectionKey} settings={settings} />;
            case 'footer':   return <Footer key={sectionKey} settings={settings} />;
            default:         return null;
        }
    };

    return (
        <PublicLayout>
            {/* Render sections in order */}
            {sectionOrder.map(sectionKey => renderSection(sectionKey))}
            <StickyCtaBar settings={settings} />
        </PublicLayout>
    );
}
