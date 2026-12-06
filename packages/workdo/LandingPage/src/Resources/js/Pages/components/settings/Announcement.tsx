import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { BellRing } from 'lucide-react';

interface AnnouncementProps {
    data: any;
    getSectionData: (key: string) => any;
    updateSectionData: (key: string, updates: any) => void;
    updateSectionVisibility: (sectionKey: string, visible: boolean) => void;
}

// Banner shown above the navigation on every landing page (landing, addons, pricing, marketplace, custom pages).
// Unlike the other sections it is off until it is switched on here.
export default function Announcement({ data, getSectionData, updateSectionData, updateSectionVisibility }: AnnouncementProps) {
    const { t } = useTranslation();
    const section = getSectionData('announcement');

    return (
        <div className="space-y-6">
            <Card>
                <CardHeader>
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-3">
                            <div className="p-2 bg-emerald-100 rounded-lg">
                                <BellRing className="h-5 w-5 text-emerald-600" />
                            </div>
                            <div>
                                <CardTitle className="text-base">{t('Announcement Banner')}</CardTitle>
                                <p className="text-sm text-muted-foreground">{t('A short promotion displayed above the navigation')}</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <Label className="text-sm">{t('Enable Section')}</Label>
                            <Switch
                                checked={data.config_sections?.section_visibility?.announcement === true}
                                onCheckedChange={(checked) => updateSectionVisibility('announcement', checked)}
                            />
                        </div>
                    </div>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div>
                        <Label>{t('Announcement Text')}</Label>
                        <Input
                            value={section.text || ''}
                            onChange={(e) => updateSectionData('announcement', { text: e.target.value })}
                            placeholder={t('Version 2.0 is here — new modules, one workspace.')}
                        />
                    </div>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <Label>{t('CTA Text')}</Label>
                            <Input
                                value={section.cta_text || ''}
                                onChange={(e) => updateSectionData('announcement', { cta_text: e.target.value })}
                                placeholder={t('See plans')}
                            />
                        </div>
                        <div>
                            <Label>{t('CTA Link')}</Label>
                            <Input
                                value={section.cta_link || ''}
                                onChange={(e) => updateSectionData('announcement', { cta_link: e.target.value })}
                                placeholder="/pricing"
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
