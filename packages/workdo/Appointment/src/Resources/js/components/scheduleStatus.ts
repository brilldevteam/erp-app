export const SCHEDULE_STATUS_HEX: Record<string, string> = {
    complete: '#22c55e',
    approved: '#3b82f6',
    pending: '#f59e0b',
    reject: '#ef4444',
    cancel: '#64748b',
};

export const SCHEDULE_STATUS_BG: Record<string, string> = {
    complete: '#f0fdf4',
    approved: '#eff6ff',
    pending: '#fffbeb',
    reject: '#fff5f5',
    cancel: '#f9fafb',
};

export const SCHEDULE_STATUS_BG_DARK: Record<string, string> = {
    complete: '#0f2d1a',
    approved: '#0f1e35',
    pending: '#231200',
    reject: '#200a0a',
    cancel: '#18202b',
};

export const SCHEDULE_STATUS_COLORS: Record<string, string> = {
    complete: 'bg-green-100 text-green-800',
    approved: 'bg-blue-100 text-blue-800',
    pending: 'bg-amber-100 text-amber-800',
    reject: 'bg-red-100 text-red-800',
    cancel: 'bg-gray-100 text-gray-700',
};

export const SCHEDULE_STATUS_CONFIG: Record<string, { label: string; cls: string }> = {
    complete: { label: 'Complete', cls: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' },
    approved: { label: 'Approved', cls: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300' },
    pending: { label: 'Pending', cls: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' },
    reject: { label: 'Rejected', cls: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
    cancel: { label: 'Cancelled', cls: 'bg-gray-100 text-gray-600 dark:bg-gray-900/40 dark:text-gray-300' },
};
