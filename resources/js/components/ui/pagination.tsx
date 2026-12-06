import { ChevronLeft, ChevronRight, MoreHorizontal } from "lucide-react";
import { Button } from "@/components/ui/button";
import { router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';

interface PaginationProps {
  data: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number;
    to: number;
  };
  routeName?: string;
  filters?: Record<string, any>;
  onPageChange?: (page: number) => void;
}

// Page numbers: quiet squares, the current page filled with the theme color
const pageClass = "h-8 min-w-8 rounded-lg border-0 px-2 text-sm font-medium tabular-nums shadow-none";
const idleClass = `${pageClass} bg-transparent text-muted-foreground hover:bg-muted hover:text-foreground`;
const currentClass = `${pageClass} bg-primary text-primary-foreground shadow-sm hover:bg-primary`;

export function Pagination({ data, routeName, filters = {}, onPageChange }: PaginationProps) {
  const { t } = useTranslation();
  const { current_page, last_page, per_page, total, from, to } = data;

  const goToPage = (page: number) => {
    if (onPageChange) {
      onPageChange(page);
    } else if (routeName) {
      router.get(route(routeName), { ...filters, page, per_page }, {
        preserveState: true,
        replace: true
      });
    }
  };

  const renderPageNumbers = () => {
    const pages = [];
    const showPages = 5;
    let startPage = Math.max(1, current_page - Math.floor(showPages / 2));
    let endPage = Math.min(last_page, startPage + showPages - 1);

    if (endPage - startPage + 1 < showPages) {
      startPage = Math.max(1, endPage - showPages + 1);
    }

    if (startPage > 1) {
      pages.push(
        <Button key={1} variant="ghost" size="sm" className={idleClass} onClick={() => goToPage(1)}>
          1
        </Button>
      );
      if (startPage > 2) {
        pages.push(<MoreHorizontal key="start-ellipsis" className="h-4 w-4 text-muted-foreground" />);
      }
    }

    for (let i = startPage; i <= endPage; i++) {
      pages.push(
        <Button
          key={i}
          variant={i === current_page ? "default" : "ghost"}
          size="sm"
          className={i === current_page ? currentClass : idleClass}
          aria-current={i === current_page ? 'page' : undefined}
          onClick={() => goToPage(i)}
        >
          {i}
        </Button>
      );
    }

    if (endPage < last_page) {
      if (endPage < last_page - 1) {
        pages.push(<MoreHorizontal key="end-ellipsis" className="h-4 w-4 text-muted-foreground" />);
      }
      pages.push(
        <Button key={last_page} variant="ghost" size="sm" className={idleClass} onClick={() => goToPage(last_page)}>
          {last_page}
        </Button>
      );
    }

    return pages;
  };

  return (
    <div data-slot="pagination" className="flex !flex-col sm:!flex-row items-center justify-between gap-3 px-2 py-3">
      <div className="text-xs sm:text-sm text-muted-foreground">
        {t('Showing')} <span className="font-semibold text-foreground tabular-nums">{from}</span> {t('to')}{' '}
        <span className="font-semibold text-foreground tabular-nums">{to}</span> {t('of')}{' '}
        <span className="font-semibold text-foreground tabular-nums">{total}</span> {t('results')}
      </div>
      <div className="flex items-center justify-center gap-1 flex-wrap rounded-xl border bg-background p-1 shadow-sm">
        <Button
          variant="outline"
          size="sm"
          onClick={() => goToPage(current_page - 1)}
          disabled={current_page === 1}
          className="h-8 rounded-lg border-0 px-2 sm:px-3 shadow-none hover:bg-muted"
        >
          <ChevronLeft className="h-4 w-4 rtl:rotate-180" />
          <span className="hidden sm:inline ms-1">{t('Previous')}</span>
        </Button>
        <div className="flex items-center gap-1 flex-wrap justify-center">
          {renderPageNumbers()}
        </div>
        <Button
          variant="outline"
          size="sm"
          onClick={() => goToPage(current_page + 1)}
          disabled={current_page === last_page}
          className="h-8 rounded-lg border-0 px-2 sm:px-3 shadow-none hover:bg-muted"
        >
          <span className="hidden sm:inline me-1">{t('Next')}</span>
          <ChevronRight className="h-4 w-4 rtl:rotate-180" />
        </Button>
      </div>
    </div>
  );
}