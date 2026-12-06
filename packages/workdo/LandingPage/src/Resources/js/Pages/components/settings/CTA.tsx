import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Zap } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { getImagePath } from '@/utils/helpers';
import InputError from '@/components/ui/input-error';

// Picks the CTA image from the computer and uploads it right away (into media/landing_page/cta); the returned path is kept as the image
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
        body.append('folder', 'cta');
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
                accept=".png,.jpg,.jpeg,.webp"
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

interface CTAProps {
    data: any;
    getSectionData: (key: string) => any;
    updateSectionData: (key: string, updates: any) => void;
    updateSectionVisibility: (sectionKey: string, visible: boolean) => void;
}

export default function CTA({ data, getSectionData, updateSectionData, updateSectionVisibility }: CTAProps) {
    const { t } = useTranslation();

    return (
        <div className="space-y-6">
            <Card>
                <CardHeader>
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            <div className="p-2 bg-orange-100 dark:bg-orange-950/40 rounded-lg">
                                <Zap className="h-5 w-5 text-orange-600 dark:text-orange-300" />
                            </div>
                            <div>
                                <CardTitle className="text-base">{t('Call to Action')}</CardTitle>
                                <p className="text-sm text-muted-foreground">{t('Final conversion section')}</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Label className="text-sm">{t('Enable Section')}</Label>
                            <Switch
                                checked={data.config_sections?.section_visibility?.cta !== false}
                                onCheckedChange={(checked) => updateSectionVisibility('cta', checked)}
                            />
                        </div>
                    </div>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <Label>{t('CTA Variant')}</Label>
                            <Select
                                value={getSectionData('cta').variant || 'cta1'}
                                onValueChange={(value) => updateSectionData('cta', { variant: value })}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('Select CTA Style')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="cta1">{t('Banner')}</SelectItem>
                                    <SelectItem value="cta6">{t('Centered')}</SelectItem>
                                    <SelectItem value="cta2">{t('Split')}</SelectItem>
                                    <SelectItem value="cta3">{t('Card')}</SelectItem>
                                    <SelectItem value="cta4">{t('Gradient')}</SelectItem>
                                    <SelectItem value="cta5">{t('Minimal')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label>{t('Main Title')}</Label>
                            <Input
                                value={getSectionData('cta').title || ''}
                                onChange={(e) => updateSectionData('cta', { title: e.target.value })}
                                placeholder={t('Ready to Transform Your Business?')}
                            />
                        </div>
                    </div>
                    <div>
                        <Label>{t('Subtitle')}</Label>
                        <Textarea
                            value={getSectionData('cta').subtitle || ''}
                            onChange={(e) => updateSectionData('cta', { subtitle: e.target.value })}
                            placeholder={t('Join thousands of businesses already using wazely.io to streamline their operations.')}
                            rows={3}
                        />
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <Label>{t('Primary Button Text')}</Label>
                            <Input
                                value={getSectionData('cta').primary_button || ''}
                                onChange={(e) => updateSectionData('cta', { primary_button: e.target.value })}
                                placeholder={t('Start Free Trial')}
                            />
                        </div>
                        <div>
                            <Label>{t('Secondary Button Text')}</Label>
                            <Input
                                value={getSectionData('cta').secondary_button || ''}
                                onChange={(e) => updateSectionData('cta', { secondary_button: e.target.value })}
                                placeholder={t('Contact Sales')}
                            />
                        </div>
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <Label>{t('Primary Button Link')}</Label>
                            <Input
                                value={getSectionData('cta').primary_button_link || ''}
                                onChange={(e) => updateSectionData('cta', { primary_button_link: e.target.value })}
                                placeholder="https://example.com/signup"
                            />
                        </div>
                        <div>
                            <Label>{t('Secondary Button Link')}</Label>
                            <Input
                                value={getSectionData('cta').secondary_button_link || ''}
                                onChange={(e) => updateSectionData('cta', { secondary_button_link: e.target.value })}
                                placeholder="https://example.com/contact"
                            />
                        </div>
                    </div>
                    {getSectionData('cta').variant === 'cta2' && (
                        <ImageFile label={t('CTA Image (Split Layout)')} value={getSectionData('cta').image} onChange={(path) => updateSectionData('cta', { image: path })} />
                    )}
                </CardContent>
            </Card>
        </div>
    );
}