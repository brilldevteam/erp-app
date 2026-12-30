import {
    ArrowLeftRight, Award, Banknote, BarChart3, Bell, BookOpen, Bot, Boxes, Briefcase, Building2, CalendarCheck, CalendarClock, CalendarDays,
    CalendarOff, ClipboardList, Clock, Coins, Contact, CreditCard, Database, DoorOpen, FileCheck, FileSignature, FileStack, FileText, Filter,
    Flag, FolderKanban, Gauge, GitBranch, Handshake, HandCoins, Hourglass, Image, Inbox, KeyRound, Landmark, LayoutDashboard, LifeBuoy, ListChecks,
    ListTree, Megaphone, MessageCircle, MessageSquareWarning, NotebookPen, Package, PartyPopper, Percent, PiggyBank, Plug, Receipt, ReceiptText,
    ScanBarcode, Settings, ShieldCheck, ShoppingCart, Store, Tags, Target, Timer, TrendingUp, TriangleAlert, Truck, Undo2, UserCheck, UserX,
    Users, UtensilsCrossed, Video, Wallet, Warehouse, Workflow, Wrench, Zap,
    type LucideIcon,
} from 'lucide-react';

/*
 * Icons for the pages and sections of the workspace sidebar. The classic menu only has icons on its top level, so the
 * pages are matched by URL here, the same way module-rules.json matches them to an app. Longest prefix wins.
 */

const PAGE_ICONS: [prefix: string, icon: LucideIcon][] = [
    // Sales
    ['/sales-dashboard', LayoutDashboard],
    ['/sales-proposals', FileSignature],
    ['/quotations', FileText],
    ['/sales-invoices', Receipt],
    ['/sales-returns', Undo2],
    ['/account/credit-notes', ReceiptText],
    ['/account/customers', Users],
    ['/quotation-salespersons', UserCheck],
    ['/account/customer-payments', HandCoins],
    ['/retainer-payments', HandCoins],
    ['/retainers', Wallet],
    ['/contract-templates', FileStack],
    ['/contract', Handshake],
    // Purchases
    ['/purchases-dashboard', LayoutDashboard],
    ['/purchase-orders', ClipboardList],
    ['/purchase-invoices', ReceiptText],
    ['/purchase-returns', Undo2],
    ['/account/debit-notes', ReceiptText],
    ['/account/vendors', Truck],
    ['/account/vendor-payments', Banknote],
    ['/account/expenses', Wallet],
    // Inventory
    ['/product-service/dashboard', LayoutDashboard],
    ['/product-service/products', Package],
    ['/product-service/services', Wrench],
    ['/product-service/recipes', UtensilsCrossed],
    ['/product-service/stock', Boxes],
    ['/product-service', Tags],
    ['/warehouses', Warehouse],
    ['/transfers', ArrowLeftRight],
    // POS
    ['/pos/create', Store],
    ['/pos/orders', ClipboardList],
    ['/pos/barcode', ScanBarcode],
    ['/pos/reports', BarChart3],
    ['/pos', Store],
    // Accounting
    ['/account/bank-accounts', Landmark],
    ['/account/bank-transactions', ArrowLeftRight],
    ['/account/bank-transfers', ArrowLeftRight],
    ['/account/chart-of-accounts', ListTree],
    ['/account/revenues', TrendingUp],
    ['/account/journal-entries', NotebookPen],
    ['/account/account-types', Tags],
    ['/account/reports', BarChart3],
    ['/double-entry', BookOpen],
    ['/petty-cash-management', Coins],
    ['/budget-planner', PiggyBank],
    ['/assets', Building2],
    ['/smart-analytics', BarChart3],
    ['/smart-reports', BarChart3],
    ['/account', BookOpen],
    // HR
    ['/hrm/employees', Users],
    ['/hrm/documents', FileText],
    ['/hrm/acknowledgments', FileCheck],
    ['/hrm/shifts', Clock],
    ['/hrm/attendances', CalendarCheck],
    ['/hrm/leave-types', CalendarOff],
    ['/hrm/leave-applications', CalendarOff],
    ['/hrm/leave-balance', Hourglass],
    ['/hrm/set-salary', Banknote],
    ['/hrm/payrolls', Wallet],
    ['/hrm/announcements', Megaphone],
    ['/notice-board', ClipboardList],
    ['/suggestion-box', Inbox],
    ['/hrm/events', PartyPopper],
    ['/hrm/holidays', CalendarDays],
    ['/hrm/awards', Award],
    ['/hrm/promotions', TrendingUp],
    ['/hrm/employee-transfers', ArrowLeftRight],
    ['/hrm/warnings', TriangleAlert],
    ['/hrm/complaints', MessageSquareWarning],
    ['/hrm/resignations', DoorOpen],
    ['/hrm/terminations', UserX],
    ['/hrm/branches', GitBranch],
    ['/hrm', Users],
    // CRM
    ['/crm/leads', Contact],
    ['/crm/deals', Handshake],
    ['/crm/reports', BarChart3],
    ['/crm/pipelines', Filter],
    ['/crm', Target],
    // Projects
    ['/project/contractors', Briefcase],
    ['/project/report', BarChart3],
    ['/project/task-stages', ListChecks],
    ['/project', FolderKanban],
    ['/timesheet', Timer],
    ['/goal', Flag],
    ['/video-production', Video],
    // Appointments, Helpdesk
    ['/appointment/settings', Settings],
    ['/appointment', CalendarClock],
    ['/helpdesk-tickets', LifeBuoy],
    ['/helpdesk-ticket', LifeBuoy],
    // Admin and tools
    ['/users', Users],
    ['/roles', ShieldCheck],
    ['/zoho-migrations', Database],
    ['/document-templates', FileStack],
    ['/media-library', Image],
    ['/workflow', Workflow],
    ['/plans', Zap],
    ['/bank-transfer', Landmark],
    ['/orders', CreditCard],
    ['/settings', Settings],
    ['/messenger', MessageCircle],
    ['/ai-agent', Bot],
    ['/notifications', Bell],
    ['/permissions', KeyRound],
    ['/integrations', Plug],
    ['/tax', Percent],
];

const SORTED = [...PAGE_ICONS].sort((a, b) => b[0].length - a[0].length);

const SECTION_ICONS: Record<string, LucideIcon> = {
    Documents: FileText,
    'Customers and money': Users,
    Agreements: Handshake,
    Buying: ShoppingCart,
    'Vendors and money': Truck,
    Items: Package,
    Stock: Boxes,
    Setup: Settings,
    Sell: Store,
    Reports: BarChart3,
    Banking: Landmark,
    Bank: Landmark,
    'Month and year end': CalendarCheck,
    'Loans and group': HandCoins,
    'Financial statements': ReceiptText,
    'Accounting reports': BarChart3,
    Spending: Wallet,
    Planning: CalendarClock,
    'Payroll accounting': Banknote,
    Ledger: BookOpen,
    'Petty cash': Coins,
    Budget: PiggyBank,
    Assets: Building2,
    People: Users,
    'Time and pay': Clock,
    Company: Building2,
    'Employee actions': Award,
    Pipeline: Filter,
    Work: FolderKanban,
    Goals: Flag,
    Production: Video,
    Bookings: CalendarClock,
    Support: LifeBuoy,
    'People and access': ShieldCheck,
    'Data and documents': Database,
    Automation: Workflow,
    'Subscription and settings': CreditCard,
    Tools: Wrench,
    More: Gauge,
};

const matches = (path: string, prefix: string) => path === prefix || path.startsWith(prefix + '/');

/** The icon for a page, from its URL. Pages nobody has mapped yet get a plain document icon. */
export function pageIcon(path: string): LucideIcon {
    return SORTED.find(([prefix]) => matches(path, prefix))?.[1] ?? FileText;
}

/** The icon for a section heading, by its (untranslated) name. */
export function sectionIcon(label: string): LucideIcon {
    return SECTION_ICONS[label] ?? FileText;
}
