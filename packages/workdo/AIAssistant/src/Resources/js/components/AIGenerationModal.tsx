import { useId, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Slider } from '@/components/ui/slider';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from 'react-i18next';
import { Sparkles } from 'lucide-react';

interface AIGenerationModalProps {
    isOpen: boolean;
    onClose: () => void;
    fieldType: string;
    fieldLabel: string;
    onGenerate: (results: string[]) => void;
    context?: any;
    module?: string;
    submodule?: string;
}

export const AIGenerationModal = ({
    isOpen,
    onClose,
    fieldType,
    fieldLabel,
    onGenerate,
    context = {},
    module,
    submodule
}: AIGenerationModalProps) => {
    const { t } = useTranslation();
    const creativityId = useId();
    const [loading, setLoading] = useState(false);
    const [results, setResults] = useState<string[]>([]);
    const [selectedIndex, setSelectedIndex] = useState<number | null>(null);

    const [settings, setSettings] = useState({
        language: 'english',
        creativity: 'medium',
        resultCount: 1,
        maxLength: 100,
        fieldContent: ''
    });

    const handleGenerate = async () => {
        setLoading(true);
        setSelectedIndex(null);
        try {
            // Module will be passed from the hook context

            const response = await fetch(route('ai-assistant.generate'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                body: JSON.stringify({
                    fieldType,
                    settings,
                    context,
                    module,
                    submodule
                })
            });

            const data = await response.json();

            if (data.success) {
                setResults(data.results || []);
                if (data.message) {
                    toast.success(data.message);
                }
            } else {
                // Handle error response
                const errorMessage = data.error || t('Generation failed');
                toast.error(errorMessage);
            }
        } catch (error) {
            toast.error(t('Network error. Please try again.'));
        } finally {
            setLoading(false);
        }
    };

    const handleSelectResult = (index: number) => {
        onGenerate([results[index]]);
        onClose();
    };

    return (
        <Dialog open={isOpen} onOpenChange={onClose}>
            <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Sparkles className="h-5 w-5" />
                        {t('Generate')} {fieldLabel} {t('with AI')}
                    </DialogTitle>
                </DialogHeader>

                <div className="space-y-4">
                    {/* Language Selection */}
                    <div>
                        <Label>{t('Language')}</Label>
                        <Select
                            value={settings.language}
                            onValueChange={(value) => setSettings(prev => ({ ...prev, language: value }))}
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="english">{t('English')}</SelectItem>
                                <SelectItem value="arabic">{t('Arabic')}</SelectItem>
                                <SelectItem value="danish">{t('Danish')}</SelectItem>
                                <SelectItem value="spanish">{t('Spanish')}</SelectItem>
                                <SelectItem value="french">{t('French')}</SelectItem>
                                <SelectItem value="german">{t('German')}</SelectItem>
                                <SelectItem value="hebrew">{t('Hebrew')}</SelectItem>
                                <SelectItem value="italian">{t('Italian')}</SelectItem>
                                <SelectItem value="japanese">{t('Japanese')}</SelectItem>
                                <SelectItem value="dutch">{t('Dutch')}</SelectItem>
                                <SelectItem value="polish">{t('Polish')}</SelectItem>
                                <SelectItem value="portuguese">{t('Portuguese')}</SelectItem>
                                <SelectItem value="russian">{t('Russian')}</SelectItem>
                                <SelectItem value="turkish">{t('Turkish')}</SelectItem>
                                <SelectItem value="chinese">{t('Chinese')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    {/* AI Creativity */}
                    <div>
                        <Label>{t('AI Creativity')}</Label>
                        <RadioGroup
                            value={settings.creativity}
                            onValueChange={(value) => setSettings(prev => ({ ...prev, creativity: value }))}
                            className="flex gap-6 mt-2"
                        >
                            <div className="flex items-center space-x-2">
                                <RadioGroupItem value="low" id={`${creativityId}-low`} />
                                <Label htmlFor={`${creativityId}-low`} className="cursor-pointer">{t('Low')}</Label>
                            </div>
                            <div className="flex items-center space-x-2">
                                <RadioGroupItem value="medium" id={`${creativityId}-medium`} />
                                <Label htmlFor={`${creativityId}-medium`} className="cursor-pointer">{t('Medium')}</Label>
                            </div>
                            <div className="flex items-center space-x-2">
                                <RadioGroupItem value="high" id={`${creativityId}-high`} />
                                <Label htmlFor={`${creativityId}-high`} className="cursor-pointer">{t('High')}</Label>
                            </div>
                        </RadioGroup>
                    </div>

                    {/* Number of Results */}
                    <div>
                        <Label>{t('Number of Results')}</Label>
                        <Select
                            value={settings.resultCount.toString()}
                            onValueChange={(value) => setSettings(prev => ({ ...prev, resultCount: parseInt(value) }))}
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="1">1</SelectItem>
                                <SelectItem value="2">2</SelectItem>
                                <SelectItem value="3">3</SelectItem>
                                <SelectItem value="4">4</SelectItem>
                                <SelectItem value="5">5</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    {/* Maximum Length */}
                    <div>
                        <Label>{t('Maximum Length')} ({settings.maxLength} {t('characters')})</Label>
                        <Slider
                            value={[settings.maxLength]}
                            onValueChange={([value]) => setSettings(prev => ({ ...prev, maxLength: value }))}
                            max={500}
                            min={50}
                            step={25}
                            className="mt-2"
                        />
                    </div>

                    {/* Field Content Input */}
                    <div>
                        <Label>{t('Additional Context for')} {fieldLabel}</Label>
                        <Textarea
                            placeholder={t('Provide additional context...')}
                            value={settings.fieldContent}
                            onChange={(e) => setSettings(prev => ({ ...prev, fieldContent: e.target.value }))}
                        />
                    </div>

                    {/* Generate Button */}
                    <Button
                        onClick={handleGenerate}
                        disabled={loading}
                        className="w-full"
                    >
                        {loading ? t('Generating...') : t('Generate Content')}
                    </Button>

                    {/* Results Display */}
                    {results.length > 0 && (
                        <div>
                            <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-3">{t('Generated Results')} ({results.length})</h3>
                            <div className="space-y-2 max-h-64 overflow-y-auto">
                            {results.map((result, index) => (
                                <div
                                    key={index}
                                    className={`p-3 border-2 rounded-lg cursor-pointer transition-all ${
                                        selectedIndex === index
                                            ? 'bg-blue-50 border-blue-400 shadow-md dark:bg-blue-950/30 dark:border-blue-700'
                                            : 'bg-white hover:bg-green-50 border-gray-200 hover:border-green-200/60 hover:shadow-sm dark:bg-gray-900 hover:dark:bg-gray-900/80 dark:border-gray-700 dark:hover:border-gray-500'
                                    }`}
                                    onClick={() => handleSelectResult(index)}
                                >
                                    <div className="flex items-start gap-3">
                                        <div className={`flex-shrink-0 flex items-center justify-center ${
                                            selectedIndex === index
                                                ? 'bg-blue-500 border-blue-500 dark:bg-blue-600 dark:border-blue-600'
                                                : 'bg-white border-gray-300 dark:bg-gray-800 dark:border-gray-600'
                                        }`}>
                                            {selectedIndex === index && (
                                                <div className="w-2 h-2 bg-white rounded-full" />
                                            )}
                                        </div>
                                        <div className="flex-1 min-w-0">
                                    <p className="text-sm text-gray-900 dark:text-gray-100 break-words leading-relaxed">{result}</p>
                                    <span className="text-xs text-gray-500 dark:text-gray-400 mt-2 block">
                                        {result.length} {t('characters')}
                                    </span>
                                        </div>
                                    </div>
                                </div>
                            ))}
                            </div>
                        </div>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
};
