import { Shield, Zap, Headphones, Users, Award, RefreshCw, Building2, Calculator, CreditCard, UserCheck, FolderOpen, MousePointer, Smartphone, Search, BarChart, Star } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Reveal, SectionHead, WRAP, SECTION } from '../components/Header';
import { cn } from '@/lib/utils';

interface WhyChooseProps {
    settings?: any;
    title?: string;
    subtitle?: string;
    benefits?: any[];
}

// icon names saved by the admin Settings page
const ICONS: Record<string, LucideIcon> = { Shield, Zap, Headphones, Users, Award, RefreshCw, Building2, Calculator, CreditCard, UserCheck, FolderOpen, MousePointer, Smartphone, Search, BarChart };

const DEFAULT_BENEFITS = [
    { title: 'Secure & Reliable', description: 'All packages are thoroughly tested and secure', icon: 'Shield' },
    { title: 'Fast Performance', description: 'Optimized for speed and efficiency', icon: 'Zap' },
    { title: '24/7 Support', description: 'Round-the-clock customer assistance', icon: 'Headphones' },
];

// Values are saved by Marketplace Settings > Why Choose > Color.
const BENEFIT_COLORS: Record<string, { icon: string; marker: string; hover: string }> = {
    blue:   { icon: 'bg-blue-100 text-blue-600', marker: 'before:bg-blue-500', hover: 'hover:border-blue-300' },
    green:  { icon: 'bg-emerald-100 text-emerald-600', marker: 'before:bg-emerald-500', hover: 'hover:border-emerald-300' },
    yellow: { icon: 'bg-amber-100 text-amber-600', marker: 'before:bg-amber-500', hover: 'hover:border-amber-300' },
    purple: { icon: 'bg-violet-100 text-violet-600', marker: 'before:bg-violet-500', hover: 'hover:border-violet-300' },
    red:    { icon: 'bg-rose-100 text-rose-600', marker: 'before:bg-rose-500', hover: 'hover:border-rose-300' },
    indigo: { icon: 'bg-indigo-100 text-indigo-600', marker: 'before:bg-indigo-500', hover: 'hover:border-indigo-300' },
    pink:   { icon: 'bg-pink-100 text-pink-600', marker: 'before:bg-pink-500', hover: 'hover:border-pink-300' },
    gray:   { icon: 'bg-slate-100 text-slate-600', marker: 'before:bg-slate-500', hover: 'hover:border-slate-300' },
};

export default function WhyChoose({ settings, title, subtitle, benefits }: WhyChooseProps) {
    const data = settings?.config_sections?.sections?.why_choose || {};
    const items: any[] = benefits?.length ? benefits : data.benefits?.length ? data.benefits : DEFAULT_BENEFITS;
    const variant = ['whychoose2', 'whychoose3', 'whychoose4', 'whychoose5'].includes(data.variant) ? data.variant : 'whychoose1';
    const layouts: Record<string, string> = {
        whychoose1: 'grid gap-5 sm:grid-cols-2 min-[960px]:grid-cols-3',
        whychoose2: 'mx-auto grid max-w-[860px] gap-3',
        whychoose3: 'grid gap-5 sm:grid-cols-2 min-[960px]:grid-cols-3',
        whychoose4: 'relative mx-auto grid max-w-[860px] gap-4 border-s-2 border-[var(--p)] ps-6',
        whychoose5: 'mx-auto grid max-w-[860px] gap-3',
    };
    return (
        <section id="why-choose" className={`${SECTION} !py-12`}>
            <div className={WRAP}>
                <SectionHead title={title || data.title || 'Why Choose Our Marketplace?'} subtitle={subtitle || data.subtitle || 'We provide the most comprehensive and reliable marketplace solutions'} />
                <div data-why-choose-variant={variant} className={layouts[variant]}>
                    {items.map((b, i) => {
                        const Icon = ICONS[b.icon] || Star;
                        const color = BENEFIT_COLORS[b.color] || { icon: 'bg-[var(--tint)] text-[var(--p)]', marker: 'before:bg-[var(--p)]', hover: 'hover:border-[color-mix(in_srgb,var(--p)_35%,#fff)]' };
                        return (
                            <Reveal key={i} delay={(i % 3) * 90} className={cn(
                                'group rounded-2xl border border-[#e6e8f0] bg-white p-6 transition-[transform,box-shadow,border-color] [transition-duration:250ms] hover:-translate-y-1 hover:shadow-[0_18px_36px_rgba(15,23,42,.09)]',
                                color.hover,
                                variant === 'whychoose2' && 'flex items-center gap-5 p-4',
                                variant === 'whychoose3' && 'bg-[linear-gradient(135deg,color-mix(in_srgb,var(--p)_9%,#fff),#fff)]',
                                variant === 'whychoose4' && cn('relative before:absolute before:-start-[33px] before:top-7 before:h-4 before:w-4 before:rounded-full', color.marker),
                                variant === 'whychoose5' && 'p-4',
                            )}>
                                <span className={cn('grid h-12 w-12 place-items-center rounded-xl transition-transform duration-300 group-hover:scale-110', color.icon)} aria-hidden="true">
                                    <Icon className="h-6 w-6" strokeWidth={1.8} />
                                </span>
                                <h3 className="mt-4 text-lg font-bold tracking-[-0.01em]">{b.title}</h3>
                                <p className="mt-1.5 text-[15px] text-[#5b6678]">{b.description}</p>
                            </Reveal>
                        );
                    })}
                </div>
            </div>
        </section>
    );
}
