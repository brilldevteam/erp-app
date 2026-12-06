import { Button } from "@/components/ui/button";
import { Filter, ChevronDown } from "lucide-react";
import { useTranslation } from 'react-i18next';
import { toolbarControlClass } from '@/components/ui/search-input';
import { cn } from '@/lib/utils';

interface FilterButtonProps {
    showFilters: boolean;
    onToggle: () => void;
    icon?: React.ComponentType<{ className?: string }>;
    label?: string;
    className?: string;
}

export function FilterButton({ 
    showFilters, 
    onToggle, 
    icon: Icon = Filter,
    label,
    className = ""
}: FilterButtonProps) {
    const { t } = useTranslation();
    return (
        <Button
            variant="outline"
            onClick={onToggle}
            aria-expanded={showFilters}
            className={cn(
                toolbarControlClass,
                "flex items-center gap-2 px-3.5 font-medium",
                // Open: tinted so it reads as pressed
                showFilters && "border-primary bg-primary/5 text-primary hover:bg-primary/10 hover:text-primary",
                className
            )}
        >
            <Icon className="h-4 w-4" />
            {label || t('Filters')}
            <ChevronDown className={`h-4 w-4 transition-transform ${showFilters ? 'rotate-180' : ''}`} />
        </Button>
    );
}