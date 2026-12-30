import React, { createContext, useContext, ReactNode, useEffect } from 'react';
import { usePage } from '@inertiajs/react';
import axios from 'axios';
import { useTheme } from 'next-themes';
import { getImagePath } from '@/utils/helpers';

export const brandFontFamilies = ['System', 'Figtree', 'Inter', 'Roboto', 'Poppins', 'Nunito', 'Arial'] as const;

interface BrandSettings {
  logo_dark?: string;
  logo_light?: string;
  favicon?: string;
  titleText?: string;
  footerText?: string;
  sidebarVariant?: string;
  sidebarStyle?: string;
  themeMode?: string;
  themeColor?: string;
  customColor?: string;
  layoutDirection?: string;
  fontFamily?: string;
}

/** The signed-in user's own appearance choices (header Appearance panel). Override the company brand settings. */
export interface UserAppearance {
  themeMode?: 'light' | 'dark' | 'system';
  themeColor?: 'blue' | 'purple' | 'pink' | 'red' | 'orange' | 'amber' | 'green' | 'slate';
  sidebarStyle?: 'plain' | 'colored' | 'gradient';
  sidebarVariant?: 'floating' | 'glass' | 'wazely' | 'minimal';
  toastPosition?: 'top-center' | 'top-right' | 'bottom-right';
}

export const TOAST_POSITION_EVENT = 'erp:toast-position';

/** Status the user picks in the header (Available / Away / Busy); others see it in the messenger. */
export type PresenceStatus = 'available' | 'away' | 'busy';

// Saves run one after another, so quick clicks in the panel cannot overwrite each other.
let appearanceSaves: Promise<unknown> = Promise.resolve();

// Each page mounts its own BrandProvider, and a page can load before the last save reaches the server.
// Keep the user's latest choices here so every page shows the same theme straight away.
let appearanceCache: { userId?: number; override: UserAppearance; reset: boolean } = { override: {}, reset: false };

interface BrandContextType {
  settings: BrandSettings;
  appearance: UserAppearance;
  updateAppearance: (change: UserAppearance) => void;
  resetAppearance: () => void;
  presence: PresenceStatus;
  updatePresence: (status: PresenceStatus) => void;
  getPreviewUrl: (path: string) => string;
  getPrimaryColor: () => string;
  getSidebarStyles: () => React.CSSProperties;
  getSidebarClasses: () => string;
  getCompleteSidebarProps: () => { style: React.CSSProperties; className: string };
  getLogoSrc: () => string;
}

const BrandContext = createContext<BrandContextType | undefined>(undefined);

export function BrandProvider({ children }: { children: ReactNode }) {
  const { adminAllSetting, companyAllSetting, loginBrandSetting, auth } = usePage().props as any;
  const isGuest = !auth?.user?.id;
  const isSuperAdmin = auth?.user?.roles?.includes('superadmin');

  let globalSettings;
  if (isGuest && loginBrandSetting && Object.keys(loginBrandSetting).length > 0) {
        globalSettings = loginBrandSetting;
    } else if(isSuperAdmin != undefined) {
        globalSettings = isSuperAdmin ? adminAllSetting : companyAllSetting;
    } else {
        globalSettings = adminAllSetting ;
    }

  // Use user-level layout direction from auth, or detect from HTML lang attribute for guest users
  const layoutDirection = React.useMemo(() => {
    // If user is logged in, use their preference
    if (auth?.layout_direction) {
      return auth.layout_direction;
    }
    
    // For guest users (login page), detect from HTML lang attribute
    const htmlLang = document.documentElement.lang || 'en';
    const rtlLanguages = ['ar', 'he', 'ur', 'fa', 'ps', 'yi'];
    return rtlLanguages.includes(htmlLang) ? 'rtl' : 'ltr';
  }, [auth?.layout_direction]);

  const { setTheme: setNextTheme } = useTheme();
  if (appearanceCache.userId !== auth?.user?.id) {
    appearanceCache = { userId: auth?.user?.id, override: {}, reset: false };
  }
  const [appearanceOverride, setAppearanceOverrideState] = React.useState<UserAppearance>(appearanceCache.override);
  // After "Reset to defaults" the saved choices from the page props are ignored until the next full load.
  const [appearanceWasReset, setAppearanceWasResetState] = React.useState(appearanceCache.reset);
  const setAppearanceOverride = (next: UserAppearance | ((current: UserAppearance) => UserAppearance)) => {
    setAppearanceOverrideState((current) => {
      const value = typeof next === 'function' ? next(current) : next;
      appearanceCache.override = value;
      return value;
    });
  };
  const setAppearanceWasReset = (value: boolean) => {
    appearanceCache.reset = value;
    setAppearanceWasResetState(value);
  };
  const appearance: UserAppearance = { ...(appearanceWasReset ? {} : auth?.user?.ui_preferences || {}), ...appearanceOverride };

  const updateAppearance = (change: UserAppearance) => {
    setAppearanceOverride((current) => ({ ...current, ...change }));
    if (change.toastPosition) {
      window.dispatchEvent(new CustomEvent(TOAST_POSITION_EVENT, { detail: change.toastPosition }));
    }
    if (auth?.user?.id) {
      appearanceSaves = appearanceSaves.then(() => axios.post(route('me.appearance'), change)).catch(() => undefined);
    }
  };

  const resetAppearance = () => {
    setAppearanceWasReset(true);
    setAppearanceOverride({});
    window.dispatchEvent(new CustomEvent(TOAST_POSITION_EVENT, { detail: 'top-center' }));
    if (auth?.user?.id) {
      appearanceSaves = appearanceSaves.then(() => axios.delete(route('me.appearance.reset'))).catch(() => undefined);
    }
  };

  const [presence, setPresence] = React.useState<PresenceStatus>(auth?.user?.presence_status || 'available');
  const updatePresence = (status: PresenceStatus) => {
    const previous = presence;
    setPresence(status);
    axios.post(route('me.active-status'), { status }).catch(() => setPresence(previous));
  };

  const settings: BrandSettings = {
    logo_dark: globalSettings?.logo_dark || '',
    logo_light: globalSettings?.logo_light || '',
    favicon: globalSettings?.favicon || '',
    titleText: globalSettings?.titleText || 'Wazely ERP',
    footerText: globalSettings?.footerText || '© Wazely ERP. All rights reserved.',
    // Floating, Glass and Minimal are the offered styles; older values (inset) fall back to Floating.
    sidebarVariant: (() => {
      const v = appearance.sidebarVariant || globalSettings?.sidebarVariant;
      return v === 'glass' || v === 'wazely' || v === 'minimal' || v === 'floating' ? v : 'floating';
    })(),
    sidebarStyle: appearance.sidebarStyle || globalSettings?.sidebarStyle || 'plain',
    themeMode: appearance.themeMode || globalSettings?.themeMode || 'light',
    themeColor: appearance.themeColor || globalSettings?.themeColor || 'green',
    customColor: globalSettings?.customColor || '#10b981',
    layoutDirection: layoutDirection,
    fontFamily: brandFontFamilies.includes(globalSettings?.fontFamily)
      ? globalSettings.fontFamily : 'System',
  };

  useEffect(() => {
    if (!auth?.user?.id) return;

    const root = document.documentElement;
    const font = settings.fontFamily || 'System';
    const fallback = 'ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
    root.style.setProperty('--brand-font-family', font === 'System' ? fallback : `"${font}", ${fallback}`);
    root.setAttribute('data-brand-font', font);

    let stylesheet: HTMLLinkElement | undefined;
    if (font !== 'System' && font !== 'Arial') {
      stylesheet = document.createElement('link');
      stylesheet.rel = 'stylesheet';
      stylesheet.href = `https://fonts.bunny.net/css?family=${font.toLowerCase()}:400,500,600,700&display=swap`;
      document.head.appendChild(stylesheet);
    }

    return () => {
      stylesheet?.remove();
      root.removeAttribute('data-brand-font');
      root.style.removeProperty('--brand-font-family');
    };
  }, [auth?.user?.id, settings.fontFamily]);

  const getPreviewUrl = (path: string) => {
    return getImagePath(path);
  };

  const themeColors = {
    blue: '#3b82f6',
    green: '#10b981',
    purple: '#8b5cf6',
    orange: '#f97316',
    red: '#ef4444',
    pink: '#ec4899',
    amber: '#a16207',
    slate: '#475569'
  };

  const getPrimaryColor = () => {
    return settings.themeColor === 'custom'
      ? settings.customColor || '#10b981'
      : themeColors[settings.themeColor as keyof typeof themeColors] || '#10b981';
  };

  useEffect(() => {
    const primaryColor = getPrimaryColor();
    const root = document.documentElement;

    // Convert hex to HSL for CSS custom properties
    const hexToHsl = (hex: string) => {
      const r = parseInt(hex.slice(1, 3), 16) / 255;
      const g = parseInt(hex.slice(3, 5), 16) / 255;
      const b = parseInt(hex.slice(5, 7), 16) / 255;

      const max = Math.max(r, g, b);
      const min = Math.min(r, g, b);
      let h = 0, s = 0, l = (max + min) / 2;

      if (max !== min) {
        const d = max - min;
        s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
        switch (max) {
          case r: h = (g - b) / d + (g < b ? 6 : 0); break;
          case g: h = (b - r) / d + 2; break;
          case b: h = (r - g) / d + 4; break;
        }
        h /= 6;
      }

      return `${Math.round(h * 360)} ${Math.round(s * 100)}% ${Math.round(l * 100)}%`;
    };

    // Set CSS custom properties
    root.style.setProperty('--primary', hexToHsl(primaryColor));
    root.style.setProperty('--primary-foreground', '0 0% 98%');

    // Set global RTL direction
    const isRTL = layoutDirection === 'rtl';

    root.dir = isRTL ? 'rtl' : 'ltr';
    root.style.direction = isRTL ? 'rtl' : 'ltr';
    document.body.dir = isRTL ? 'rtl' : 'ltr';
    document.body.style.direction = isRTL ? 'rtl' : 'ltr';

    // Add/remove RTL class from body
    if (isRTL) {
      document.body.classList.add('rtl');
      document.body.classList.remove('ltr');
    } else {
      document.body.classList.add('ltr');
      document.body.classList.remove('rtl');
    }

    // Set theme mode. next-themes (app root) also writes the html class, so keep it on the same mode.
    const themeMode = settings.themeMode;
    if (themeMode) setNextTheme(themeMode);
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

    if (themeMode === 'light') {
      document.body.classList.remove('dark');
      document.body.classList.add('light');
      document.documentElement.classList.remove('dark');
      document.documentElement.classList.add('light');
    } else if (themeMode === 'dark') {
      document.body.classList.remove('light');
      document.body.classList.add('dark');
      document.documentElement.classList.remove('light');
      document.documentElement.classList.add('dark');
    } else if (themeMode === 'system') {
      if (prefersDark) {
        document.body.classList.remove('light');
        document.body.classList.add('dark');
        document.documentElement.classList.remove('light');
        document.documentElement.classList.add('dark');
      } else {
        document.body.classList.remove('dark');
        document.body.classList.add('light');
        document.documentElement.classList.remove('dark');
        document.documentElement.classList.add('light');
      }
    }

    // Sidebar colors for every style (plain / colored / gradient) live in
    // resources/css/app.css under "App sidebar", keyed off data-style.

  }, [settings.themeColor, settings.customColor, layoutDirection, settings.themeMode]);

  const getSidebarStyles = (): React.CSSProperties => {
    const primaryColor = getPrimaryColor();

    if (settings.sidebarStyle === 'colored') {
      return { backgroundColor: primaryColor };
    } else if (settings.sidebarStyle === 'gradient') {
      return {
        background: `linear-gradient(135deg, ${primaryColor} 0%, ${primaryColor}80 100%)`
      };
    }
    return {};
  };

  const getSidebarClasses = () => {
    let classes = '';

    if (settings.sidebarVariant !== 'minimal') {
      // The sidebar's own p-2 gives the 8px gap on every side; an extra margin pushed it off the bottom of the screen.
      classes += ' rounded-lg';
    }

    return classes;
  };

  const getCompleteSidebarProps = () => {
    const styles = getSidebarStyles();
    const classes = getSidebarClasses();
    const hasCustomBackground = styles.backgroundColor || styles.background;

    return {
      style: {
        ...styles,
        ...(hasCustomBackground && {
          backgroundColor: styles.backgroundColor || 'transparent',
          background: styles.background || styles.backgroundColor || 'transparent'
        })
      },
      className: `${classes}`
    };
  };

  const getLogoSrc = () => {
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    const isDark = settings.themeMode === 'dark' || (settings.themeMode === 'system' && prefersDark);
    return isDark ? (settings.logo_light || settings.logo_dark || '') : (settings.logo_dark || settings.logo_light || '');
  };

  return (
    <BrandContext.Provider value={{
      settings,
      appearance,
      updateAppearance,
      resetAppearance,
      presence,
      updatePresence,
      getPreviewUrl,
      getPrimaryColor,
      getSidebarStyles,
      getSidebarClasses,
      getCompleteSidebarProps,
      getLogoSrc
    }}>
      {children}
    </BrandContext.Provider>
  );
}

export function useBrand() {
  const context = useContext(BrandContext);
  if (context === undefined) {
    throw new Error('useBrand must be used within a BrandProvider');
  }
  return context;
}
