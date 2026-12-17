/** One line of the list, as the server sends it. */
export interface AuditRow {
    id: number;
    at: string;
    user: string;
    acting: string | null;
    type: string;
    number: string | null;
    action: string;
    action_key: string;
    source: string;
    restricted: boolean;
}

const GREEN = ['created', 'approved', 'posted', 'imported', 'set_up', 'accepted', 'completed', 'paid', 'activated'];
const RED = ['deleted', 'rejected', 'cancelled', 'voided', 'reversed', 'failed', 'payslip_deleted', 'stock_deleted', 'undone', 'conversion_undone'];

export function ActionBadge({ action, label }: { action: string; label: string }) {
    let color = 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300';
    if (GREEN.includes(action)) color = 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300';
    if (RED.includes(action)) color = 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300';

    return <span className={`inline-block rounded-full px-2 py-1 text-xs font-medium whitespace-nowrap ${color}`}>{label}</span>;
}
