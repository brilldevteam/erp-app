import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { CostCentre } from './types';

interface CostCentreFormProps {
    costCentre?: CostCentre | null;
    onSuccess: () => void;
}

export default function CostCentreForm({ costCentre, onSuccess }: CostCentreFormProps) {
    const { t } = useTranslation();
    const editing = !!costCentre;
    const { data, setData, post, put, processing, errors } = useForm({
        code: costCentre?.code ?? '',
        name: costCentre?.name ?? '',
        description: costCentre?.description ?? '',
        is_active: costCentre?.is_active ?? true,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onSuccess() };
        if (editing && costCentre) {
            put(route('account.cost-centres.update', costCentre.id), options);
        } else {
            post(route('account.cost-centres.store'), options);
        }
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{editing ? t('Edit Cost Centre') : t('Create Cost Centre')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="code" required>{t('Code')}</Label>
                    <Input
                        id="code"
                        type="text"
                        value={data.code}
                        maxLength={20}
                        onChange={(e) => setData('code', e.target.value)}
                        placeholder={t('For example BR-DOHA')}
                        required
                    />
                    <InputError message={errors.code} />
                </div>

                <div>
                    <Label htmlFor="name" required>{t('Name')}</Label>
                    <Input
                        id="name"
                        type="text"
                        value={data.name}
                        maxLength={100}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder={t('For example Doha Branch')}
                        required
                    />
                    <InputError message={errors.name} />
                </div>

                <div>
                    <Label htmlFor="description">{t('Description')}</Label>
                    <Textarea
                        id="description"
                        value={data.description}
                        maxLength={1000}
                        onChange={(e) => setData('description', e.target.value)}
                        placeholder={t('Enter Description')}
                        rows={3}
                    />
                    <InputError message={errors.description} />
                </div>

                <div className="flex items-center gap-2">
                    <Switch
                        id="is_active"
                        checked={data.is_active}
                        onCheckedChange={(checked) => setData('is_active', !!checked)}
                    />
                    <Label htmlFor="is_active" className="cursor-pointer">{t('Is Active')}</Label>
                    <InputError message={errors.is_active} />
                </div>
                {!data.is_active && (
                    <p className="text-sm text-muted-foreground">
                        {t('An inactive cost centre cannot be chosen on new entries. Entries that already have it keep it.')}
                    </p>
                )}

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onSuccess}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {editing
                            ? (processing ? t('Updating...') : t('Update'))
                            : (processing ? t('Creating...') : t('Create'))}
                    </Button>
                </div>
            </form>
        </DialogContent>
    );
}
