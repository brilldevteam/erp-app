import { Search, X } from "lucide-react";
import { Input } from "./input";
import { Button } from "./button";
import { useRef } from "react";
import { useTranslation } from 'react-i18next';
import { router } from '@inertiajs/react';
import { cn } from "@/lib/utils";

// Shared look of the list toolbar controls (search, per page, filters)
export const toolbarControlClass = "h-10 rounded-xl border-input bg-background shadow-sm transition-[border-color,box-shadow] hover:border-primary/40 focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/15";

interface SearchInputProps {
  value: string;
  onChange: (value: string) => void;
  onSearch: () => void;
  placeholder?: string;
  className?: string;
}

export function SearchInput({ 
  value, 
  onChange, 
  onSearch,
  placeholder,
  className = "w-full"
}: SearchInputProps) {
  const { t } = useTranslation();

  // Term the list is currently filtered by (the page fills `value` from the URL on load)
  const appliedRef = useRef(value);

  const runSearch = () => {
    appliedRef.current = value;
    onSearch();
  };

  const handleKeyPress = (e: React.KeyboardEvent) => {
    if (e.key === 'Enter') {
      runSearch();
    }
  };

  // Drop the search term from the URL and reload the list with every record.
  // The page keeps the term under its own key (search, name, ...), so it is found by value.
  const clearSearch = () => {
    const applied = appliedRef.current;
    appliedRef.current = '';
    if (!applied) return;

    const params: Record<string, string> = {};
    let removed = false;
    new URLSearchParams(window.location.search).forEach((paramValue, key) => {
      if (!removed && paramValue === applied) {
        removed = true;
      } else if (key !== 'page') {
        // Back to the first page: the old page number may not exist in the full list
        params[key] = paramValue;
      }
    });

    router.get(window.location.pathname, params, {
      preserveState: true,
      replace: true
    });
  };

  const handleClear = () => {
    onChange('');
    clearSearch();
  };

  // Emptying the box by hand also brings every record back
  const handleChange = (next: string) => {
    onChange(next);
    if (next === '') clearSearch();
  };

  return (
    <div data-slot="search-input" className="flex items-center gap-2 w-full sm:w-auto">
      <div className="relative w-full sm:w-auto">
        <Input
          type="text"
          // Searches on Enter; shows a "Search" key on mobile keyboards
          enterKeyHint="search"
          placeholder={placeholder || t('Search...')}
          value={value}
          onChange={(e) => handleChange(e.target.value)}
          onKeyDown={handleKeyPress}
          // "!" beats rtl.css's padding rule for inputs inside .relative, which would put the text under the buttons
          className={cn(toolbarControlClass, "!ps-3", value ? "!pe-[4.25rem]" : "!pe-10", className)}
        />
        {/* Clear and search buttons at the end of the box; search also runs on Enter */}
        <div className="absolute end-1.5 top-1/2 flex -translate-y-1/2 items-center gap-0.5">
          {value && (
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={handleClear}
              className="h-7 w-7 rounded-lg p-0 text-muted-foreground hover:bg-muted hover:text-foreground"
              aria-label={t('Clear')}
              title={t('Clear')}
            >
              <X className="h-4 w-4" />
            </Button>
          )}
          <Button
            type="button"
            variant="ghost"
            size="sm"
            onClick={runSearch}
            className="h-7 w-7 rounded-lg bg-primary/10 p-0 text-primary hover:bg-primary hover:text-primary-foreground"
            aria-label={t('Search')}
            title={t('Search')}
          >
            <Search className="h-4 w-4" />
          </Button>
        </div>
      </div>
    </div>
  );
}