export interface FinanceProject {
    id: number;
    code: string;
    name: string;
    description?: string | null;
    status: 'active' | 'closed';
    taskly_project_id?: number | null;
    taskly_name?: string | null;
}

export interface TasklyOption {
    id: number;
    name: string;
}
