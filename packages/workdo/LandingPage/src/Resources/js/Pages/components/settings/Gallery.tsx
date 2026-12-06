import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Repeater } from '@/components/ui/repeater';
import { Image } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { getImagePath } from '@/utils/helpers';
import InputError from '@/components/ui/input-error';

// Picks a gallery image from the computer and uploads it right away (into media/landing_page/gallery); the returned path is kept as the image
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
        body.append('folder', 'gallery');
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

interface GalleryProps {
    data: any;
    getSectionData: (key: string) => any;
    updateSectionData: (key: string, updates: any) => void;
    updateSectionVisibility: (sectionKey: string, visible: boolean) => void;
}

export default function Gallery({ data, getSectionData, updateSectionData, updateSectionVisibility }: GalleryProps) {
    const { t } = useTranslation();

    return (
        <div className="space-y-6">
            <Card>
                <CardHeader>
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            <div className="p-2 bg-indigo-100 dark:bg-indigo-950/40 rounded-lg">
                                <Image className="h-5 w-5 text-indigo-600 dark:text-indigo-300" />
                            </div>
                            <div>
                                <CardTitle  className="text-base">{t('Image Gallery')}</CardTitle>
                                <p className="text-sm text-muted-foreground">{t('Product showcase slider')}</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Label className="text-sm">{t('Enable Section')}</Label>
                            <Switch
                                checked={data.config_sections?.section_visibility?.gallery !== false}
                                onCheckedChange={(checked) => updateSectionVisibility('gallery', checked)}
                            />
                        </div>
                    </div>
                </CardHeader>
                <CardContent className="space-y-6">
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <Label>{t('Gallery Variant')}</Label>
                            <Select
                                value={getSectionData('gallery').variant || 'gallery1'}
                                onValueChange={(value) => updateSectionData('gallery', { variant: value })}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('Select Gallery Style')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="gallery1">{t('Slider')}</SelectItem>
                                    <SelectItem value="gallery2">{t('Grid')}</SelectItem>
                                    <SelectItem value="gallery3">{t('Stacked')}</SelectItem>
                                    <SelectItem value="gallery4">{t('Carousel')}</SelectItem>
                                    <SelectItem value="gallery5">{t('Lightbox')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label>{t('Section Title')}</Label>
                            <Input
                                value={getSectionData('gallery').title || ''}
                                onChange={(e) => updateSectionData('gallery', { title: e.target.value })}
                                placeholder={t('See wazely.io in Action')}
                            />
                        </div>
                    </div>
                    <div>
                        <Label>{t('Section Subtitle')}</Label>
                        <Input
                            value={getSectionData('gallery').subtitle || ''}
                            onChange={(e) => updateSectionData('gallery', { subtitle: e.target.value })}
                            placeholder={t('Explore our intuitive interface and powerful features through real screenshots of our platform')}
                        />
                    </div>
                    
                    <div className="space-y-4">
                        <Label>{t('Gallery Images')}</Label>
                        <Repeater
                            fields={[]}
                            renderCustomField={(item, _index, updateItem) => (
                                <ImageFile label={t('Image')} value={item.image} onChange={(path) => updateItem('image', path)} />
                            )}
                            value={(getSectionData('gallery').images || []).map((image: string, index: number) => ({
                                id: `image-${index}`,
                                image: image
                            }))}
                            onChange={(items) => {
                                const images = items.map(item => item.image);
                                updateSectionData('gallery', { images });
                            }}
                            addButtonText={t('Add Image')}
                            deleteTooltipText={t('Delete Image')}
                            minItems={1}
                        />
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}