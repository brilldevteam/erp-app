export const getStatusBadgeClasses = (status: string) => {
    const colors = {
        draft: 'bg-gray-100 text-gray-800 dark:bg-white/10 dark:text-gray-300',
        sent: 'bg-blue-100 text-blue-800 dark:bg-blue-950/40 dark:text-blue-300',
        accepted: 'bg-green-100 text-green-800 dark:bg-green-950/40 dark:text-green-300',
        rejected: 'bg-red-100 text-red-800 dark:bg-red-950/40 dark:text-red-300',
        expired: 'bg-orange-100 text-orange-800 dark:bg-orange-950/40 dark:text-orange-300',
        partial:  'bg-yellow-100 text-yellow-800 dark:bg-yellow-950/40 dark:text-yellow-300',
        paid:  'bg-green-100 text-green-800 dark:bg-green-950/40 dark:text-green-300',
        converted:  'bg-purple-100 text-purple-800 dark:bg-purple-950/40 dark:text-purple-300',
        
    };
    return `px-2 py-1 rounded-full text-xs font-medium ${colors[status as keyof typeof colors]}`;
};

/** Past its due date while money is still expected. The same rule as the Overdue card. */
export const isRetainerOverdue = (retainer: { due_date: string; status: string }): boolean => {
    const now = new Date();
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    return retainer.due_date.slice(0, 10) < today && ['sent', 'accepted', 'partial'].includes(retainer.status);
};
