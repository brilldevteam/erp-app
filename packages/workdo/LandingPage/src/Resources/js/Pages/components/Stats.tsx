import { useEffect, useState } from 'react';
import { Scope, useReveal, reducedMotion, WRAP } from './Header';
import { cn } from '@/lib/utils';

// "10,000+", "99.9%" count up from 0 when run turns true; anything else (e.g. "24/7") is shown as is
function CountUp({ value, run }: { value: string; run: boolean }) {
    const [text, setText] = useState(value);
    useEffect(() => {
        const m = String(value).match(/^(\D*)([\d,.]+)(.*)$/);
        if (!run || !m || reducedMotion() || /^\d+\/\d+$/.test(String(value))) { setText(value); return; }
        const raw = m[2], comma = raw.includes(','), num = parseFloat(raw.replace(/,/g, ''));
        if (isNaN(num)) { setText(value); return; }
        const dec = (raw.split('.')[1] || '').length, t0 = performance.now();
        let frame = 0;
        const step = (t: number) => {
            const p = Math.min((t - t0) / 1600, 1), v = num * (1 - Math.pow(1 - p, 3));
            setText(m[1] + (comma ? Math.round(v).toLocaleString('en-US') : v.toFixed(dec)) + m[3]);
            if (p < 1) frame = requestAnimationFrame(step);
        };
        frame = requestAnimationFrame(step);
        return () => cancelAnimationFrame(frame);
    }, [value, run]);
    return <>{text}</>;
}

const COLS: Record<number, string> = { 1: 'md:grid-cols-1', 2: 'md:grid-cols-2', 3: 'md:grid-cols-3', 4: 'md:grid-cols-4' };

// Circular: how much of the ring is filled; a percentage fills that much, any other value a full ring
const ringFill = (value: string) => {
    const m = String(value).match(/^([\d.]+)\s*%/);
    return m ? Math.min(100, parseFloat(m[1])) : 100;
};

function Ring({ value, run }: { value: string; run: boolean }) {
    const r = 52, length = 2 * Math.PI * r;
    const fill = run ? ringFill(value) : 0;
    return (
        <svg viewBox="0 0 120 120" className="absolute inset-0 h-full w-full -rotate-90" aria-hidden>
            <circle cx="60" cy="60" r={r} fill="none" stroke="var(--tint)" strokeWidth="8" />
            <circle
                cx="60" cy="60" r={r} fill="none" stroke="var(--p)" strokeWidth="8" strokeLinecap="round"
                strokeDasharray={length} strokeDashoffset={length * (1 - fill / 100)}
                className="transition-[stroke-dashoffset] duration-[1600ms] ease-out motion-reduce:transition-none"
            />
        </svg>
    );
}

export default function Stats({ settings }: { settings?: any }) {
    const data = settings?.config_sections?.sections?.stats || {};
    const stats: any[] = data.stats || [];
    const r = useReveal<HTMLDivElement>();
    if (stats.length === 0) return null;
    // Stats > Stats Variant: stats1 Colored Background, stats2 Cards, stats3 Minimal, stats4 Circular, stats5 Gradient
    const variant: string = ['stats2', 'stats3', 'stats4', 'stats5'].includes(data.variant) ? data.variant : 'stats1';
    const cols = COLS[Math.min(stats.length, 4)];
    const count = (s: any) => <CountUp value={String(s.value)} run={r.seen} />;

    let body: React.ReactNode;
    if (variant === 'stats2') {
        // Cards: one white card per number with a brand line on top
        body = (
            <div className={cn('grid grid-cols-2 gap-4', cols)}>
                {stats.map((s, i) => (
                    <div key={i} className="relative overflow-hidden rounded-[18px] border border-[#e6e8f0] bg-white dark:bg-card px-5 py-7 text-center shadow-[0_14px_34px_-24px_rgba(15,23,42,.35)] transition-transform duration-200 before:absolute before:inset-x-0 before:top-0 before:h-1 before:bg-[linear-gradient(90deg,var(--p),var(--a))] before:content-[''] hover:-translate-y-1 motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                        <strong className="block text-4xl font-extrabold text-[var(--p)]">{count(s)}</strong>
                        <span className="mt-1 block text-sm font-medium text-[#5b6678]">{s.label}</span>
                    </div>
                ))}
            </div>
        );
    } else if (variant === 'stats3') {
        // Minimal: plain numbers split by thin lines
        body = (
            <div className={cn('grid grid-cols-2 border-y border-[#e6e8f0]', cols)}>
                {stats.map((s, i) => (
                    <div key={i} className="border-[#e6e8f0] px-5 py-8 text-center max-md:[&:nth-child(-n+2)]:border-b max-md:odd:border-e md:border-e md:last:border-e-0">
                        <strong className="block text-[44px] font-extrabold leading-none tracking-tight text-slate-900">{count(s)}</strong>
                        <span className="mt-2.5 block text-sm font-medium uppercase tracking-[0.08em] text-[#5b6678]">{s.label}</span>
                    </div>
                ))}
            </div>
        );
    } else if (variant === 'stats4') {
        // Circular: each number inside a ring that draws itself in
        body = (
            <div className={cn('grid grid-cols-2 gap-x-4 gap-y-8', cols)}>
                {stats.map((s, i) => (
                    <div key={i} className="flex flex-col items-center text-center">
                        <div className="relative grid h-32 w-32 place-items-center md:h-36 md:w-36">
                            <Ring value={String(s.value)} run={r.seen} />
                            <strong className="relative text-2xl font-extrabold text-slate-900 md:text-[26px]">{count(s)}</strong>
                        </div>
                        <span className="mt-3 text-sm font-medium text-[#5b6678]">{s.label}</span>
                    </div>
                ))}
            </div>
        );
    } else if (variant === 'stats5') {
        // Gradient: a brand gradient band with glass tiles
        body = (
            <div className="relative overflow-hidden rounded-[26px] bg-[linear-gradient(120deg,var(--p),var(--s)_55%,var(--a))] p-3 sm:p-4">
                <div className="pointer-events-none absolute -end-20 -top-20 h-64 w-64 rounded-full bg-white/10" aria-hidden />
                <div className="pointer-events-none absolute -bottom-24 -start-16 h-56 w-56 rounded-full bg-white/10" aria-hidden />
                <div className={cn('relative grid grid-cols-2 gap-3 sm:gap-4', cols)}>
                    {stats.map((s, i) => (
                        <div key={i} className="rounded-[18px] border border-white/20 bg-white/10 px-5 py-7 text-center text-white backdrop-blur-sm transition-colors hover:bg-white/[.16]">
                            <strong className="block text-4xl font-extrabold">{count(s)}</strong>
                            <span className="text-sm font-medium text-white/90">{s.label}</span>
                        </div>
                    ))}
                </div>
            </div>
        );
    } else {
        // Colored Background: one brand-coloured strip split into cells
        body = (
            <div className={cn('grid grid-cols-2 overflow-hidden rounded-[18px] bg-[var(--p)] text-white', cols)}>
                {stats.map((s, i) => (
                    <div key={i} className="border-b border-e border-white/[.14] px-5 py-7 text-center transition-colors hover:bg-white/[.07] max-md:even:border-e-0 md:border-b-0 md:last:border-e-0">
                        <strong className="block text-4xl font-extrabold">{count(s)}</strong>
                        <span className="text-sm font-medium text-white/90">{s.label}</span>
                    </div>
                ))}
            </div>
        );
    }

    return (
        <Scope settings={settings}>
            <div className="mt-11">
                <div className={WRAP}>
                    <div ref={r.ref} className={r.className} style={r.style}>{body}</div>
                </div>
            </div>
        </Scope>
    );
}
