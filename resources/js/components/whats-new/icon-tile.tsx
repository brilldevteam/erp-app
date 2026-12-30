import {
    BarChart3, Boxes, CalendarDays, CircleDot, ClipboardList, Import, Landmark, Languages,
    Layers, LucideIcon, Palette, PieChart, Receipt, ShieldCheck, Sparkles, Stamp, Users, Wallet, BookUser,
} from 'lucide-react';

// Shared by the What's new page and the What's new popup, so both show the same icon tiles.

export const ICONS: Record<string, LucideIcon> = {
    palette: Palette, layers: Layers, status: CircleDot, languages: Languages, sparkles: Sparkles,
    users: Users, calendar: CalendarDays, approvals: Stamp, wallet: Wallet, passport: BookUser, import: Import,
    landmark: Landmark, pie: PieChart, chart: BarChart3, boxes: Boxes, receipt: Receipt, clipboard: ClipboardList, shield: ShieldCheck,
};

/** localStorage key holding the date of the newest release the user has seen. */
export const WHATS_NEW_SEEN_KEY = 'whats-new-seen';

// Icon tiles: each feature gets its own two-tone colour (light at the top, a little deeper at the bottom),
// picked from a set that sits with the Wazely cyan-to-purple gradient. Stable per icon, so it never shuffles.
export const TONES = [
    { from: '#e3fbff', to: '#bdeffa', icon: '#0e8fb3' }, // cyan
    { from: '#e8f0ff', to: '#c6d8ff', icon: '#2f66e6' }, // blue
    { from: '#f2eaff', to: '#d9caff', icon: '#7646d6' }, // violet
    { from: '#e3fbf0', to: '#bfeed8', icon: '#0c9466' }, // green
    { from: '#fff3e3', to: '#ffdcb5', icon: '#d0670a' }, // amber
    { from: '#ffeaf4', to: '#ffcde4', icon: '#cf3479' }, // rose
];
export const ICON_KEYS = Object.keys(ICONS);
export function toneFor(icon: string) {
    const i = ICON_KEYS.indexOf(icon);
    return TONES[(i < 0 ? 0 : i) % TONES.length];
}

/** Gradient icon tile with a thin white edge, so it stands out on white and on tinted backgrounds. */
export function IconTile({ icon, box, glyph, radius = 'rounded-xl', edge = 'border-2 shadow-[0_6px_16px_-8px_rgba(15,23,42,0.35)]' }: { icon: string; box: string; glyph: string; radius?: string; edge?: string }) {
    const Icon = ICONS[icon] || Sparkles;
    const tone = toneFor(icon);
    return (
        <span
            className={`inline-flex shrink-0 items-center justify-center border-white dark:border-white/15 ${edge} ${radius} ${box}`}
            style={{ backgroundImage: `linear-gradient(180deg, ${tone.from}, ${tone.to})`, color: tone.icon }}
        >
            <Icon className={glyph} strokeWidth={1.75} />
        </span>
    );
}

