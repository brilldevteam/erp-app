import { Head, usePage } from "@inertiajs/react";
import { PropsWithChildren } from "react";
import CookieConsent from "@/components/cookie-consent";
import { getImagePath } from "@/utils/helpers";

interface PublicLayoutProps {
    title?: string;
    description?: string;
    keywords?: string;
    image?: string;
    className?: string;
}

export default function PublicLayout({
    title,
    description,
    keywords,
    image,
    className = "min-h-screen bg-white",
    children,
}: PropsWithChildren<PublicLayoutProps>) {
    const pageProps = usePage().props as any;
    const { adminAllSetting } = pageProps;

    // Page-level values win, SEO settings from the super admin are the fallback
    const metaTitle = title || adminAllSetting?.metaTitle || adminAllSetting?.titleText;
    const metaDescription = description || adminAllSetting?.metaDescription;
    const metaKeywords = keywords || adminAllSetting?.metaKeywords;
    const metaImagePath = image || adminAllSetting?.metaImage;
    const metaImage = metaImagePath ? getImagePath(metaImagePath, pageProps) : null;
    const favicon = adminAllSetting?.favicon ? getImagePath(adminAllSetting.favicon, pageProps) : null;

    return (
        <>
            <Head title={metaTitle}>
                {favicon && <link rel="icon" type="image/x-icon" href={favicon} />}
                {metaKeywords && <meta name="keywords" content={metaKeywords} />}
                {metaDescription && <meta name="description" content={metaDescription} />}

                {/* Open Graph */}
                <meta property="og:type" content="website" />
                {metaTitle && <meta property="og:title" content={metaTitle} />}
                {metaDescription && <meta property="og:description" content={metaDescription} />}
                {metaImage && <meta property="og:image" content={metaImage} />}

                {/* Twitter */}
                <meta name="twitter:card" content={metaImage ? "summary_large_image" : "summary"} />
                {metaTitle && <meta name="twitter:title" content={metaTitle} />}
                {metaDescription && <meta name="twitter:description" content={metaDescription} />}
                {metaImage && <meta name="twitter:image" content={metaImage} />}
            </Head>
            <div className={className}>
                {children}
                <CookieConsent settings={adminAllSetting || {}} />
            </div>
        </>
    );
}
