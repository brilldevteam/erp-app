import Gallery from '../components/Gallery';

interface ScreenshotsProps {
    settings?: any;
    landing?: any;
    title?: string;
    subtitle?: string;
    screenshots?: string[];
}

const DEFAULT_IMAGES = [1, 2, 3, 4, 5, 6].map((n) => `/packages/workdo/LandingPage/src/marketplace/image${n}.png`);

// Same screenshots block as the home page (6 per page, auto-rotating, dots, lightbox): the marketplace content is handed to the
// home Gallery, and the landing page colours / font come from `landing`
export default function Screenshots({ settings, landing, title, subtitle, screenshots }: ScreenshotsProps) {
    const data = settings?.config_sections?.sections?.screenshots || {};
    const images: string[] = screenshots?.filter((i) => i) || data.images?.filter((i: string) => i) || DEFAULT_IMAGES;
    const selectedVariant = ['screenshots2', 'screenshots3', 'screenshots4', 'screenshots5'].includes(data.variant) ? data.variant : 'screenshots1';
    const galleryVariant = ({ screenshots1: 'gallery2', screenshots2: 'gallery6', screenshots3: 'gallery1', screenshots4: 'gallery5', screenshots5: 'gallery4' } as Record<string, string>)[selectedVariant];
    const galleryScope = {
        ...landing,
        config_sections: {
            ...landing?.config_sections,
            sections: {
                ...landing?.config_sections?.sections,
                gallery: { title: title || data.title || 'Screenshots', subtitle: subtitle || data.subtitle || 'Explore our premium packages in action', images, variant: galleryVariant },
            },
        },
    };
    return <div className="pt-8 md:pt-10"><Gallery settings={galleryScope} /></div>;
}
