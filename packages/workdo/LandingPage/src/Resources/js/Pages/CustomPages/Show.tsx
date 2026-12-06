import { Head } from '@inertiajs/react';
import { useEffect, useMemo, useRef } from 'react';
import { scopeCustomCss, customPageColorVars, customPageDarkCss, googleFontUrl } from '../../utils/customPageCss';
import Header from '../components/Header';
import '../components/modern/landing.css';
import Footer from '../components/Footer';

interface CustomPage {
    id: number;
    title: string;
    slug: string;
    content: string;
    custom_css?: string | null;
    custom_script?: string | null;
    meta_title: string;
    meta_description: string;
    is_active: boolean;
}

interface LandingPageSettings {
    company_name?: string;
    contact_email?: string;
    contact_phone?: string;
    contact_address?: string;
    enable_registration?: boolean;
    is_authenticated?: boolean;
    config_sections?: {
        sections?: any;
        colors?: {
            primary: string;
            secondary: string;
            accent: string;
        };
        font_family?: string;
    };
}

interface ShowProps {
    page: CustomPage;
    landingPageSettings?: LandingPageSettings;
}

export default function Show({ page, landingPageSettings }: ShowProps) {
    // Apply color settings from landing page
    const colorVars = customPageColorVars(landingPageSettings?.config_sections?.colors);

    // Font: the landing page's Google font is set on the page wrapper and only inherited by the content, so any font rule in the
    // page's own CSS (scoped to #custom-page-N, which is more specific than inheritance) wins; with no font CSS the Google font shows.
    const fontName = landingPageSettings?.config_sections?.font_family;
    const fontUrl = googleFontUrl(fontName);
    // no Google font chosen: Figtree, the same default the other landing pages use (loaded in app.blade.php)
    const fontStyle = { fontFamily: fontUrl ? `'${fontName}', Figtree, system-ui, sans-serif` : "Figtree, system-ui, -apple-system, 'Segoe UI', sans-serif" };

    const scopeId = `custom-page-${page.id}`;
    const scopedCss = useMemo(() => scopeCustomCss(page.custom_css || '', `#${scopeId}`), [page.custom_css, scopeId]);

    // Run the page's script once per page visit, after its content is in the DOM
    const lastScriptRun = useRef<string | null>(null);
    useEffect(() => {
        const runKey = `${page.id}:${page.custom_script || ''}`;
        if (lastScriptRun.current === runKey) return;
        lastScriptRun.current = runKey;

        if (!page.custom_script?.trim()) return;

        const script = document.createElement('script');
        script.setAttribute('data-custom-page-script', String(page.id));
        script.text = page.custom_script;
        document.body.appendChild(script);

        return () => {
            script.remove();
        };
    }, [page.id, page.custom_script]);

    return (
        <div className="relative isolate min-h-screen bg-white text-gray-900 dark:bg-slate-950 dark:text-slate-100" style={{ ...colorVars, ...fontStyle } as React.CSSProperties}>
            {/* landing page dotted background (landing.css .lp-dots), fading out towards the bottom; sits behind the page content */}
            <div className="lp pointer-events-none absolute inset-x-0 top-0 -z-10 h-[460px] overflow-hidden" style={{ '--a': 'var(--color-accent)' } as React.CSSProperties} aria-hidden="true">
                <div className="lp-dots absolute inset-0 [mask-image:linear-gradient(to_bottom,#000_55%,transparent)] [-webkit-mask-image:linear-gradient(to_bottom,#000_55%,transparent)]" />
            </div>
            <Head
                title={page.meta_title || page.title}
                description={page.meta_description}
            >
                {fontUrl && <link head-key="lp-font-pre1" rel="preconnect" href="https://fonts.googleapis.com" />}
                {fontUrl && <link head-key="lp-font-pre2" rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="anonymous" />}
                {fontUrl && <link head-key="lp-font-css" rel="stylesheet" href={fontUrl} />}
            </Head>
            
            <Header key="header" settings={landingPageSettings} />
            
            <section className="py-20">
                <div className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="text-center mb-12">
                        <h1 className="text-4xl md:text-5xl font-bold text-gray-900 dark:text-slate-100 mb-6">
                            {page.title}
                        </h1>
                    </div>
                    
                    <div className="prose prose-lg max-w-none dark:prose-invert">
                        <style data-custom-page-dark-style={page.id}>{customPageDarkCss(`#${scopeId}`)}</style>
                        {scopedCss && <style data-custom-page-style={page.id}>{scopedCss}</style>}
                        <div 
                            id={scopeId}
                            dangerouslySetInnerHTML={{ __html: page.content }}
                            className="text-gray-700 leading-relaxed dark:text-slate-300 [&_hr]:border-gray-200 dark:[&_hr]:border-slate-700 [&_table]:border-gray-200 dark:[&_table]:border-slate-700 [&_td]:border-gray-200 dark:[&_td]:border-slate-700 [&_th]:border-gray-200 dark:[&_th]:border-slate-700"
                        />
                    </div>
                </div>
            </section>
            
            <Footer key="footer" settings={landingPageSettings} />
        </div>
    );
}
