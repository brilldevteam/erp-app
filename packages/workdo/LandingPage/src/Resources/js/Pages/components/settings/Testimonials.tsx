import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Repeater } from '@/components/ui/repeater';
import { MessageSquareQuote } from 'lucide-react';
import { Rating } from '@/components/ui/rating';
import { useId, useRef, useState } from 'react';
import { getImagePath } from '@/utils/helpers';
import InputError from '@/components/ui/input-error';

// Picks a customer photo from the computer and uploads it right away (into media/landing_page/testimonials); the returned path is kept as the image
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
        body.append('folder', 'testimonials');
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

interface TestimonialsProps {
    data: any;
    getSectionData: (key: string) => any;
    updateSectionData: (key: string, updates: any) => void;
    updateSectionVisibility: (sectionKey: string, visible: boolean) => void;
}

// Customer reviews. A review without a photo shows the first letter of the name.
export default function Testimonials({ data, getSectionData, updateSectionData, updateSectionVisibility }: TestimonialsProps) {
    const { t } = useTranslation();
    const section = getSectionData('testimonials');

    return (
        <div className="space-y-6">
            <Card>
                <CardHeader>
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            <div className="p-2 bg-violet-100 dark:bg-violet-500/15 rounded-lg">
                                <MessageSquareQuote className="h-5 w-5 text-violet-600 dark:text-violet-400" />
                            </div>
                            <div>
                                <CardTitle className="text-base">{t('Testimonials')}</CardTitle>
                                <p className="text-sm text-muted-foreground">{t('What your customers say about your product')}</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Label className="text-sm">{t('Enable Section')}</Label>
                            <Switch
                                checked={data.config_sections?.section_visibility?.testimonials !== false}
                                onCheckedChange={(checked) => updateSectionVisibility('testimonials', checked)}
                            />
                        </div>
                    </div>
                </CardHeader>
                <CardContent className="space-y-6">
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <Label>{t('Testimonials Variant')}</Label>
                            <Select
                                value={section.variant || 'testimonials1'}
                                onValueChange={(value) => updateSectionData('testimonials', { variant: value })}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder={t('Select Testimonials Style')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="testimonials1">{t('Carousel')}</SelectItem>
                                    <SelectItem value="testimonials2">{t('Grid')}</SelectItem>
                                    <SelectItem value="testimonials4">{t('Marquee')}</SelectItem>
                                    <SelectItem value="testimonials5">{t('Split')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div>
                            <Label>{t('Section Title')}</Label>
                            <Input
                                value={section.title || ''}
                                onChange={(e) => updateSectionData('testimonials', { title: e.target.value })}
                                placeholder={t('Loved by teams everywhere')}
                            />
                        </div>
                    </div>
                    <div>
                        <Label>{t('Section Subtitle')}</Label>
                        <Textarea
                            value={section.subtitle || ''}
                            onChange={(e) => updateSectionData('testimonials', { subtitle: e.target.value })}
                            placeholder={t('See what our customers have to say about us.')}
                            rows={2}
                        />
                    </div>
                    <div className="space-y-2">
                        <Label>{t('Testimonials')}</Label>
                        <Repeater
                            fields={[
                                { name: 'name', label: t('Customer Name'), type: 'text', placeholder: t('John Doe'), required: true },
                                { name: 'role', label: t('Role'), type: 'text', placeholder: t('CEO, Acme Corp') },
                                { name: 'quote', label: t('Review'), type: 'textarea', placeholder: t('What the customer said...'), required: true }
                            ]}
                            // rating and photo sit side by side, so both are drawn here instead of as repeater fields
                            renderCustomField={(item, _index, updateItem) => (
                                <div className="mt-4 grid grid-cols-1 items-start gap-4 md:grid-cols-2">
                                    <div className="space-y-2">
                                        <Label>{t('Rating')}</Label>
                                        <Rating value={Number(item.rating) || 0} onChange={(value) => updateItem('rating', value)} max={5} />
                                    </div>
                                    <ImageFile label={t('Photo')} value={item.image} onChange={(path) => updateItem('image', path)} />
                                </div>
                            )}
                            value={(section.testimonials || []).map((item: any, index: number) => ({
                                id: `testimonial-${index}`,
                                ...item,
                                rating: Number(item.rating) || 5
                            }))}
                            onChange={(items) => {
                                const testimonials = items.map(({ id, ...item }) => ({ ...item, rating: Number(item.rating) || 5 }));
                                updateSectionData('testimonials', { testimonials });
                            }}
                            addButtonText={t('Add Testimonial')}
                            deleteTooltipText={t('Delete Testimonial')}
                        />
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
