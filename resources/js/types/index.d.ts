import { LucideIcon } from 'lucide-react';

export interface User {
    id: number;
    name: string;
    email: string;
    type: string;
    email_verified_at?: string;
    lang?: string;
    permissions?: string[];
    security_version?: number;
}

export interface NavItem {
    title: string;
    href?: string;
    icon?: LucideIcon;
    permission?: string;
    anyPermission?: string[];
    roles?: string[];
    excludeRoles?: string[];
    children?: NavItem[];
    isActive?: boolean;
    parent?: string;
    name?: string;
    order?: number;
    // Package that must be active for the company before this item shows (e.g. 'Hrm').
    module?: string;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
        permissions?: string[];
        roles?: string[];
        impersonating?: boolean;
    };
};
