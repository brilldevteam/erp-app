// Split a selector list on top-level commas (ignores commas inside :is(), [attr="a,b"], etc.)
function splitSelectorList(selectorText: string): string[] {
    const parts: string[] = [];
    let depth = 0;
    let quote: string | null = null;
    let current = '';

    for (const char of selectorText) {
        if (quote) {
            if (char === quote) quote = null;
        } else if (char === '"' || char === "'") {
            quote = char;
        } else if (char === '(' || char === '[') {
            depth++;
        } else if (char === ')' || char === ']') {
            depth--;
        } else if (char === ',' && depth === 0) {
            parts.push(current);
            current = '';
            continue;
        }
        current += char;
    }
    parts.push(current);

    return parts;
}

// Prefix a selector with the page scope; html/body/:root map to the scope element itself
function scopeSelector(selector: string, scope: string): string {
    let rest = selector.trim();
    if (!rest || rest.startsWith(scope)) return rest;

    let targetsRoot = false;
    let match;
    while ((match = rest.match(/^(?::root|html|body)(?![\w-])\s*>?\s*/i))) {
        rest = rest.slice(match[0].length);
        targetsRoot = true;
    }

    if (targetsRoot && !rest) return scope;
    return `${scope} ${rest}`;
}

function scopeRules(rules: CSSRuleList, scope: string, parent: CSSStyleSheet | CSSGroupingRule) {
    for (let i = rules.length - 1; i >= 0; i--) {
        const rule = rules[i];

        if (rule instanceof CSSStyleRule) {
            rule.selectorText = splitSelectorList(rule.selectorText)
                .map((selector) => scopeSelector(selector, scope))
                .join(', ');
        } else if (rule instanceof CSSImportRule || rule instanceof CSSPageRule || rule instanceof CSSNamespaceRule) {
            // Rules that would load external sheets or affect the whole document are dropped
            parent.deleteRule(i);
        } else if (rule instanceof CSSGroupingRule) {
            // @media, @supports, @container, @layer blocks
            scopeRules(rule.cssRules, scope, rule);
        }
        // @keyframes, @font-face, etc. are kept as-is
    }
}

// Parse the page's custom CSS and rewrite every selector so it only matches inside the page content.
// Invalid rules are dropped by the browser's CSS parser instead of breaking the page.
export function scopeCustomCss(css: string, scope: string): string {
    if (!css.trim() || typeof document === 'undefined') return '';

    try {
        let sheet: CSSStyleSheet | null = null;

        if ('replaceSync' in CSSStyleSheet.prototype) {
            sheet = new CSSStyleSheet();
            sheet.replaceSync(css);
        } else {
            // Older browsers: parse in an inert document so nothing is applied to this page
            const doc = document.implementation.createHTMLDocument('');
            const style = doc.createElement('style');
            style.textContent = css;
            doc.head.appendChild(style);
            sheet = style.sheet;
        }

        if (!sheet) return '';

        scopeRules(sheet.cssRules, scope, sheet);

        return Array.from(sheet.cssRules).map((rule) => rule.cssText).join('\n');
    } catch {
        return '';
    }
}

export interface CustomPageColors {
    primary: string;
    secondary: string;
    accent: string;
}

export const DEFAULT_CUSTOM_PAGE_COLORS: CustomPageColors = {
    primary: '#10b981',
    secondary: '#059669',
    accent: '#065f46'
};

// CSS variables that page content (e.g. style="background-color: var(--color-primary)") relies on.
// Shared by the published page and the editor preview so both resolve colors identically.
export function customPageColorVars(colors?: Partial<CustomPageColors> | null): Record<string, string> {
    const c = { ...DEFAULT_CUSTOM_PAGE_COLORS, ...(colors || {}) };
    return {
        '--color-primary': c.primary,
        '--color-secondary': c.secondary,
        '--color-accent': c.accent
    };
}

// Existing custom pages may contain light-only Tailwind classes saved in the database.
// Keep these rules scoped to the custom content so dark mode does not affect the app shell.
export function customPageDarkCss(scope: string): string {
    return `
.dark ${scope} .text-gray-900 { color: rgb(241 245 249); }
.dark ${scope} .text-gray-800 { color: rgb(226 232 240); }
.dark ${scope} .text-gray-700,
.dark ${scope} .text-gray-600 { color: rgb(203 213 225); }
.dark ${scope} .text-gray-500 { color: rgb(148 163 184); }
.dark ${scope} .bg-white,
.dark ${scope} .bg-gray-50,
.dark ${scope} .bg-gray-100 { background-color: rgb(30 41 59); }
.dark ${scope} [style*="color-mix"][style*="white"] { background-color: color-mix(in srgb, var(--color-primary) 12%, rgb(15 23 42)) !important; }
.dark ${scope} .border,
.dark ${scope} .border-gray-100,
.dark ${scope} .border-gray-200,
.dark ${scope} hr { border-color: rgb(51 65 85); }
`;
}

// ---- Landing page font family (Theme Color > Font Family) -------------------------------------
// Stored as config_sections.font_family (a font name from this list; empty = default Figtree).
// `w` is the weight list requested from Google Fonts; fonts without a weight must not ask for it
// or Google rejects the whole request.
const FULL = '400;500;600;700;800';
export const GOOGLE_FONTS: { name: string; w: string }[] = [
    { name: 'Albert Sans', w: FULL }, { name: 'Archivo', w: FULL }, { name: 'Barlow', w: FULL },
    { name: 'Be Vietnam Pro', w: FULL }, { name: 'Bebas Neue', w: '' }, { name: 'Cabin', w: '400;500;600;700' },
    { name: 'Cairo', w: FULL }, { name: 'DM Sans', w: FULL }, { name: 'Epilogue', w: FULL },
    { name: 'Figtree', w: FULL }, { name: 'Fira Sans', w: FULL }, { name: 'Heebo', w: FULL },
    { name: 'Hind', w: '400;500;600;700' }, { name: 'IBM Plex Sans', w: '400;500;600;700' }, { name: 'Inter', w: FULL },
    { name: 'Inter Tight', w: FULL }, { name: 'Josefin Sans', w: '400;500;600;700' }, { name: 'Jost', w: FULL },
    { name: 'Kanit', w: FULL }, { name: 'Karla', w: FULL }, { name: 'Lato', w: '400;700' },
    { name: 'Lexend', w: FULL }, { name: 'Libre Baskerville', w: '400;700' }, { name: 'Lora', w: '400;500;600;700' },
    { name: 'Manrope', w: FULL }, { name: 'Merriweather', w: '400;700' }, { name: 'Montserrat', w: FULL },
    { name: 'Mukta', w: FULL }, { name: 'Mulish', w: FULL }, { name: 'Noto Sans', w: FULL },
    { name: 'Nunito', w: FULL }, { name: 'Nunito Sans', w: FULL }, { name: 'Open Sans', w: FULL },
    { name: 'Oswald', w: '400;500;600;700' }, { name: 'Outfit', w: FULL }, { name: 'Plus Jakarta Sans', w: FULL },
    { name: 'Playfair Display', w: FULL }, { name: 'Poppins', w: FULL }, { name: 'Prompt', w: FULL },
    { name: 'PT Sans', w: '400;700' }, { name: 'Public Sans', w: FULL }, { name: 'Quicksand', w: '400;500;600;700' },
    { name: 'Raleway', w: FULL }, { name: 'Red Hat Display', w: FULL }, { name: 'Roboto', w: '400;500;700' },
    { name: 'Roboto Slab', w: FULL }, { name: 'Rubik', w: FULL }, { name: 'Sora', w: FULL },
    { name: 'Source Sans 3', w: FULL }, { name: 'Space Grotesk', w: '400;500;600;700' }, { name: 'Tajawal', w: '400;500;700;800' },
    { name: 'Titillium Web', w: '400;600;700' }, { name: 'Ubuntu', w: '400;500;700' }, { name: 'Urbanist', w: FULL },
    { name: 'Work Sans', w: FULL },
];

// Google Fonts stylesheet URL for a saved font name, or null for the default / unknown names
export function googleFontUrl(name?: string | null): string | null {
    const font = GOOGLE_FONTS.find((f) => f.name === name);
    if (!font) return null;
    const family = font.name.replace(/ /g, '+');
    return `https://fonts.googleapis.com/css2?family=${family}${font.w ? `:wght@${font.w}` : ''}&display=swap`;
}
