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
import { CreateQuestionProps, CreateQuestionFormData, QuestionType, TYPE_OPTIONS } from './types';
import { useState } from 'react';
import { Repeater, RepeaterItem } from '@/components/ui/repeater';

function Create({ onSuccess }: CreateQuestionProps) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm<CreateQuestionFormData>({
        question_name: '',
        question_type: '0' as QuestionType,
        available_answers: '[]',
        required_answer: false,
        enabled: true,
    });

    const [answersArray, setAnswersArray] = useState<RepeaterItem[]>([
        { id: '1', answer: '' }
    ]);

    // AI hook for question name
    const questionNameAI = useFormFields('aiField', data, setData, errors, 'create', 'question_name', 'Question Name', 'appointment', 'question');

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
        post(route('appointment.questions.store'), { onSuccess });
    };

    return (
        <DialogContent className="w-full max-w-lg sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{t('Create Question')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">

                {/* Question */}
                <div className="flex gap-2 items-end">
                    <div className="flex-1 min-w-0">
                        <Label htmlFor="question_name">{t('Question')}</Label>
                        <Input
                            id="question_name"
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
                    <Label htmlFor="question_type">{t('Question Type')}</Label>
                    <Select value={data.question_type} onValueChange={handleTypeChange}>
                        <SelectTrigger id="question_type">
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
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div className="flex items-start gap-3 p-3 border border-border rounded-lg">
                        <Switch
                            id="required_answer"
                            checked={data.required_answer}
                            onCheckedChange={(checked) => setData('required_answer', !!checked)}
                        />
                        <div className="min-w-0">
                            <Label htmlFor="required_answer" className="cursor-pointer text-sm font-medium">{t('Required')}</Label>
                            <p className="text-xs text-muted-foreground">{t('Customer must answer')}</p>
                            <InputError message={errors.required_answer} />
                        </div>
                    </div>
                    <div className="flex items-start gap-3 p-3 border border-border rounded-lg">
                        <Switch
                            id="enabled"
                            checked={data.enabled}
                            onCheckedChange={(checked) => setData('enabled', !!checked)}
                        />
                        <div className="min-w-0">
                            <Label htmlFor="enabled" className="cursor-pointer text-sm font-medium">{t('Active')}</Label>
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
                        {processing ? t('Creating...') : t('Create')}
                    </Button>
                </div>
            </form>
        </DialogContent>
    );
}

export default Create;
