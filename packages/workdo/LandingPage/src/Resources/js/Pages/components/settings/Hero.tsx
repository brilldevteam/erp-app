import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Layout } from 'lucide-react';
import { youtubeId } from '../Header';
import { useEffect, useId, useRef, useState } from 'react';
import { getImagePath } from '@/utils/helpers';
import InputError from '@/components/ui/input-error';

// Picks a hero image from the computer and uploads it right away (into media/landing_page/hero); the returned path is kept as the image
function ImageFile({ label, value, fallbackValue, onChange }: { label: string; value?: string; fallbackValue?: string; onChange: (path: string) => void }) {
    const { t } = useTranslation();
    const id = useId();
    const inputRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState('');
    const [previewFailed, setPreviewFailed] = useState(false);
    const previewPath = value || fallbackValue || '';
    const previewUrl = previewPath ? getImagePath(previewPath) : '';
    useEffect(() => setPreviewFailed(false), [previewUrl]);

    // a rejected file is cleared from the input so it does not look chosen
    const fail = (message: string) => {
        setError(message);
        if (inputRef.current) inputRef.current.value = '';
    };

    const upload = async (file?: File) => {
        if (!file) return;
        const body = new FormData();
        body.append('image', file);
        body.append('folder', 'hero');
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
            {previewUrl && (
                <div className="mt-2">
                    {previewFailed
                        ? <p className="text-xs text-destructive">{t('Unable to load image preview. Please select another image.')}</p>
                        : <img src={previewUrl} alt={label} onError={() => setPreviewFailed(true)} className="max-h-20 max-w-full rounded border object-contain sm:max-w-xs" />}
                </div>
            )}
            <InputError message={error} />
        </div>
    );
}

interface HeroProps {
    data: any;
    getSectionData: (key: string) => any;
    updateSectionData: (key: string, updates: any) => void;
    updateSectionVisibility: (sectionKey: string, visible: boolean) => void;
}

export default function Hero({ data, getSectionData, updateSectionData, updateSectionVisibility }: HeroProps) {
    const { t } = useTranslation();
    const galleryImages = (getSectionData('gallery').images || []).filter(Boolean);

    return (
        <div className="space-y-6">
            <Card>
                <CardHeader>
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            <div className="p-2 bg-orange-100 dark:bg-orange-950/40 rounded-lg">
                                <Layout className="h-5 w-5 text-orange-600 dark:text-orange-300" />
                            </div>
                            <div>
                                <CardTitle className="text-base">{t('Hero Content')}</CardTitle>
                                <p className="text-sm text-muted-foreground">{t('Main headline and supporting text')}</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Label className="text-sm">{t('Enable Section')}</Label>
                            <Switch
                                checked={data.config_sections?.section_visibility?.hero !== false}
                                onCheckedChange={(checked) => updateSectionVisibility('hero', checked)}
                            />
                        </div>
                    </div>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <Label>{t('Hero Variant')}</Label>
                            <Select
                                value={getSectionData('hero').variant}
                                onValueChange={(value) => updateSectionData('hero', { variant: value })}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('Select Hero Style')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="hero1">{t('Centered Showcase')}</SelectItem>
                                    <SelectItem value="hero2">{t('Image Right Split')}</SelectItem>
                                    <SelectItem value="hero5">{t('Image Left Split')}</SelectItem>
                                    <SelectItem value="hero3">{t('Background Image')}</SelectItem>
                                    <SelectItem value="hero4">{t('Minimal')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label>{t('Hero Title')}</Label>
                            <Input
                                value={getSectionData('hero').title || ''}
                                onChange={(e) => updateSectionData('hero', { title: e.target.value, highlight_text: '' })}
                                placeholder={t('Your main headline')}
                            />
                            <p className="mt-1 text-xs text-muted-foreground">
                                {t('Wrap text in *stars* to highlight it, e.g. Transform Your Business with *wazely.io*.')}
                            </p>
                        </div>
                    </div>
                    <div>
                        <Label>{t('Hero Subtitle')}</Label>
                        <Textarea
                            value={getSectionData('hero').subtitle || ''}
                            onChange={(e) => updateSectionData('hero', { subtitle: e.target.value })}
                            placeholder={t('Supporting text for your headline')}
                            rows={3}
                        />
                    </div>
                    <div className="grid grid-cols-1 gap-4">
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label>{t('Primary Button Text')}</Label>
                                <Input
                                    value={getSectionData('hero').primary_button_text || ''}
                                    onChange={(e) => updateSectionData('hero', { primary_button_text: e.target.value })}
                                    placeholder={t('Start Free Trial')}
                                />
                            </div>
                            <div>
                                <Label>{t('Primary Button Link')}</Label>
                                <Input
                                    value={getSectionData('hero').primary_button_link || ''}
                                    onChange={(e) => updateSectionData('hero', { primary_button_link: e.target.value })}
                                    placeholder={t('Enter button link URL')}
                                />
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label>{t('Secondary Button Text')}</Label>
                                <Input
                                    value={getSectionData('hero').secondary_button_text || ''}
                                    onChange={(e) => updateSectionData('hero', { secondary_button_text: e.target.value })}
                                    placeholder={t('Login')}
                                />
                            </div>
                            <div>
                                <Label>{t('Secondary Button Link')}</Label>
                                <Input
                                    value={getSectionData('hero').secondary_button_link || ''}
                                    onChange={(e) => updateSectionData('hero', { secondary_button_link: e.target.value })}
                                    placeholder={t('Enter button link URL')}
                                />
                            </div>
                        </div>
                    </div>
                    <div className="grid grid-cols-1 gap-4">
                        <div>
                            <ImageFile label={t('Hero Image')} value={getSectionData('hero').image} onChange={(path) => updateSectionData('hero', { image: path })} />
                        </div>
                        {/* the two tilted windows on either side of the hero image (desktop only) */}
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <ImageFile label={t('Left Side Image')} value={getSectionData('hero').left_image} fallbackValue={galleryImages[0]} onChange={(path) => updateSectionData('hero', { left_image: path })} />
                            </div>
                            <div>
                                <ImageFile label={t('Right Side Image')} value={getSectionData('hero').right_image} fallbackValue={galleryImages[1]} onChange={(path) => updateSectionData('hero', { right_image: path })} />
                            </div>
                        </div>
                        <div>
                            <Label htmlFor="hero-video-url">{t('YouTube Video Link')} <span className="font-normal text-muted-foreground">({t('optional')})</span></Label>
                            <Input
                                id="hero-video-url"
                                value={getSectionData('hero').video_url || ''}
                                onChange={(e) => updateSectionData('hero', { video_url: e.target.value })}
                                placeholder="https://www.youtube.com/watch?v=..."
                            />
                            {getSectionData('hero').video_url && !youtubeId(getSectionData('hero').video_url)
                                ? <p className="mt-1 text-xs text-destructive">{t('Please enter a valid YouTube video link.')}</p>
                                : <p className="mt-1 text-xs text-muted-foreground">{t('With a link, the hero image becomes the video cover with a play button that opens the video.')}</p>}
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
