import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Repeater } from '@/components/ui/repeater';
import { Monitor } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { getImagePath } from '@/utils/helpers';
import InputError from '@/components/ui/input-error';

// Picks a module image from the computer and uploads it right away (into media/landing_page/modules); the returned path is kept as the image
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
        body.append('folder', 'modules');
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

interface ModulesProps {
    data: any;
    getSectionData: (key: string) => any;
    updateSectionData: (key: string, updates: any) => void;
    updateSectionVisibility: (sectionKey: string, visible: boolean) => void;
}

export default function Modules({ data, getSectionData, updateSectionData, updateSectionVisibility }: ModulesProps) {
    const { t } = useTranslation();

    return (
        <div className="space-y-6">
            <Card>
                <CardHeader>
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            <div className="p-2 bg-purple-100 dark:bg-purple-950/40 rounded-lg">
                                <Monitor className="h-5 w-5 text-purple-600 dark:text-purple-300" />
                            </div>
                            <div>
                                <CardTitle className="text-base">{t('Business Modules')}</CardTitle>
                                <p className="text-sm text-muted-foreground">{t('Tabbed modules showcase section')}</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Label className="text-sm">{t('Enable Section')}</Label>
                            <Switch
                                checked={data.config_sections?.section_visibility?.modules !== false}
                                onCheckedChange={(checked) => updateSectionVisibility('modules', checked)}
                            />
                        </div>
                    </div>
                </CardHeader>
                <CardContent className="space-y-6">
                    <div className="grid grid-cols-2 gap-4">
                    <div>
                        <Label>{t('Modules Variant')}</Label>
                        <Select
                            value={getSectionData('modules').variant}
                            onValueChange={(value) => updateSectionData('modules', { variant: value })}
                        >
                            <SelectTrigger>
                                <SelectValue placeholder={t('Select Modules Style')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="modules1">{t('Tabs')}</SelectItem>
                                <SelectItem value="modules2">{t('Cards')}</SelectItem>
                                <SelectItem value="modules3">{t('Accordion')}</SelectItem>
                                <SelectItem value="modules4">{t('Slider')}</SelectItem>
                                <SelectItem value="modules5">{t('Grid')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div>
                        <Label>{t('Section Title')}</Label>
                        <Input
                            value={getSectionData('modules').title || ''}
                            onChange={(e) => updateSectionData('modules', { title: e.target.value })}
                            placeholder={t('Complete Business Solutions')}
                        />
                    </div> 
                    </div> 
                    <div>
                        <Label>{t('Section Subtitle')}</Label>
                        <Textarea
                            value={getSectionData('modules').subtitle || ''}
                            onChange={(e) => updateSectionData('modules', { subtitle: e.target.value })}
                            placeholder={t('Discover our comprehensive modules designed to streamline every aspect of your business operations')}
                            rows={3}
                        />
                    </div>
                    
                    <div className="space-y-4">
                        <Label>{t('Modules List')}</Label>
                        <Repeater
                            fields={[
                                { name: 'key', label: t('Module Key'), type: 'text', placeholder: t('taskly'), required: true },
                                { name: 'label', label: t('Module Label'), type: 'text', placeholder: t('Project'), required: true },
                                { name: 'title', label: t('Module Title'), type: 'text', placeholder: t('Project Management System'), required: true },
                                { name: 'description', label: t('Module Description'), type: 'textarea', placeholder: t('Module description'), required: true }
                            ]}
                            renderCustomField={(item, _index, updateItem) => (
                                <div className="mt-4">
                                    <ImageFile label={t('Module Image')} value={item.image} onChange={(path) => updateItem('image', path)} />
                                </div>
                            )}
                            value={(getSectionData('modules').modules || []).map((module: any, index: number) => ({
                                id: `module-${index}`,
                                key: module.key || '',
                                label: module.label || '',
                                title: module.title || '',
                                description: module.description || '',
                                image: module.image || ''
                            }))}
                            onChange={(items) => {
                                const modules = items.map(({ id, ...item }) => item);
                                updateSectionData('modules', { modules });
                            }}
                            addButtonText={t('Add Module')}
                            deleteTooltipText={t('Delete Module')}
                            minItems={1}
                        />
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}