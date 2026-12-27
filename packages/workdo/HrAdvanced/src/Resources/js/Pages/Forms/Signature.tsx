import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Trash2, Upload } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Section } from '../../Components/leave-kit';
import { DrawPad, Segmented } from '../../Components/form-kit';
import { Stamp } from '../../Components/approval-kit';

interface Props {
    signature: { has_signature: boolean; image_url: string | null; updated_at: string | null };
    limits: { max_kb: number; max_width: number; max_height: number };
    [key: string]: unknown;
}

export default function Signature() {
    const { t } = useTranslation();
    const { signature, limits } = usePage<Props>().props;
    const [mode, setMode] = useState<'draw' | 'upload'>('draw');
    const [drawn, setDrawn] = useState<string | null>(null);
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [padKey, setPadKey] = useState(0);
    useFlashMessages();

    useEffect(() => {
        if (!file) { setPreview(null); return; }
        const url = URL.createObjectURL(file);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [file]);

    const pick = (f: File | null) => {
        setErrors({});
        if (f && !['image/png', 'image/jpeg'].includes(f.type)) { setProblem(t('Choose a PNG or JPG image.')); setFile(null); return; }
        if (f && f.size > limits.max_kb * 1024) { setProblem(t('The image is larger than the allowed size.')); setFile(null); return; }
        setProblem(null);
        setFile(f);
    };

    const ready = mode === 'draw' ? Boolean(drawn) : Boolean(file);
    const save = () => {
        if (!ready) return;
        setBusy(true);
        setErrors({});
        const done = {
            preserveScroll: true,
            onSuccess: () => { setDrawn(null); setFile(null); setPadKey(k => k + 1); },
            onError: (errs: Record<string, string>) => setErrors(errs),
            onFinish: () => setBusy(false),
        };
        if (mode === 'draw') router.post(route('hra.forms.signature.save'), { signature_data: drawn }, done);
        else router.post(route('hra.forms.signature.save'), { image: file }, { ...done, forceFormData: true });
    };

    const remove = () => {
        setConfirmDelete(false);
        router.delete(route('hra.forms.signature.destroy'), { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Forms'), url: route('hra.forms.index') }, { label: t('My signature') }]}
            pageTitle={t('My signature')}
        >
            <Head title={t('My signature')} />
            <div className="mx-auto grid max-w-[1600px] gap-5 pb-8 lg:grid-cols-[repeat(2,minmax(0,1fr))]">
                <Section title={t('Saved signature')}>
                    {signature.has_signature && signature.image_url ? (
                        <div className="space-y-3">
                            <div className="flex h-36 items-center justify-center rounded-xl border bg-white p-3">
                                <img src={`${signature.image_url}?v=${encodeURIComponent(signature.updated_at ?? '')}`} alt={t('Your saved signature')} className="max-h-full max-w-full object-contain" />
                            </div>
                            <p className="text-xs text-muted-foreground">{t('Saved')}: <Stamp value={signature.updated_at} /></p>
                            <p className="text-sm text-muted-foreground">{t('It is used when you approve with one tap. Forms you already signed keep their own copy.')}</p>
                            <Button type="button" variant="outline" className="h-11 text-destructive hover:text-destructive" onClick={() => setConfirmDelete(true)}><Trash2 className="me-2 h-4 w-4" />{t('Remove signature')}</Button>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('You have not saved a signature yet. Add one to approve forms with one tap.')}</p>
                    )}
                </Section>

                <Section title={signature.has_signature ? t('Replace signature') : t('Add a signature')}>
                    <div className="space-y-4">
                        <Segmented ariaLabel={t('Signature method')} value={mode} options={[['draw', t('Draw')], ['upload', t('Upload an image')]]} onChange={v => v && setMode(v as 'draw' | 'upload')} />
                        {mode === 'draw' ? (
                            <DrawPad key={padKey} onChange={setDrawn} />
                        ) : (
                            <div className="space-y-2">
                                <Label htmlFor="sig-file">{t('Signature image')}</Label>
                                <Input id="sig-file" type="file" className="h-11" accept="image/png,image/jpeg" onChange={e => pick(e.target.files?.[0] ?? null)} />
                                <p className="text-xs text-muted-foreground">{t('PNG or JPG, :size KB at most.').replace(':size', String(limits.max_kb))}</p>
                                {preview && <div className="flex h-28 items-center justify-center rounded-xl border bg-white p-2"><img src={preview} alt={t('Preview')} className="max-h-full max-w-full object-contain" /></div>}
                            </div>
                        )}
                        <InputError message={problem ?? errors.signature_data ?? errors.image} />
                        <Button type="button" className="h-11" disabled={!ready || busy} onClick={save}><Upload className="me-2 h-4 w-4" />{busy ? t('Saving...') : t('Save signature')}</Button>
                    </div>
                </Section>
            </div>

            <ConfirmationDialog
                open={confirmDelete}
                onOpenChange={setConfirmDelete}
                title={t('Remove your signature?')}
                message={t('You will need to draw your signature each time until you save a new one.')}
                confirmText={t('Remove')}
                variant="destructive"
                onConfirm={remove}
            />
        </AuthenticatedLayout>
    );
}
