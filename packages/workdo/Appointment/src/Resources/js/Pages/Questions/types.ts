import { PaginatedData, ModalState, AuthContext } from '@/types/common';
import { Circle, ChevronDown, AlignLeft, CheckSquare } from 'lucide-react';

export type QuestionType = '0' | '1' | '2' | '3';

export interface Question {
    id: number;
    question_name: string;
    question_type: QuestionType;
    available_answers: string;
    required_answer: boolean;
    enabled: boolean;
    created_at: string;
}

export interface CreateQuestionFormData {
    question_name: string;
    question_type: QuestionType;
    available_answers: string;
    required_answer: boolean;
    enabled: boolean;
}

export interface EditQuestionFormData {
    question_name: string;
    question_type: QuestionType;
    available_answers: string;
    required_answer: boolean;
    enabled: boolean;
}

export interface QuestionFilters {
    question_name: string;
    question_type: string;
    required_answer: string;
    enabled: string;
}

export type PaginatedQuestions = PaginatedData<Question>;
export type QuestionModalState = ModalState<Question>;

export interface QuestionStats {
    total: number;
    active: number;
    inactive: number;
    required: number;
    optional: number;
}

export interface QuestionsIndexProps {
    questions: PaginatedQuestions;
    stats: QuestionStats;
    auth: AuthContext;
    [key: string]: unknown;
}

export const TYPE_OPTIONS: { value: QuestionType; label: string; icon: React.ElementType; hint: string }[] = [
    { value: '0', label: 'Radio', icon: Circle, hint: 'Single choice from options' },
    { value: '1', label: 'Dropdown', icon: ChevronDown, hint: 'Single choice from a dropdown' },
    { value: '2', label: 'Text', icon: AlignLeft, hint: 'Free text input, no options needed' },
    { value: '3', label: 'Checkbox', icon: CheckSquare, hint: 'Multiple choices from options' },
];

export interface CreateQuestionProps {
    onSuccess: () => void;
}

export interface EditQuestionProps {
    question: Question;
    onSuccess: () => void;
}

export interface QuestionShowProps {
    question: Question;
    [key: string]: unknown;
}
