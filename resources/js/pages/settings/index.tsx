import { useState, Suspense, useEffect, useMemo, useRef } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/components/ui/tabs';
import { allSettingsItems } from '@/utils/settings';
import { getSettingsComponent } from '@/utils/settings-components';

export default function Settings() {
  const { t } = useTranslation();
  const { auth, globalSettings = {}, emailProviders = {}, cacheSize = '0.00', socialAuthSettings } = usePage().props as any;
  const layoutDirection = auth?.layout_direction === 'rtl' ? 'rtl' : 'ltr';
  const contentScrollAreaRef = useRef<HTMLDivElement>(null);

  const userPermissions = auth?.user?.permissions || [];
  const userRoles = auth?.user?.roles || [];
  const activatedPackages = auth?.user?.activatedPackages || [];

  const sidebarNavItems = useMemo(
    () => allSettingsItems(userPermissions, userRoles, activatedPackages, t),
    [userPermissions, userRoles, activatedPackages, t]
  );

  const visibleSections = sidebarNavItems;
  // Start on the first section this user can see (companies no longer have Brand Settings).
  const [activeSection, setActiveSection] = useState(() => (sidebarNavItems[0]?.href || '').replace('#', ''));

  const handleNavClick = (href: string) => {
    const id = href.replace('#', '');
    const element = document.getElementById(id);
    if (element) {
      element.scrollIntoView({ behavior: 'smooth' });
      setActiveSection(id);
    }
  };

  useEffect(() => {
    const viewport = contentScrollAreaRef.current?.querySelector<HTMLElement>('[data-radix-scroll-area-viewport]');
    if (!viewport) return;

    const handleScroll = () => {
      const sections = sidebarNavItems.map(item => item.href.replace('#', ''));
      const viewportTop = viewport.getBoundingClientRect().top + 16;
      let currentSection = sections[0];

      for (const sectionId of sections) {
        const element = document.getElementById(sectionId);
        if (element) {
          const rect = element.getBoundingClientRect();
          if (rect.top <= viewportTop) currentSection = sectionId;
          else break;
        }
      }

      // A short final card may never reach the top marker; at the bottom of
      // the viewport it should still become the active navigation item.
      const isAtBottom = viewport.scrollTop + viewport.clientHeight >= viewport.scrollHeight - 2;
      if (isAtBottom && sections.length) currentSection = sections[sections.length - 1];
      if (currentSection) setActiveSection(currentSection);
    };

    handleScroll();
    viewport.addEventListener('scroll', handleScroll, { passive: true });
    return () => viewport.removeEventListener('scroll', handleScroll);
  }, [sidebarNavItems]);

  return (
    <AuthenticatedLayout
      breadcrumbs={[{ label: t('Settings') }]}
      pageTitle={t('Settings')}
    >
      <Head title={t('Settings')} />

      {/* Desktop Layout (>= 1280px)
       *
       * Split at xl, not lg. Tailwind breakpoints are viewport-based, but this
       * two-column split makes the *container* far narrower than the viewport:
       * at a 1024px viewport the content column is only ~460px
       * (1024 - 256 app sidebar - 32 page padding - 240 nav - 32 gap).
       * Child components still see a 1024px viewport, so `md:`/`lg:` rules fire
       * and they lay out for a wide screen (e.g. brand-settings puts its two
       * logo boxes side by side via md:grid-cols-2, needing ~500px). That
       * overflows the ~460px column and the ScrollArea's overflow-hidden clips
       * it - with only a vertical ScrollBar rendered, the cut-off content is
       * unreachable. At xl the column is ~720px, so the viewport breakpoints
       * the children assume are actually true.
       */}
      <div className="settings-page hidden xl:flex flex-col xl:flex-row gap-3">
        {/* Sidebar Navigation */}
        <div className="xl:w-64 flex-shrink-0">
          <div className="settings-nav-card sticky top-0 overflow-hidden rounded-xl border bg-card p-2">
            <ScrollArea
              className="h-[calc(100vh-8rem)]"
              dir={layoutDirection}
            >
              <div className="settings-nav space-y-1 pe-2">
                {visibleSections.map((item) => (
                  <Button
                    key={item.href}
                    variant="ghost"
                    className={cn('settings-nav-item w-full justify-start rounded-xl text-muted-foreground transition-all duration-200 hover:bg-primary/[0.06] hover:text-primary', {
                      'is-active bg-primary/10 font-semibold text-primary hover:bg-primary/10 hover:text-primary': activeSection === item.href.replace('#', ''),
                    })}
                    onClick={() => handleNavClick(item.href)}
                  >
                    <item.icon className="h-4 w-4 me-2 flex-shrink-0" />
                    <span className="truncate">{item.title}</span>
                  </Button>
                ))}
              </div>
            </ScrollArea>
          </div>
        </div>

        {/* Main Content */}
        <div className="settings-content flex-1 min-w-0">
          <ScrollArea ref={contentScrollAreaRef} className="h-[calc(100vh-8rem)]">
            <div className="pe-4">
              {visibleSections.map((item) => {
                const sectionId = item.href.replace('#', '');
                const Component = getSettingsComponent(item.component, activatedPackages);
                if (!Component) return null;

                return (
                  <section key={sectionId} id={sectionId} className="mb-8">
                    <Suspense fallback={<div className="p-4">Loading...</div>}>
                      <Component
                        userSettings={globalSettings}
                        auth={auth}
                        emailProviders={emailProviders}
                        cacheSize={cacheSize}
                        socialAuthSettings={socialAuthSettings}
                      />
                    </Suspense>
                  </section>
                );
              })}
            </div>
          </ScrollArea>
        </div>
      </div>

      {/* Mobile / Tablet / small-desktop Tab Layout (< 1280px)
       * Full-width content (~736px at a 1024px viewport), so components that
       * lay out for md:/lg: viewports actually have the room they assume. */}
      <div className="settings-page settings-content xl:hidden">
        <Tabs value={activeSection} onValueChange={setActiveSection} className="w-full">
          {/* Horizontal Scrollable Tabs */}
          {/* No -mx-4/px-4 full-bleed here: the negative margin pulled the scroller
              out to the viewport edges, so tabs were clipped flush against the screen
              instead of at the page gutter the content card below uses. Keeping it
              inside the normal padding gives a consistent gutter on both sides. */}
          <div className="settings-tabs overflow-x-auto mb-4 rounded-xl border bg-card p-1.5 shadow-sm">
            <TabsList className="w-max inline-flex gap-1 bg-transparent p-0">
              {visibleSections.map((item) => {
                const sectionId = item.href.replace('#', '');
                return (
                  <TabsTrigger
                    key={sectionId}
                    value={sectionId}
                    className={cn(
                      'flex items-center gap-2 px-3 py-2 rounded-lg text-sm font-medium transition-all whitespace-nowrap',
                      activeSection === sectionId
                        ? 'bg-primary/10 text-primary shadow-[inset_0_0_0_1px_hsl(var(--primary)/0.18)]'
                        : 'bg-transparent text-muted-foreground hover:bg-primary/[0.06] hover:text-primary'
                    )}
                  >
                    <item.icon className="h-4 w-4" />
                    <span>{item.title}</span>
                  </TabsTrigger>
                );
              })}
            </TabsList>
          </div>

          {/* Tab Content */}
          <div className="overflow-y-auto">
            {visibleSections.map((item) => {
              const sectionId = item.href.replace('#', '');
              const Component = getSettingsComponent(item.component, activatedPackages);
              if (!Component) return null;

              return (
                <TabsContent key={sectionId} value={sectionId} className="mt-0">
                  <Suspense fallback={<div className="p-4">Loading...</div>}>
                    <Component
                      userSettings={globalSettings}
                      auth={auth}
                      emailProviders={emailProviders}
                      cacheSize={cacheSize}
                    />
                  </Suspense>
                </TabsContent>
              );
            })}
          </div>
        </Tabs>
      </div>
    </AuthenticatedLayout>
  );
}
