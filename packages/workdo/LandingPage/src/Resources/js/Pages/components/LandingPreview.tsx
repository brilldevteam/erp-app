import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useBrand } from '@/contexts/brand-context';
import Header, { withDefaultSections } from './Header';
import Hero from './Hero';
import ClientLogos from './ClientLogos';
import Testimonials from './Testimonials';
import Stats from './Stats';
import Features from './Features';
import Modules from './Modules';
import Benefits from './Benefits';
import Gallery from './Gallery';
import CTA from './CTA';
import Footer from './Footer';
import LandingPricing from './LandingPricing';

interface LandingPreviewProps {
  settings?: any;
}

// Width the real landing page is laid out at; the preview scales it down to fit the panel
const PAGE_WIDTH = 1200;

// The same section components as the public landing page, fed with the unsaved form data,
// so the preview always matches what visitors will see (the sticky bar is left out).
export function LandingPreview({ settings }: LandingPreviewProps) {
  const { t } = useTranslation();
  const { settings: brandSettings } = useBrand();
  const direction = brandSettings.layoutDirection === 'rtl' ? 'rtl' : 'ltr';
  const frameRef = useRef<HTMLDivElement>(null);
  const pageRef = useRef<HTMLDivElement>(null);
  const [scale, setScale] = useState(0.3);
  const [pageHeight, setPageHeight] = useState(0);

  const isSectionVisible = (key: string) => settings?.config_sections?.section_visibility?.[key] !== false;
  const sectionOrder = withDefaultSections(settings?.config_sections?.section_order);

  // Keep the scale and the scrollable height in step with the panel width and the page content
  useEffect(() => {
    const frame = frameRef.current, page = pageRef.current;
    if (!frame || !page) return;
    const measure = () => {
      setScale(Math.max(frame.clientWidth, 1) / PAGE_WIDTH);
      setPageHeight(page.offsetHeight);
    };
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(frame);
    ro.observe(page);
    return () => ro.disconnect();
  }, []);

  const renderSection = (key: string) => {
    if (!isSectionVisible(key)) return null;
    switch (key) {
      case 'header':   return <Header key={key} settings={settings} />;
      case 'hero':     return <Hero key={key} settings={settings} preview />;
      case 'client_logos': return <ClientLogos key={key} settings={settings} />;
      case 'stats':    return <Stats key={key} settings={settings} />;
      case 'features': return <Features key={key} settings={settings} />;
      case 'modules':  return <Modules key={key} settings={settings} />;
      case 'benefits': return <Benefits key={key} settings={settings} />;
      case 'gallery':  return <Gallery key={key} settings={settings} />;
      case 'testimonials': return <Testimonials key={key} settings={settings} />;
      case 'pricing': return <LandingPricing key={key} settings={settings} preview />;
      case 'cta':      return <CTA key={key} settings={settings} />;
      case 'footer':   return <Footer key={key} settings={settings} />;
      default:         return null;
    }
  };

  const activeCount = sectionOrder.filter((key) => isSectionVisible(key)).length;

  return (
    <div className="border rounded-lg overflow-hidden bg-white dark:bg-card text-slate-900 shadow-lg" style={{ colorScheme: 'light' }}>
      <div ref={frameRef} className="max-h-[560px] overflow-y-auto overflow-x-hidden bg-white dark:bg-card">
        {/* sized to the scaled page so the scrollbar matches what is shown */}
        <div className="relative" dir="ltr" style={{ height: pageHeight * scale }}>
          {/* clicks are off so links and buttons in the preview do not navigate away from the settings */}
          <div
            ref={pageRef}
            dir={direction}
            className="absolute pointer-events-none select-none bg-white dark:bg-card text-slate-900"
            // Physical positioning keeps the scale anchor fixed; global RTL utilities flip left-0.
            style={{ left: 0, right: 'auto', top: 0, width: PAGE_WIDTH, transform: `scale(${scale})`, transformOrigin: 'top left', direction }}
          >
            {sectionOrder.map((key) => renderSection(key))}
          </div>
        </div>
      </div>
      <div className="bg-gray-50 dark:bg-white/5 px-3 py-2 border-t">
        <div className="flex items-center justify-between text-xs text-gray-500 dark:text-slate-400">
          <span>{activeCount} {t('sections active')}</span>
          <div className="flex gap-1 items-center">
            <div className="w-1 h-1 bg-green-500 rounded-full"></div>
            <span>{t('Live')}</span>
          </div>
        </div>
      </div>
    </div>
  );
}
