import { Scope, imgSrc, WRAP } from './Header';
import { cn } from '@/lib/utils';

interface Logo {
    name?: string;
    image?: string;
}

// One logo: the uploaded image in its own colours, or the company name as a word mark when no image is set
function LogoItem({ logo, className }: { logo: Logo; className?: string }) {
    const inner = logo.image ? (
        // every image logo gets the same 48px-high box, so wide and tall logos line up at one size
        <span className="flex h-12 w-full items-center justify-center"><img src={imgSrc(logo.image)} alt={logo.name || ''} className="max-h-full max-w-full object-contain" /></span>
    ) : (
        <span className="whitespace-nowrap text-xl font-extrabold tracking-[-0.02em]">{logo.name}</span>
    );
    return (
        <span className={cn('flex h-16 items-center justify-center px-4 text-slate-500 transition-[transform,color] duration-300 hover:-translate-y-0.5 hover:text-slate-900', className)} title={logo.name}>{inner}</span>
    );
}

// fewer than 6 logos stay centred at the same column width instead of stretching across the row
const LG_COLS: Record<number, string> = {
    1: 'max-w-[180px] grid-cols-1 sm:grid-cols-1', 2: 'max-w-[376px] sm:grid-cols-2', 3: 'max-w-[572px]',
    4: 'lg:max-w-[768px] lg:grid-cols-4', 5: 'lg:max-w-[964px] lg:grid-cols-5', 6: 'lg:grid-cols-6',
};

// "Trusted by" strip under the hero (sections.client_logos: { title, logos: [{ name, image }] }).
// Up to 6 logos sit in one row (3 per row on tablet, 2 on phones); more scroll in an endless loop that pauses on hover.
export default function ClientLogos({ settings }: { settings?: any }) {
    const data = settings?.config_sections?.sections?.client_logos || {};
    const logos: Logo[] = (data.logos || []).filter((l: Logo) => l && (l.image || l.name));
    if (logos.length === 0) return null;
    const scrolling = logos.length > 6;

    return (
        <Scope settings={settings}>
            <section id="clients" className="py-8 text-slate-900 md:py-10" aria-label={data.title || 'Clients'}>
                {/* fades in with the hero instead of on scroll: the strip sits right under it and is usually already in view */}
                <div className={cn(WRAP, 'animate-[lp-up_.7s_.35s_cubic-bezier(.2,.8,.2,1)_both] motion-reduce:animate-none')}>
                    {data.title && <p className="mb-5 text-center text-sm font-semibold uppercase tracking-[0.12em] text-[#5b6678]">{data.title}</p>}
                    {scrolling ? (
                        <div className="group overflow-hidden [mask-image:linear-gradient(90deg,transparent,#000_10%,#000_90%,transparent)] [-webkit-mask-image:linear-gradient(90deg,transparent,#000_10%,#000_90%,transparent)]">
                            {/* the list is rendered twice and shifted by half its width, so the loop has no visible seam */}
                            <div className="flex w-max animate-[lp-marquee_40s_linear_infinite] group-hover:[animation-play-state:paused] rtl:animate-[lp-marquee-rtl_40s_linear_infinite] motion-reduce:animate-none">
                                {[...logos, ...logos].map((logo, i) => (
                                    <div key={i} aria-hidden={i >= logos.length ? true : undefined} className="contents">
                                        <LogoItem logo={logo} className="w-[180px] flex-none" />
                                    </div>
                                ))}
                            </div>
                        </div>
                    ) : (
                        <div className={cn('mx-auto grid grid-cols-2 items-center gap-x-4 gap-y-2 sm:grid-cols-3', LG_COLS[logos.length])}>
                            {logos.map((logo, i) => <LogoItem key={i} logo={logo} />)}
                        </div>
                    )}
                </div>
            </section>
        </Scope>
    );
}
