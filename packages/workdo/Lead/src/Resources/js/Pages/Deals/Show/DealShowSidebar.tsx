import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { ScrollArea } from "@/components/ui/scroll-area";
import { cn } from '@/lib/utils';
import { Info, CheckSquare, Users, Package, Database, File, Phone, Activity, UserCheck } from "lucide-react";

interface SidebarItem {
    key: string;
    label: string;
    icon: React.ComponentType<{ className?: string }>;
    permission: string;
}

interface DealShowSidebarProps {
    activeItem?: string;
    onSectionChange?: (section: string) => void;
}

export default function DealShowSidebar({ activeItem, onSectionChange }: DealShowSidebarProps) {
    const { t } = useTranslation();
    const { auth } = usePage().props as any;

    const sidebarItems: SidebarItem[] = [
        {
            key: 'general',
            label: t('General'),
            icon: Info,
            permission: 'view-deals'
        },
        {
            key: 'tasks',
            label: t('Tasks'),
            icon: CheckSquare,
            permission: 'manage-deal-tasks'
        },
        {
            key: 'users',
            label: t('Users'),
            icon: Users,
            permission: 'manage-deal-users'
        },
        {
            key: 'products',
            label: t('Products'),
            icon: Package,
            permission: 'manage-deal-products'
        },
        {
            key: 'sources',
            label: t('Sources'),
            icon: Database,
            permission: 'manage-deal-sources'
        },
        {
            key: 'files',
            label: t('Files'),
            icon: File,
            permission: 'manage-deal-files'
        },
        {
            key: 'calls',
            label: t('Calls'),
            icon: Phone,
            permission: 'manage-deal-calls'
        },
        {
            key: 'clients',
            label: t('Clients'),
            icon: UserCheck,
            permission: 'manage-deal-clients'
        },
        {
            key: 'activity',
            label: t('Activity'),
            icon: Activity,
            permission: 'manage-deal-activity'
        }
    ];

    const filteredItems = sidebarItems.filter(item =>
        auth.user?.permissions?.includes(item.permission)
    );

    return (
        <div className="sticky top-4 z-10 md:z-auto">
            {/* Mobile / Tablet Horizontal Scrollable Tabs */}
            <div className="md:hidden bg-background/95 backdrop-blur supports-[backdrop-filter]:bg-background/60 p-1 rounded-lg border border-border overflow-x-auto scrollbar-none">
                <div className="flex items-center gap-1 min-w-max">
                    {filteredItems.map((item) => {
                        const Icon = item.icon;
                        const isActive = activeItem === item.key;

                        return (
                            <Button
                                key={item.key}
                                variant="ghost"
                                size="sm"
                                className={cn('flex-shrink-0 text-xs sm:text-sm h-8 px-2.5 sm:px-3', {
                                    'bg-muted font-semibold text-foreground shadow-sm': isActive,
                                })}
                                onClick={() => onSectionChange?.(item.key)}
                            >
                                <Icon className="h-3.5 w-3.5 sm:h-4 sm:w-4 me-1.5 flex-shrink-0" />
                                {item.label}
                            </Button>
                        );
                    })}
                </div>
            </div>

            {/* Desktop Vertical Sidebar */}
            <div className="hidden md:block">
                <ScrollArea className="h-[calc(100vh-8rem)]">
                    <div className="pe-4 space-y-1">
                        {filteredItems.map((item) => {
                            const Icon = item.icon;
                            const isActive = activeItem === item.key;

                            return (
                                <Button
                                    key={item.key}
                                    variant="ghost"
                                    className={cn('w-full justify-start text-start', {
                                        'bg-muted font-medium': isActive,
                                    })}
                                    onClick={() => {
                                        onSectionChange?.(item.key);
                                    }}
                                >
                                    <Icon className="h-4 w-4 me-2 flex-shrink-0" />
                                    {item.label}
                                </Button>
                            );
                        })}
                    </div>
                </ScrollArea>
            </div>
        </div>
    );
}