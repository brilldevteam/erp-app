import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { FinanceProject, TasklyOption } from './types';

interface FinanceProjectFormProps {
    project?: FinanceProject | null;
    tasklyProjects: TasklyOption[];
    onSuccess: () => void;
}

export default function FinanceProjectForm({ project, tasklyProjects, onSuccess }: FinanceProjectFormProps) {
    const { t } = useTranslation();
    const editing = !!project;
    const { data, setData, post, put, processing, errors } = useForm({
        code: project?.code ?? '',
        name: project?.name ?? '',
        description: project?.description ?? '',
        status: project?.status ?? 'active',
        taskly_project_id: project?.taskly_project_id ? String(project.taskly_project_id) : '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onSuccess() };
        if (editing && project) {
            put(route('account.finance-projects.update', project.id), options);
        } else {
            post(route('account.finance-projects.store'), options);
        }
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{editing ? t('Edit Project') : t('Create Project')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="code" required>{t('Code')}</Label>
                    <Input id="code" type="text" value={data.code} maxLength={20}
                        onChange={(e) => setData('code', e.target.value)} placeholder={t('For example PRJ-001')} required />
                    <InputError message={errors.code} />
                </div>

                <div>
                    <Label htmlFor="name" required>{t('Name')}</Label>
                    <Input id="name" type="text" value={data.name} maxLength={120}
                        onChange={(e) => setData('name', e.target.value)} placeholder={t('For example West Bay Tower fit-out')} required />
                    <InputError message={errors.name} />
                </div>

                <div>
                    <Label htmlFor="description">{t('Description')}</Label>
                    <Textarea id="description" value={data.description} maxLength={1000} rows={3}
                        onChange={(e) => setData('description', e.target.value)} placeholder={t('Enter Description')} />
                    <InputError message={errors.description} />
                </div>

                {tasklyProjects.length > 0 && (
                    <div>
                        <Label htmlFor="taskly_project_id">{t('Taskly Project')}</Label>
                        <Select value={data.taskly_project_id || 'none'} onValueChange={(value) => setData('taskly_project_id', value === 'none' ? '' : value)}>
                            <SelectTrigger id="taskly_project_id"><SelectValue /></SelectTrigger>
                            <SelectContent searchable>
                                <SelectItem value="none">{t('Not linked')}</SelectItem>
                                {tasklyProjects.map((item) => <SelectItem key={item.id} value={String(item.id)}>{item.name}</SelectItem>)}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.taskly_project_id} />
                    </div>
                )}

                <div className="flex items-center gap-2">
                    <Switch id="status" checked={data.status === 'active'}
                        onCheckedChange={(checked) => setData('status', checked ? 'active' : 'closed')} />
                    <Label htmlFor="status" className="cursor-pointer">{t('Is Active')}</Label>
                    <InputError message={errors.status} />
                </div>
                {data.status === 'closed' && (
                    <p className="text-sm text-muted-foreground">
                        {t('A closed project cannot be chosen on new entries. Entries that already have it keep it.')}
                    </p>
                )}

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onSuccess}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>
                        {editing ? (processing ? t('Updating...') : t('Update')) : (processing ? t('Creating...') : t('Create'))}
                    </Button>
                </div>
            </form>
        </DialogContent>
    );
}
