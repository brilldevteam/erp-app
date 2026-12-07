import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { Input } from '@/components/ui/input';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Checkbox } from '@/components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Label } from '@/components/ui/label';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Edit as EditIcon, Trash2, Circle, ChevronDown, AlignLeft, CheckSquare } from 'lucide-react';
import { Question, QuestionType } from '../Pages/Questions/types';
import { AuthContext } from '@/types/common';

interface QuestionCardItemProps {
    question: Question;
    auth: AuthContext;
    openModal: (mode: 'add' | 'edit', data: Question) => void;
    openDeleteDialog: (id: number) => void;
    onToggleStatus?: (id: number) => void;
}

const TYPE_CONFIG: Record<QuestionType, { label: string; className: string; icon: React.ElementType }> = {
    '0': { label: 'Radio', className: 'bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-400', icon: Circle },
    '1': { label: 'Dropdown', className: 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-400', icon: ChevronDown },
    '2': { label: 'Free Text', className: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400', icon: AlignLeft },
    '3': { label: 'Checkbox', className: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400', icon: CheckSquare },
};

const ANSWER_CONFIG: Record<QuestionType, string> = {
    '0': 'bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-400',
    '1': 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-400',
    '2': 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400',
    '3': 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400',
};

export default function QuestionCardItem({ question, auth, openModal, openDeleteDialog, onToggleStatus }: QuestionCardItemProps) {
    const { t } = useTranslation();

    const [isPreview, setIsPreview] = useState(false);
    const [isEnabled, setIsEnabled] = useState(question.enabled ?? false);
    const [selectedRadio, setSelectedRadio] = useState('');
    const [selectedCheckbox, setSelectedCheckbox] = useState<Record<string, boolean>>({});
    const [selectedDropdown, setSelectedDropdown] = useState('');

    const parseAnswers = (raw: string): string[] => {
        try { return JSON.parse(raw || '[]'); } catch { return []; }
    };

    const answers = parseAnswers(question.available_answers);
    const config = TYPE_CONFIG[question.question_type as QuestionType] ?? TYPE_CONFIG['2'];
    const TypeIcon = config.icon;
    const ansColor = ANSWER_CONFIG[question.question_type as QuestionType] ?? ANSWER_CONFIG['2'];

    const handleToggle = () => {
        router.patch(route('appointment.questions.toggle', question.id), {}, {
            preserveScroll: true,
            onSuccess: () => setIsEnabled(prev => !prev),
        });
        if (typeof onToggleStatus === 'function') onToggleStatus(question.id);
    };

    return (
        <div className={`border rounded-lg flex flex-col transition-all duration-200 bg-card ${isEnabled ? 'border-border shadow-sm hover:shadow-md' : 'border-border bg-muted/30 opacity-80'}`}>

            {/* Card Body */}
            <div className="p-3.5 flex-1 flex flex-col gap-2.5">

                {/* Header: type badge + Design/Preview toggle */}
                <div className="flex items-center justify-between gap-2">
                    <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium order-first rtl:order-last ${config.className}`}>
                        <TypeIcon className="h-3 w-3" />
                        {t(config.label)}
                    </span>
                    <div className="inline-flex bg-muted p-0.5 rounded text-[10px] font-semibold text-muted-foreground order-first rtl:order-last">
                        <button type="button" onClick={() => setIsPreview(false)}
                            className={`px-1.5 py-0.5 rounded-sm transition-all cursor-pointer ${!isPreview ? 'bg-card text-foreground shadow-sm' : 'hover:text-foreground'}`}>
                            {t('Design')}
                        </button>
                        <button type="button" onClick={() => setIsPreview(true)}
                            className={`px-1.5 py-0.5 rounded-sm transition-all cursor-pointer ${isPreview ? 'bg-card text-foreground shadow-sm' : 'hover:text-foreground'}`}>
                            {t('Preview')}
                        </button>
                    </div>
                </div>

                {/* Question text */}
                <p className="text-sm font-semibold text-foreground leading-snug">
                    {question.question_name}
                    {question.required_answer && <span className="text-red-500 ms-1">*</span>}
                </p>

                {/* Answers area */}
                <div className="min-h-[46px] flex flex-col justify-center">
                    {isPreview ? (
                        <div className="rounded-md border border-dashed border-border p-2 bg-muted/40">
                            {question.question_type === '2' && (
                                <Input type="text" placeholder={t('Type answer here...')} className="h-7 text-xs" />
                            )}
                            {question.question_type === '1' && (
                                <Select value={selectedDropdown} onValueChange={setSelectedDropdown}>
                                    <SelectTrigger className="h-7 text-xs">
                                        <SelectValue placeholder={t('Select option...')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {answers.map((ans, i) => (
                                            <SelectItem key={i} value={ans} className="text-xs">{ans}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                            {question.question_type === '3' && (
                                <div className="grid grid-cols-2 gap-1.5">
                                    {answers.map((ans, i) => (
                                        <div key={i} className="flex items-center gap-1.5">
                                            <Checkbox
                                                id={`cb-${question.id}-${i}`}
                                                checked={!!selectedCheckbox[ans]}
                                                onCheckedChange={() => setSelectedCheckbox(prev => ({ ...prev, [ans]: !prev[ans] }))}
                                            />
                                            <Label htmlFor={`cb-${question.id}-${i}`} className="text-xs font-normal cursor-pointer truncate">{ans}</Label>
                                        </div>
                                    ))}
                                </div>
                            )}
                            {question.question_type === '0' && (
                                <RadioGroup value={selectedRadio} onValueChange={setSelectedRadio} direction="vertical" className="gap-1.5">
                                    {answers.map((ans, i) => (
                                        <div key={i} className="flex items-center gap-1.5">
                                            <RadioGroupItem value={ans} id={`rg-${question.id}-${i}`} />
                                            <Label htmlFor={`rg-${question.id}-${i}`} className="text-xs font-normal cursor-pointer truncate">{ans}</Label>
                                        </div>
                                    ))}
                                </RadioGroup>
                            )}
                        </div>
                    ) : (
                        <div className="flex flex-wrap gap-1">
                            {question.question_type === '2' ? (
                                <span className="text-[11px] text-muted-foreground italic">{t('Free text answer')}</span>
                            ) : question.question_type === '1' && answers.length > 0 ? (
                                <div className="w-full flex items-center justify-between px-2.5 py-1 border border-border rounded-md bg-muted/50 select-none">
                                    <span className="text-[11px] text-muted-foreground truncate max-w-[80%]">{answers[0]}</span>
                                    <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-400 shrink-0">
                                        {answers.length} {t('options')}
                                    </span>
                                </div>
                            ) : answers.length > 0 ? (
                                <>
                                    {answers.slice(0, 3).map((ans, i) => (
                                        <span key={i} className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium ${ansColor}`}>
                                            <TypeIcon className="h-2.5 w-2.5" />
                                            {ans}
                                        </span>
                                    ))}
                                    {answers.length > 3 && (
                                        <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-muted text-muted-foreground">
                                            +{answers.length - 3} {t('more')}
                                        </span>
                                    )}
                                </>
                            ) : (
                                <span className="text-[11px] text-muted-foreground italic">{t('No choices defined.')}</span>
                            )}
                        </div>
                    )}
                </div>
            </div>

            {/* Card Footer */}
            <div className="px-3.5 py-2 border-t border-border bg-muted/40 flex items-center justify-between gap-2">
                <div className="flex items-center gap-2.5 min-w-0">
                    <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${question.required_answer ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400' : 'bg-muted text-muted-foreground'}`}>
                        {question.required_answer ? t('Required') : t('Optional')}
                    </span>
                    {auth.user?.permissions?.includes('edit-questions') && (
                        <div className="flex items-center gap-1.5">
                            <Switch checked={isEnabled} onCheckedChange={handleToggle} />
                            <span className={`text-xs font-medium ${isEnabled ? 'text-green-600 dark:text-green-400' : 'text-muted-foreground'}`}>
                                {isEnabled ? t('Active') : t('Inactive')}
                            </span>
                        </div>
                    )}
                </div>

                {auth.user?.permissions?.some((p: string) => ['edit-questions', 'delete-questions'].includes(p)) && (
                    <TooltipProvider>
                        <div className="flex items-center">
                            {auth.user?.permissions?.includes('edit-questions') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => openModal('edit', question)} className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700">
                                            <EditIcon className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('delete-questions') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(question.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                </Tooltip>
                            )}
                        </div>
                    </TooltipProvider>
                )}
            </div>
        </div>
    );
}
