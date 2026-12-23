import type { ReactNode } from 'react';

/** Renders a date (or any digits-and-dashes value) left-to-right so it does not reverse in Arabic/RTL. Shows "-" when empty. */
export default function DateText({ value, fallback = '-', className }: { value?: string | null; fallback?: ReactNode; className?: string }) {
    if (!value) return <>{fallback}</>;
    return <bdi dir="ltr" className={className}>{value}</bdi>;
}

export { DateText };
