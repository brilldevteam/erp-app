import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Repeater } from '@/components/ui/repeater';
import { Building2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { getImagePath } from '@/utils/helpers';
import InputError from '@/components/ui/input-error';

interface ClientLogosProps {
    data: any;
    getSectionData: (key: string) => any;
    updateSectionData: (key: string, updates: any) => void;
    updateSectionVisibility: (sectionKey: string, visible: boolean) => void;
}

// Picks a logo from the computer and uploads it right away (into media/landing_page/client_logos); the returned path is kept as the image
function ImageFile({ label, value, onChange }: { label: string; value?: string; onChange: (path: string) => void }) {
    const { t } = useTranslation();
    const id = useId();
    const inputRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState('');

    // a rejected file is cleared from the input so it does not look chosen
    const fail = (message: string) => {
        setError(message);
        if (inputRef.current) inputRef.current.value = '';
    };

    const upload = async (file?: File) => {
        if (!file) return;
        const body = new FormData();
        body.append('image', file);
        body.append('folder', 'client_logos');
        setUploading(true);
        setError('');
        try {
            const res = await fetch(route('landing-page.image.upload'), {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
                body,
            });
            const json = await res.json();
            if (res.ok && json.path) onChange(json.path);
            else fail(json.errors?.image?.[0] || json.message || t('Upload failed'));
        } catch {
            fail(t('Upload failed'));
        } finally {
            setUploading(false);
        }
    };

    return (
        <div>
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                ref={inputRef}
                type="file"
                disabled={uploading}
                onChange={(e) => upload(e.target.files?.[0])}
                accept=".png,.jpg,.jpeg,.webp,.svg"
            />
            {uploading && <p className="mt-1 text-xs text-muted-foreground">{t('Uploading...')}</p>}
            {value && !uploading && (
                <div className="mt-2">
                    <img src={value.startsWith('http') ? value : getImagePath(value)} alt="Preview" className="max-w-xs max-h-20 object-contain border rounded" />
                </div>
            )}
            <InputError message={error} />
        </div>
    );
}

// "Trusted by" logos shown right under the hero. A logo without an image is shown as its name.
export default function ClientLogos({ data, getSectionData, updateSectionData, updateSectionVisibility }: ClientLogosProps) {
    const { t } = useTranslation();
    const section = getSectionData('client_logos');

    return (
        <div className="space-y-6">
            <Card>
                <CardHeader>
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            <div className="p-2 bg-amber-100 dark:bg-amber-500/15 rounded-lg">
                                <Building2 className="h-5 w-5 text-amber-600 dark:text-amber-400" />
                            </div>
                            <div>
                                <CardTitle className="text-base">{t('Client Logos')}</CardTitle>
                                <p className="text-sm text-muted-foreground">{t('Logos of companies that use your product, shown under the hero')}</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Label className="text-sm">{t('Enable Section')}</Label>
                            <Switch
                                checked={data.config_sections?.section_visibility?.client_logos !== false}
                                onCheckedChange={(checked) => updateSectionVisibility('client_logos', checked)}
                            />
                        </div>
                    </div>
                </CardHeader>
                <CardContent className="space-y-6">
                    <div>
                        <Label>{t('Section Title')}</Label>
                        <Input
                            value={section.title || ''}
                            onChange={(e) => updateSectionData('client_logos', { title: e.target.value })}
                            placeholder={t('Trusted by 10,000+ businesses worldwide')}
                        />
                    </div>
                    <div className="space-y-2">
                        <Label>{t('Logos')}</Label>
                        <p className="text-xs text-muted-foreground">{t('Up to 6 logos are shown in one row; with more they scroll in a loop.')}</p>
                        <Repeater
                            // name and logo sit side by side, so both are drawn here instead of as repeater fields
                            fields={[]}
                            renderCustomField={(item, _index, updateItem) => (
                                <div className="grid grid-cols-1 items-start gap-4 md:grid-cols-2">
                                    <div>
                                        <Label>{t('Company Name')}<span className="ms-1 text-red-500">*</span></Label>
                                        <Input
                                            value={item.name || ''}
                                            onChange={(e) => updateItem('name', e.target.value)}
                                            placeholder={t('Acme Corp')}
                                            required
                                        />
                                    </div>
                                    <ImageFile label={t('Logo')} value={item.image} onChange={(path) => updateItem('image', path)} />
                                </div>
                            )}
                            value={(section.logos || []).map((logo: any, index: number) => ({ id: `logo-${index}`, name: logo.name || '', image: logo.image || '' }))}
                            onChange={(items) => {
                                const logos = items.map(({ name, image }) => ({ name, image }));
                                updateSectionData('client_logos', { logos });
                            }}
                            addButtonText={t('Add Logo')}
                            deleteTooltipText={t('Delete Logo')}
                        />
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
