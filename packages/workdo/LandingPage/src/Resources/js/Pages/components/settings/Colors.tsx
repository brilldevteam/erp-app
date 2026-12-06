import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { useTranslation } from 'react-i18next';
import { Palette, Type } from 'lucide-react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { GOOGLE_FONTS, googleFontUrl } from '../../../utils/customPageCss';
import { useEffect } from 'react';

interface ColorsProps {
    data: any;
    getSectionData: (key: string) => any;
    updateSectionData: (key: string, updates: any) => void;
    updateSectionVisibility: (key: string, visible: boolean) => void;
    setData: (key: string, value: any) => void;
}

export default function Colors({ data, setData }: ColorsProps) {
    const { t } = useTranslation();
    
    const colors = data.config_sections?.colors || {
        primary: '#10b981',
        secondary: '#059669', 
        accent: '#065f46'
    };

    const updateColors = (colorKey: string, value: string) => {
        const updatedColors = { ...colors, [colorKey]: value };
        setData('config_sections', {
            ...data.config_sections,
            colors: updatedColors
        });
    };

    const fontFamily: string = data.config_sections?.font_family || '';
    const DEFAULT_FONT = '__default__';
    const updateFont = (value: string) => {
        setData('config_sections', { ...data.config_sections, font_family: value === DEFAULT_FONT ? '' : value });
    };
    // Load the selected font so the preview below shows it
    useEffect(() => {
        const url = googleFontUrl(fontFamily);
        if (!url) return;
        const id = 'lp-admin-font-preview';
        let link = document.getElementById(id) as HTMLLinkElement | null;
        if (!link) { link = document.createElement('link'); link.id = id; link.rel = 'stylesheet'; document.head.appendChild(link); }
        link.href = url;
    }, [fontFamily]);

    const presetColors = [
        { name: 'Green', primary: '#10b981', secondary: '#059669', accent: '#065f46' },
        { name: 'Blue', primary: '#3b82f6', secondary: '#1d4ed8', accent: '#1e3a8a' },
        { name: 'Purple', primary: '#8b5cf6', secondary: '#7c3aed', accent: '#581c87' },
        { name: 'Orange', primary: '#f97316', secondary: '#ea580c', accent: '#9a3412' },
        { name: 'Red', primary: '#ef4444', secondary: '#dc2626', accent: '#991b1b' }
    ];

    return (
        <div className="space-y-6">
        <Card>
            <CardHeader>
                <div className="flex items-center gap-3">
                    <div className="p-2 bg-pink-100 dark:bg-pink-500/15 rounded-lg">
                        <Palette className="h-5 w-5 text-pink-600 dark:text-pink-400" />
                    </div>
                    <div>
                        <CardTitle className="text-base">{t('Color Settings')}</CardTitle>
                        <p className="text-sm text-muted-foreground">{t('Customize the color scheme of your landing page')}</p>
                    </div>
                </div>
            </CardHeader>
            <CardContent className="space-y-6">
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <Label htmlFor="primary-color">{t('Primary Color')}</Label>
                        <div className="flex gap-2 mt-1">
                            <Input
                                id="primary-color"
                                type="color"
                                value={colors.primary}
                                onChange={(e) => updateColors('primary', e.target.value)}
                                className="w-16 h-10 p-1 border rounded cursor-pointer"
                            />
                            <Input
                                type="text"
                                value={colors.primary}
                                onChange={(e) => updateColors('primary', e.target.value)}
                                className="flex-1"
                                placeholder="#3b82f6"
                            />
                        </div>
                    </div>

                    <div>
                        <Label htmlFor="secondary-color">{t('Secondary Color')}</Label>
                        <div className="flex gap-2 mt-1">
                            <Input
                                id="secondary-color"
                                type="color"
                                value={colors.secondary}
                                onChange={(e) => updateColors('secondary', e.target.value)}
                                className="w-16 h-10 p-1 border rounded cursor-pointer"
                            />
                            <Input
                                type="text"
                                value={colors.secondary}
                                onChange={(e) => updateColors('secondary', e.target.value)}
                                className="flex-1"
                                placeholder="#8b5cf6"
                            />
                        </div>
                    </div>

                    <div>
                        <Label htmlFor="accent-color">{t('Accent Color')}</Label>
                        <div className="flex gap-2 mt-1">
                            <Input
                                id="accent-color"
                                type="color"
                                value={colors.accent}
                                onChange={(e) => updateColors('accent', e.target.value)}
                                className="w-16 h-10 p-1 border rounded cursor-pointer"
                            />
                            <Input
                                type="text"
                                value={colors.accent}
                                onChange={(e) => updateColors('accent', e.target.value)}
                                className="flex-1"
                                placeholder="#10b981"
                            />
                        </div>
                    </div>
                </div>

                <div>
                    <Label>{t('Color Presets')}</Label>
                    <p className="text-xs text-muted-foreground mt-1 mb-3">{t('Select a preset to quickly apply a color scheme, or customize individual colors above.')}</p>
                    <div className="grid grid-cols-5 gap-3">
                        {presetColors.map((preset) => {
                            const isActive = colors.primary === preset.primary && colors.secondary === preset.secondary && colors.accent === preset.accent;
                            return (
                                <button
                                    key={preset.name}
                                    onClick={() => {
                                        setData('config_sections', {
                                            ...data.config_sections,
                                            colors: {
                                                primary: preset.primary,
                                                secondary: preset.secondary,
                                                accent: preset.accent
                                            }
                                        });
                                    }}
                                    className={`p-3 border-2 rounded-xl hover:shadow-lg transition-all transform hover:scale-105 ${
                                        isActive ? 'border-blue-500 shadow-lg ring-2 ring-blue-200 dark:ring-blue-500/30' : 'border-border hover:border-muted-foreground/40'
                                    }`}
                                    title={preset.name}
                                >
                                    <div className="flex justify-center gap-1 mb-2">
                                        <div 
                                            className="w-6 h-6 rounded-full shadow-sm" 
                                            style={{ backgroundColor: preset.primary }}
                                        ></div>
                                        <div 
                                            className="w-6 h-6 rounded-full shadow-sm" 
                                            style={{ backgroundColor: preset.secondary }}
                                        ></div>
                                        <div 
                                            className="w-6 h-6 rounded-full shadow-sm" 
                                            style={{ backgroundColor: preset.accent }}
                                        ></div>
                                    </div>
                                    <div className={`text-xs font-medium ${
                                        isActive ? 'text-blue-600 dark:text-blue-400' : 'text-muted-foreground'
                                    }`}>{preset.name}</div>
                                    {isActive && (
                                        <div className="w-2 h-2 bg-blue-500 rounded-full mx-auto mt-1"></div>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <div className="flex items-center gap-3">
                    <div className="p-2 bg-sky-100 dark:bg-sky-500/15 rounded-lg">
                        <Type className="h-5 w-5 text-sky-600 dark:text-sky-400" />
                    </div>
                    <div>
                        <CardTitle className="text-base">{t('Font Family')}</CardTitle>
                        <p className="text-sm text-muted-foreground">{t('Choose a Google font for your landing page')}</p>
                    </div>
                </div>
            </CardHeader>
            <CardContent className="space-y-4">
                <div className="max-w-sm">
                    <Label>{t('Font Family')}</Label>
                    <Select value={fontFamily || DEFAULT_FONT} onValueChange={updateFont}>
                        <SelectTrigger className="mt-1">
                            <SelectValue placeholder={t('Select Font Family')} />
                        </SelectTrigger>
                        <SelectContent className="max-h-72">
                            <SelectItem value={DEFAULT_FONT}>{t('Default')} (Figtree)</SelectItem>
                            {GOOGLE_FONTS.map((font) => (
                                <SelectItem key={font.name} value={font.name}>{font.name}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="rounded-lg border bg-muted/50 p-4" style={fontFamily ? { fontFamily: `'${fontFamily}', sans-serif` } : undefined}>
                    <p className="text-2xl font-bold">{t('The quick brown fox jumps over the lazy dog')}</p>
                    <p className="mt-1 text-sm text-muted-foreground">ABCDEFGHIJKLMNOPQRSTUVWXYZ abcdefghijklmnopqrstuvwxyz 0123456789</p>
                </div>
            </CardContent>
        </Card>
        </div>
    );
}