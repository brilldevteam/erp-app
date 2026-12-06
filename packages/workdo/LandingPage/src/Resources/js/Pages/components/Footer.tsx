import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { getAdminSetting, getImagePath } from '@/utils/helpers';
import { Scope, pageHref, BTN, WRAP, LOGO_SQ } from './Header';
import { cn } from '@/lib/utils';
import { Dribbble, Facebook, Github, Globe, Instagram, Linkedin, MessageCircle, Twitter, Youtube } from 'lucide-react';

// colours per footer look: dark (Standard, Centered, Split), light (Minimal) and the brand gradient (Modern)
const TONES = {
    dark: {
        footer: 'bg-slate-900 text-slate-300',
        muted: 'text-slate-400',
        heading: 'text-white',
        faint: 'text-slate-500',
        line: 'border-slate-800',
        link: 'text-slate-400 hover:text-[var(--p)]',
        input: 'border-slate-700 bg-slate-800 text-white',
        button: 'border-[var(--p)] bg-[var(--p)] text-white',
        social: 'border-slate-700 bg-slate-800 text-slate-300 hover:border-[var(--p)] hover:bg-[var(--p)] hover:text-white',
        logoSq: '',
    },
    light: {
        footer: 'border-t border-[#e6e8f0] bg-white dark:bg-card text-slate-600',
        muted: 'text-[#5b6678]',
        heading: 'text-slate-900 dark:text-slate-100',
        faint: 'text-[#5b6678]',
        line: 'border-[#e6e8f0]',
        link: 'text-[#5b6678] hover:text-[var(--p)]',
        input: 'border-[#e5e9f0] bg-white dark:bg-card text-slate-900 dark:text-slate-100',
        button: 'border-[var(--p)] bg-[var(--p)] text-white',
        social: 'border-[#e6e8f0] bg-white dark:bg-card text-slate-600 hover:border-[var(--p)] hover:bg-[var(--p)] hover:text-white',
        logoSq: '',
    },
    brand: {
        footer: 'bg-[linear-gradient(135deg,var(--p),var(--s))] text-white',
        muted: 'text-white/80',
        heading: 'text-white',
        faint: 'text-white/75',
        line: 'border-white/20',
        link: 'text-white/80 hover:text-white',
        input: 'border-white/30 bg-white/15 text-white placeholder:text-white/60',
        button: 'border-white bg-white text-[var(--p)]',
        social: 'border-white/30 bg-white/10 text-white hover:border-white hover:bg-white hover:text-[var(--p)]',
        logoSq: 'bg-white text-[var(--p)]',
    },
};

const SOCIAL: Record<string, { icon: typeof Globe; label: string }> = {
    facebook: { icon: Facebook, label: 'Facebook' },
    x: { icon: Twitter, label: 'X' },
    instagram: { icon: Instagram, label: 'Instagram' },
    linkedin: { icon: Linkedin, label: 'LinkedIn' },
    youtube: { icon: Youtube, label: 'YouTube' },
    github: { icon: Github, label: 'GitHub' },
    dribbble: { icon: Dribbble, label: 'Dribbble' },
    whatsapp: { icon: MessageCircle, label: 'WhatsApp' },
    website: { icon: Globe, label: 'Website' },
};

// only web links are rendered, so a saved "javascript:" or empty value never ends up in an href
const isWebUrl = (url?: string) => /^https?:\/\//i.test(url?.trim() || '');

export default function Footer({ settings }: { settings?: any }) {
    const { t } = useTranslation();
    const data = settings?.config_sections?.sections?.footer || {};
    const companyName = settings?.company_name || 'wazely.io';
    // Footer > Footer Variant: footer1 Standard, footer2 Minimal, footer3 Centered, footer4 Split, footer5 Modern
    const variant: string = ['footer2', 'footer3', 'footer4', 'footer5'].includes(data.variant) ? data.variant : 'footer1';
    const tone = TONES[variant === 'footer2' ? 'light' : variant === 'footer5' ? 'brand' : 'dark'];
    // the dark logo sits on the white Minimal footer, the light one on the others
    const logoPath = getAdminSetting(variant === 'footer2' ? 'logo_dark' : 'logo_light') || getAdminSetting(variant === 'footer2' ? 'logo_light' : 'logo_dark');
    const logoUrl = logoPath ? getImagePath(logoPath) : null;
    const [email, setEmail] = useState('');
    const [busy, setBusy] = useState(false);
    const [done, setDone] = useState(false);
    const sections: any[] = (data.navigation_sections || []).slice(0, 3);
    // Company Information is authoritative; legacy footer values only apply when
    // those fields are absent. An intentionally cleared field must stay hidden.
    const contactEmail = settings?.contact_email ?? data.email ?? '';
    const contactPhone = settings?.contact_phone ?? data.phone ?? '';
    const socialLinks: any[] = (data.social_links || []).filter((s: any) => SOCIAL[s?.platform] && isWebUrl(s.url));

    const subscribe = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!email.trim()) { toast.error('Please enter your email address'); return; }
        setBusy(true);
        try {
            const res = await fetch(route('newsletter.subscribe'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
                body: JSON.stringify({ email: email.trim() }),
            });
            const json = await res.json();
            if (json.success) { toast.success(json.message); setEmail(''); setDone(true); } else { toast.error(json.message); }
        } catch {
            toast.error('An error occurred. Please try again.');
        } finally {
            setBusy(false);
        }
    };

    // column links slide a little on hover; inline links (Minimal, Centered) only change colour
    const columnLink = cn('block py-1 text-sm transition-[color,transform] duration-200 hover:translate-x-[5px] rtl:hover:-translate-x-[5px]', tone.link);
    const inlineLink = cn('text-sm font-medium transition-colors duration-200', tone.link);
    const link = (cls: string) => (l: any, i: number) => l.target === '_blank'
        ? <a key={i} className={cls} href={pageHref(l.href)} target="_blank" rel="noopener noreferrer">{l.text}</a>
        : <Link key={i} className={cls} href={pageHref(l.href)}>{l.text}</Link>;
    const allLinks: any[] = sections.flatMap((s) => s.links || []);

    const hasNewsletter = !!(data.newsletter_title || data.newsletter_description || data.newsletter_button_text);
    const hasContact = !!(contactEmail || contactPhone || settings?.contact_address);

    const logo = (
        <Link href={route('landing.page')} className={cn('inline-flex min-w-0 max-w-full items-center gap-2.5 text-xl font-extrabold', tone.heading)}>
            {logoUrl
                ? <img src={logoUrl} alt={companyName} width={240} height={48} loading="lazy" className="h-12 w-60 min-w-0 max-w-full object-contain object-left rtl:object-right" />
                : <><i className={cn(LOGO_SQ, tone.logoSq)}>{companyName.charAt(0)}</i>{companyName}</>}
        </Link>
    );

    const description = data.description && <p className={cn('my-3 text-sm', tone.muted)}>{data.description}</p>;

    // stacked contact lines for the column layouts
    const contact = hasContact && (
        <>
            {contactEmail && <a className={columnLink} href={`mailto:${contactEmail}`}>{contactEmail}</a>}
            {contactPhone && <a className={columnLink} href={`tel:${contactPhone}`}>{contactPhone}</a>}
            {settings?.contact_address && <span className={cn('block text-sm', tone.muted)}>{settings.contact_address}</span>}
        </>
    );

    const columns = sections.map((s, i) => (
        <div key={i}>
            <h4 className={cn('mb-3.5 text-[15px] font-medium', tone.heading)}>{s.title}</h4>
            {(s.links || []).map(link(columnLink))}
        </div>
    ));

    const form = (cls?: string) => done
        ? <span className={cn('text-sm font-medium', variant === 'footer5' ? 'text-white' : 'text-emerald-500')}>{t('Thanks, you are subscribed.')}</span>
        : (
            <form className={cn('mt-3 flex gap-2', cls)} onSubmit={subscribe}>
                <input
                    type="email"
                    required
                    placeholder={t('Your email')}
                    aria-label={t('Email')}
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    className={cn('min-w-0 flex-1 rounded-[10px] border px-3.5 py-[11px] focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)]', tone.input)}
                />
                <button className={cn(BTN, 'px-4 py-[11px]', tone.button)} disabled={busy}>{data.newsletter_button_text || t('Subscribe')}</button>
            </form>
        );

    const newsletter = hasNewsletter && (
        <div>
            {data.newsletter_title && <h4 className={cn('mb-3.5 text-[15px] font-medium', tone.heading)}>{data.newsletter_title}</h4>}
            {data.newsletter_description && <p className={cn('my-3 text-sm', tone.muted)}>{data.newsletter_description}</p>}
            {form()}
        </div>
    );

    const social = socialLinks.length > 0 && (
        <div className="flex flex-wrap justify-center gap-2.5">
            {socialLinks.map((s, i) => {
                const { icon: Icon, label } = SOCIAL[s.platform];
                return (
                    <a key={i} href={s.url.trim()} target="_blank" rel="noopener noreferrer" aria-label={label} title={label}
                        className={cn('grid h-9 w-9 place-items-center rounded-[10px] border transition-[color,background-color,border-color,transform] duration-200 hover:-translate-y-0.5 focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)]', tone.social)}>
                        <Icon className="h-4 w-4" aria-hidden />
                    </a>
                );
            })}
        </div>
    );

    const copyright = data.copyright_text && <span className={cn('text-center text-[13px] sm:text-start', tone.faint)}>{data.copyright_text}</span>;

    // copyright at the start, social icons at the end (flips with RTL); stacked and centred on phones
    const bottomBar = (copyright || social) && (
        <div className={cn('mt-12 flex flex-col items-center gap-4 border-t py-[22px] sm:flex-row sm:justify-between', tone.line)}>
            {copyright || <span />}
            {social}
        </div>
    );

    let body: React.ReactNode;
    if (variant === 'footer2') {
        // Minimal: logo, every link in one row and the social icons, then the copyright
        body = (
            <>
                <div className="flex flex-col items-center gap-6 py-10 md:flex-row md:justify-between">
                    {logo}
                    {allLinks.length > 0 && <nav className="flex flex-wrap justify-center gap-x-6 gap-y-2">{allLinks.map(link(inlineLink))}</nav>}
                    {social}
                </div>
                {copyright && <div className={cn('border-t py-5 text-center', tone.line)}>{copyright}</div>}
            </>
        );
    } else if (variant === 'footer3') {
        // Centered: one centred column from the logo down to the copyright
        body = (
            <div className="mx-auto flex max-w-[720px] flex-col items-center text-center">
                {logo}
                {data.description && <p className={cn('mt-4 max-w-[560px] text-sm', tone.muted)}>{data.description}</p>}
                {allLinks.length > 0 && <nav className="mt-7 flex flex-wrap justify-center gap-x-6 gap-y-2">{allLinks.map(link(inlineLink))}</nav>}
                {hasNewsletter && (
                    <div className="mt-9 w-full max-w-[440px]">
                        {data.newsletter_title && <h4 className={cn('text-[15px] font-medium', tone.heading)}>{data.newsletter_title}</h4>}
                        {data.newsletter_description && <p className={cn('mt-1.5 text-sm', tone.muted)}>{data.newsletter_description}</p>}
                        {form()}
                    </div>
                )}
                {hasContact && (
                    <div className={cn('mt-7 flex flex-wrap justify-center gap-x-5 gap-y-1 text-sm', tone.muted)}>
                        {contactEmail && <a className={inlineLink} href={`mailto:${contactEmail}`}>{contactEmail}</a>}
                        {contactPhone && <a className={inlineLink} href={`tel:${contactPhone}`}>{contactPhone}</a>}
                        {settings?.contact_address && <span>{settings.contact_address}</span>}
                    </div>
                )}
                {social && <div className="mt-7">{social}</div>}
                {copyright && <div className={cn('mt-9 w-full border-t py-[22px]', tone.line)}>{copyright}</div>}
            </div>
        );
    } else if (variant === 'footer4') {
        // Split: brand, contact and newsletter on one side, the link columns on the other
        body = (
            <>
                <div className="grid gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)] lg:gap-16">
                    <div className="flex flex-col gap-6">
                        <div>{logo}{description}{contact}</div>
                        {newsletter}
                    </div>
                    {sections.length > 0 && <div className="grid grid-cols-2 gap-9 sm:grid-cols-3">{columns}</div>}
                </div>
                {bottomBar}
            </>
        );
    } else if (variant === 'footer5') {
        // Modern: the newsletter as a band on top, then the brand and link columns
        const cols = 1 + sections.length;
        body = (
            <>
                {hasNewsletter && (
                    <div className="mb-12 flex flex-col gap-5 rounded-3xl border border-white/20 bg-white/10 p-6 backdrop-blur-sm md:flex-row md:items-center md:justify-between md:p-8">
                        <div className="max-w-[520px]">
                            {data.newsletter_title && <h4 className="text-xl font-extrabold tracking-tight text-white md:text-2xl">{data.newsletter_title}</h4>}
                            {data.newsletter_description && <p className={cn('mt-1.5 text-sm', tone.muted)}>{data.newsletter_description}</p>}
                        </div>
                        {form('mt-0 w-full md:max-w-[420px]')}
                    </div>
                )}
                <div className="grid grid-cols-1 gap-9 min-[521px]:grid-cols-2 min-[861px]:[grid-template-columns:var(--cols)]" style={{ '--cols': `1.4fr repeat(${cols - 1}, 1fr)` } as React.CSSProperties}>
                    <div>{logo}{description}{contact}</div>
                    {columns}
                </div>
                {bottomBar}
            </>
        );
    } else {
        // Standard: brand, link columns and newsletter side by side
        const cols = 1 + sections.length + (hasNewsletter ? 1 : 0);
        // 4 columns use the original proportions, fewer columns share the width evenly
        const template = cols === 4 ? '1.4fr 1fr 1fr 1.4fr' : `repeat(${cols}, 1fr)`;
        body = (
            <>
                <div className="grid grid-cols-1 gap-9 min-[521px]:grid-cols-2 min-[861px]:[grid-template-columns:var(--cols)]" style={{ '--cols': template } as React.CSSProperties}>
                    <div>{logo}{description}{contact}</div>
                    {columns}
                    {newsletter}
                </div>
                {bottomBar}
            </>
        );
    }

    return (
        <Scope settings={settings}>
            <footer
                className={cn(
                    'relative',
                    tone.footer,
                    variant === 'footer2' ? 'mt-0' : 'pt-16',
                    variant === 'footer3' && 'pb-2',
                    // Standard keeps its curved top edge
                    variant === 'footer1' && "mt-11 before:absolute before:inset-x-0 before:-top-10 before:h-[41px] before:bg-slate-900 before:[clip-path:ellipse(60%_100%_at_50%_100%)] before:content-[''] md:mt-[60px]",
                )}
            >
                <div className={WRAP}>{body}</div>
            </footer>
        </Scope>
    );
}
