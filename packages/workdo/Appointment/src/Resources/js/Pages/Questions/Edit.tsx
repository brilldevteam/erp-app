import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { useFormFields } from '@/hooks/useFormFields';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { EditQuestionProps, EditQuestionFormData, QuestionType, TYPE_OPTIONS } from './types';
import { useState } from 'react';
import { Repeater, RepeaterItem } from '@/components/ui/repeater';

const parseAnswers = (answers: string | any[]): RepeaterItem[] => {
    if (Array.isArray(answers)) return answers;
    try {
        const parsed = JSON.parse(answers || '[]');
        return Array.isArray(parsed) ? parsed.map((answer, index) => ({ id: `${index}`, answer })) : [{ id: '1', answer: '' }];
    } catch {
        return [{ id: '1', answer: '' }];
    }
};

export default function EditQuestion({ question, onSuccess }: EditQuestionProps) {
    const { t } = useTranslation();

    const { data, setData, put, processing, errors } = useForm<EditQuestionFormData>({
        question_name: question.question_name ?? '',
        question_type: (question.question_type?.toString() ?? '0') as QuestionType,
        available_answers: question.available_answers ?? '[]',
        required_answer: question.required_answer ?? false,
        enabled: question.enabled ?? false,
    });

    const [answersArray, setAnswersArray] = useState<RepeaterItem[]>(() => parseAnswers(question.available_answers));

    // AI hook for question name
    const questionNameAI = useFormFields('aiField', data, setData, errors, 'edit', 'question_name', 'Question Name', 'appointment', 'question');

    const handleTypeChange = (value: string) => {
        setData('question_type', value as QuestionType);
        if (value === '2') {
            setData('available_answers', '[]');
            setAnswersArray([]);
        } else if (data.question_type === '2') {
            setData('available_answers', '[]');
            setAnswersArray([{ id: '1', answer: '' }]);
        }
    };

    const handleAnswersChange = (items: RepeaterItem[]) => {
        setAnswersArray(items);
        const answers = items.map((item) => (item.answer ?? '').toString().trim()).filter(Boolean);
        setData('available_answers', JSON.stringify(answers));
    };

    const selectedType = TYPE_OPTIONS.find(o => o.value === data.question_type);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('appointment.questions.update', question.id), { onSuccess });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Edit Question')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">

                {/* Question */}
                <div className="flex gap-2 items-end">
                    <div className="flex-1">
                        <Label htmlFor="edit_question_name">{t('Question')}</Label>
                        <Input
                            id="edit_question_name"
                            value={data.question_name}
                            onChange={(e) => setData('question_name', e.target.value)}
                            placeholder={t('Enter Question')}
                            required
                        />
                        <InputError message={errors.question_name} />
                    </div>
                    {questionNameAI.map(field => <div key={field.id}>{field.component}</div>)}
                </div>

                {/* Question Type */}
                <div>
                    <Label htmlFor="edit_question_type">{t('Question Type')}</Label>
                    <Select value={data.question_type} onValueChange={handleTypeChange}>
                        <SelectTrigger id="edit_question_type">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {TYPE_OPTIONS.map(({ value, label, icon: Icon }) => (
                                <SelectItem key={value} value={value}>
                                    <span className="flex items-center gap-2">
                                        <Icon className="h-3.5 w-3.5" />
                                        {t(label)}
                                    </span>
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {selectedType && (
                        <p className="text-xs text-muted-foreground mt-1">{t(selectedType.hint)}</p>
                    )}
                    <InputError message={errors.question_type} />
                </div>

                {/* Available Answers */}
                {data.question_type !== '2' && (
                    <div>
                        <Label>{t('Available Answers')}</Label>
                        <Repeater
                            fields={[
                                {
                                    name: 'answer',
                                    label: t('Answer option'),
                                    type: 'text',
                                    placeholder: t('Enter answer option'),
                                    required: true,
                                }
                            ]}
                            value={answersArray}
                            onChange={handleAnswersChange}
                            addButtonText={t('Add Answer')}
                            deleteTooltipText={t('Delete')}
                            minItems={1}
                            showDefault={true}
                            className="space-y-2"
                            layout={{ type: 'stack', gap: '2' }}
                        />
                        <InputError message={errors.available_answers} />
                    </div>
                )}

                {/* Required + Enabled */}
                <div className="grid grid-cols-2 gap-4">
                    <div className="flex items-start gap-3 p-3 border border-border rounded-lg">
                        <Switch
                            id="edit_required_answer"
                            checked={data.required_answer}
                            onCheckedChange={(checked) => setData('required_answer', !!checked)}
                        />
                        <div>
                            <Label htmlFor="edit_required_answer" className="cursor-pointer text-sm font-medium">{t('Required')}</Label>
                            <p className="text-xs text-muted-foreground">{t('Customer must answer')}</p>
                            <InputError message={errors.required_answer} />
                        </div>
                    </div>
                    <div className="flex items-start gap-3 p-3 border border-border rounded-lg">
                        <Switch
                            id="edit_enabled"
                            checked={data.enabled}
                            onCheckedChange={(checked) => setData('enabled', !!checked)}
                        />
                        <div>
                            <Label htmlFor="edit_enabled" className="cursor-pointer text-sm font-medium">{t('Active')}</Label>
                            <p className="text-xs text-muted-foreground">{t('Show in appointment form')}</p>
                            <InputError message={errors.enabled} />
                        </div>
                    </div>
                </div>

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onSuccess}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing ? t('Updating...') : t('Update')}
                    </Button>
                </div>
            </form>
        </DialogContent>
    );
}
