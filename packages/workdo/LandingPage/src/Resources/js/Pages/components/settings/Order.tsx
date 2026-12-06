import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { ArrowUpDown, GripVertical } from 'lucide-react';

interface OrderProps {
    data: any;
    setData: (key: string, value: any) => void;
    updateSectionVisibility: (sectionKey: string, visible: boolean) => void;
}

export default function Order({ data, setData, updateSectionVisibility }: OrderProps) {
    const { t } = useTranslation();
    const sectionOrder: string[] = data.config_sections?.section_order || [];
    const enabledSectionCount = sectionOrder.filter(
        (key) => data.config_sections?.section_visibility?.[key] !== false
    ).length;

    return (
        <div className="space-y-6">
            <Card>
                <CardHeader>
                    <div className="flex items-center gap-3">
                        <div className="p-2 bg-indigo-100 dark:bg-indigo-950/40 rounded-lg">
                            <ArrowUpDown className="h-5 w-5 text-indigo-600 dark:text-indigo-300" />
                        </div>
                        <div>
                            <CardTitle className="text-base">{t('Section Order')}</CardTitle>
                            <p className="text-sm text-muted-foreground">{t('Drag and drop to reorder sections on your landing page')}</p>
                        </div>
                    </div>
                </CardHeader>
                <CardContent>
                    <div className="space-y-3">
                        {(data.config_sections?.section_order || []).map((sectionKey, index) => {
                            const sectionNames = {
                                header: t('Header'),
                                hero: t('Hero'),
                                client_logos: t('Client Logos'),
                                stats: t('Stats'),
                                features: t('Features'),
                                modules: t('Modules'),
                                benefits: t('Benefits'),
                                gallery: t('Gallery'),
                                testimonials: t('Testimonials'),
                                pricing: t('Pricing'),
                                cta: t('CTA'),
                                footer: t('Footer')
                            };
                            
                            const isEnabled = data.config_sections?.section_visibility?.[sectionKey] !== false;
                            
                            return (
                                <div
                                    key={sectionKey}
                                    draggable
                                    onDragStart={(e) => {
                                        e.dataTransfer.setData('text/plain', index.toString());
                                    }}
                                    onDragOver={(e) => {
                                        e.preventDefault();
                                    }}
                                    onDrop={(e) => {
                                        e.preventDefault();
                                        const dragIndex = parseInt(e.dataTransfer.getData('text/plain'));
                                        const currentOrder = [...(data.config_sections?.section_order || [])];
                                        const draggedItem = currentOrder[dragIndex];
                                        currentOrder.splice(dragIndex, 1);
                                        currentOrder.splice(index, 0, draggedItem);
                                        setData('config_sections', {
                                            ...data.config_sections,
                                            section_order: currentOrder
                                        });
                                    }}
                                    className={`flex items-center gap-3 p-4 border rounded-lg transition-all cursor-move ${
                                        isEnabled ? 'bg-card border-border hover:shadow-md' : 'bg-muted/50 border-border opacity-60'
                                    }`}
                                >
                                    <GripVertical className="h-5 w-5 text-muted-foreground" />
                                    <div className="flex-1 flex items-center justify-between">
                                        <div className="flex items-center gap-3">
                                            <span className="w-8 h-8 bg-blue-100 dark:bg-blue-950/40 text-blue-600 dark:text-blue-300 rounded-full flex items-center justify-center text-sm font-bold">
                                                {index + 1}
                                            </span>
                                            <div>
                                                <h4 className="font-medium text-foreground">{sectionNames[sectionKey] || sectionKey}</h4>
                                                <p className="text-sm text-muted-foreground">
                                                    {isEnabled ? t('Enabled') : t('Disabled')}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Label className="text-sm">{t('Enable')}</Label>
                                            <Switch
                                                checked={isEnabled}
                                                disabled={isEnabled && enabledSectionCount === 1}
                                                onCheckedChange={(checked) => updateSectionVisibility(sectionKey, checked)}
                                                aria-label={t('Enable {{section}} section', { section: sectionNames[sectionKey] || sectionKey })}
                                            />
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
