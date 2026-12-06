export const getStatusBadgeClasses = (status: string) => {
    const colors = {
        draft: 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200',
        approved: 'bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200',
        completed: 'bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200',
        cancelled: 'bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200'
    };
    return `px-2 py-1 rounded-full text-sm ${colors[status as keyof typeof colors]}`;
};