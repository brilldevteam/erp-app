import { CheckCircle } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import { useTranslation } from 'react-i18next';
import { SectionHead, WRAP, SECTION, imgSrc } from '../components/Header';

interface DedicationProps {
    settings?: any;
    title?: string;
    description?: string;
    subSections?: any[];
}

// Alternating text / screenshot rows; with no sub sections configured the heading stays and a short note is shown
export default function Dedication({ settings, title, description, subSections }: DedicationProps) {
    const { t } = useTranslation();
    const data = settings?.config_sections?.sections?.dedication || {};
    const items: any[] = subSections?.length ? subSections : data.subSections?.length ? data.subSections : [];
    const variant = ['dedication2', 'dedication3', 'dedication4', 'dedication5'].includes(data.variant) ? data.variant : 'dedication1';
    const [activeIndex, setActiveIndex] = useState(0);
    const visibleItems = variant === 'dedication3' || variant === 'dedication5'
        ? items.filter((_, index) => index === activeIndex)
        : items;
    return (
        <section id="dedication" className={cn(SECTION, '!py-12')}>
            <div className={WRAP}>
                <SectionHead
                    title={title || data.title || 'Dedicated to Excellence'}
                    subtitle={description || data.description || 'Our premium packages are crafted with attention to detail, ensuring seamless integration and powerful functionality for your business needs.'}
                />
                {items.length === 0 && <p className="py-8 text-center text-[#5b6678]">{t('No content available')}</p>}
                {variant === 'dedication3' && items.length > 1 && (
                    <div className="mb-7 flex flex-wrap justify-center gap-2" role="tablist" aria-label={title || data.title || t('Dedicated to Excellence')}>
                        {items.map((item, index) => <button key={index} type="button" role="tab" aria-selected={activeIndex === index} onClick={() => setActiveIndex(index)} className={cn('rounded-xl border px-4 py-2 text-sm font-semibold transition-colors', activeIndex === index ? 'border-[var(--p)] bg-[var(--p)] text-white' : 'border-[#e6e8f0] bg-white text-[#5b6678] hover:text-[var(--p)]')}>{item.title}</button>)}
                    </div>
                )}
                <div data-dedication-variant={variant} className={cn(
                    variant === 'dedication2' ? 'grid gap-5 sm:grid-cols-2 lg:grid-cols-3' :
                    variant === 'dedication4' ? 'grid gap-8 border-s-2 border-[var(--p)] ps-7' :
                    variant === 'dedication5' ? 'mx-auto max-w-[920px]' :
                    'grid gap-14 md:gap-20',
                )}>
                    {visibleItems.map((section, visibleIndex) => {
                        const i = variant === 'dedication3' || variant === 'dedication5' ? activeIndex : visibleIndex;
                        return (
                        <div key={`${i}-${section.title}`} className={cn(
                            'grid items-center gap-8 min-[900px]:grid-cols-2 min-[900px]:gap-14',
                            variant === 'dedication2' && 'block rounded-2xl border border-[#e6e8f0] bg-white p-6',
                            variant === 'dedication4' && 'relative before:absolute before:-start-[36px] before:top-3 before:h-4 before:w-4 before:rounded-full before:bg-[var(--p)]',
                            variant === 'dedication5' && 'animate-[lp-fade_.35s_ease_both]',
                        )}>
                            <div className={cn(i % 2 === 1 && 'min-[900px]:order-2')}>
                                <h3 className="text-2xl font-extrabold leading-[1.2] tracking-[-0.02em] md:text-[28px]">{section.title}</h3>
                                {section.description && <p className="mt-3 text-[17px] text-[#5b6678]">{section.description}</p>}
                                {section.keyPoints?.length > 0 && (
                                    <ul className="mt-5 grid gap-3">
                                        {section.keyPoints.map((point: string, k: number) => (
                                            <li key={k} className="flex items-start gap-3 text-[#334155]">
                                                <CheckCircle className="mt-0.5 h-5 w-5 flex-none text-[var(--p)]" strokeWidth={1.9} />{point}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                            {section.screenshot && (
                                <div className={cn(i % 2 === 1 && 'min-[900px]:order-1')}>
                                    <div className="overflow-hidden rounded-[18px] border border-[#e5e9f0] bg-white shadow-[0_26px_60px_-24px_rgba(15,23,42,.28)]">
                                        <img src={imgSrc(section.screenshot)} alt={section.title} loading="lazy" className="block w-full" />
                                    </div>
                                </div>
                            )}
                        </div>
                        );
                    })}
                </div>
                {variant === 'dedication5' && items.length > 1 && (
                    <div className="mt-6 flex justify-center gap-2">
                        {items.map((item, index) => <button key={index} type="button" aria-label={item.title} aria-current={activeIndex === index} onClick={() => setActiveIndex(index)} className={cn('h-2.5 rounded-full transition-all', activeIndex === index ? 'w-7 bg-[var(--p)]' : 'w-2.5 bg-slate-300 hover:bg-slate-400')} />)}
                    </div>
                )}
            </div>
        </section>
    );
}
