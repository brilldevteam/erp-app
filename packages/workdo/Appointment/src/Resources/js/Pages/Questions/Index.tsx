import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, HelpCircle as HelpCircleIcon } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import NoRecordsFound from '@/components/no-records-found';
import Create from './Create';
import EditQuestion from './Edit';
import QuestionCardItem from '../../components/QuestionCardItem';
import { Question, QuestionsIndexProps, QuestionFilters, QuestionModalState } from './types';

export default function Index() {
    const { t } = useTranslation();
    const { questions, stats, auth } = usePage<QuestionsIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<QuestionFilters>({
        question_name: urlParams.get('question_name') || '',
        question_type: urlParams.get('question_type') || '',
        required_answer: urlParams.get('required_answer') || '',
        enabled: urlParams.get('enabled') || '',
    });

    const [perPage] = useState(urlParams.get('per_page') || '9');
    const [modalState, setModalState] = useState<QuestionModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    const [showFilters, setShowFilters] = useState(false);

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'appointment.questions.destroy',
        defaultMessage: t('Are you sure you want to delete this question?')
    });

    const handleFilter = () => {
        router.get(route('appointment.questions.index'), { ...filters, per_page: perPage }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({
            question_name: '',
            question_type: '',
            required_answer: '',
            enabled: '',
        });
        router.get(route('appointment.questions.index'), { per_page: perPage });
    };

    const openModal = (mode: 'add' | 'edit', data: Question | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Appointment'), url: route('appointment.index') },
                { label: t('Questions') },
            ]}
            pageTitle={t('Manage Questions')}
            pageActions={
                <TooltipProvider>
                    {auth.user?.permissions?.includes('create-questions') && (
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button size="sm" onClick={() => openModal('add')}>
                                    <Plus className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('Create')}</p>
                            </TooltipContent>
                        </Tooltip>
                    )}
                </TooltipProvider>
            }
        >
            <Head title={t('Questions')} />

            {/* Main Content Card */}
            <Card className="shadow-sm">
                {/* Search & Controls Header */}
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-muted/40">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.question_name}
                                    onChange={(value) => setFilters({ ...filters, question_name: value })}
                                    onSearch={handleFilter}
                                    placeholder={t('Search questions...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <PerPageSelector
                                    routeName="appointment.questions.index"
                                    filters={{ ...filters }}
                                    defaultValue="9"
                                    options={[
                                        { value: '9', label: t('9 per page') },
                                        { value: '12', label: t('12 per page') },
                                        { value: '18', label: t('18 per page') },
                                        { value: '24', label: t('24 per page') },
                                    ]}
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {(() => {
                                        const activeFilters = [filters.question_type, filters.required_answer, filters.enabled].filter(Boolean).length;
                                        return activeFilters > 0 && (
                                            <span className="absolute -top-2 -end-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">
                                                {activeFilters}
                                            </span>
                                        );
                                    })()}
                                </div>
                            </div>
                        </div>
                    </div>
                </CardContent>

                {/* Advanced Filters */}
                {showFilters && (
                    <CardContent className="p-6 bg-muted/20 border-b">
                        <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            <div>
                                <label className="block text-sm font-medium text-foreground mb-2">{t('Question Type')}</label>
                                <Select value={filters.question_type || 'all'} onValueChange={(v) => setFilters({ ...filters, question_type: v === 'all' ? '' : v })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All Types')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Types')}</SelectItem>
                                        <SelectItem value="0">{t('Radio')}</SelectItem>
                                        <SelectItem value="1">{t('Dropdown')}</SelectItem>
                                        <SelectItem value="2">{t('Text')}</SelectItem>
                                        <SelectItem value="3">{t('Checkbox')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-foreground mb-2">{t('Required')}</label>
                                <Select value={filters.required_answer || 'all'} onValueChange={(v) => setFilters({ ...filters, required_answer: v === 'all' ? '' : v })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All')}</SelectItem>
                                        <SelectItem value="1">{t('Yes')}</SelectItem>
                                        <SelectItem value="0">{t('No')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-foreground mb-2">{t('Status')}</label>
                                <Select value={filters.enabled || 'all'} onValueChange={(v) => setFilters({ ...filters, enabled: v === 'all' ? '' : v })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All')}</SelectItem>
                                        <SelectItem value="1">{t('Active')}</SelectItem>
                                        <SelectItem value="0">{t('Inactive')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="flex items-end gap-2">
                                <Button onClick={handleFilter} size="sm">{t('Apply')}</Button>
                                <Button variant="outline" onClick={clearFilters} size="sm">{t('Clear')}</Button>
                            </div>
                        </div>
                    </CardContent>
                )}

                {/* Stats Bar */}
                <CardContent className="px-6 py-3 border-b bg-card">
                    <div className="flex items-center gap-6 flex-wrap">
                        <div className="flex items-center gap-1.5">
                            <span className="text-xs text-muted-foreground">{t('Total')}:</span>
                            <span className="text-sm font-semibold text-foreground">{stats.total}</span>
                        </div>
                        <div className="w-px h-4 bg-border" />
                        <div className="flex items-center gap-1.5">
                            <span className="w-2 h-2 rounded-full bg-green-500" />
                            <span className="text-xs text-muted-foreground">{t('Active')}:</span>
                            <span className="text-sm font-semibold text-green-600 dark:text-green-400">{stats.active}</span>
                        </div>
                        <div className="flex items-center gap-1.5">
                            <span className="w-2 h-2 rounded-full bg-red-400" />
                            <span className="text-xs text-muted-foreground">{t('Inactive')}:</span>
                            <span className="text-sm font-semibold text-red-600 dark:text-red-400">{stats.inactive}</span>
                        </div>
                        <div className="w-px h-4 bg-border" />
                        <div className="flex items-center gap-1.5">
                            <span className="w-2 h-2 rounded-full bg-amber-400" />
                            <span className="text-xs text-muted-foreground">{t('Required')}:</span>
                            <span className="text-sm font-semibold text-amber-600 dark:text-amber-400">{stats.required}</span>
                        </div>
                        <div className="flex items-center gap-1.5">
                            <span className="w-2 h-2 rounded-full bg-muted-foreground/40" />
                            <span className="text-xs text-muted-foreground">{t('Optional')}:</span>
                            <span className="text-sm font-semibold text-muted-foreground">{stats.optional}</span>
                        </div>
                    </div>
                </CardContent>

                {/* Question Cards */}
                <CardContent className="p-4">
                    {(questions?.data || []).length === 0 ? (
                        <NoRecordsFound
                            icon={HelpCircleIcon}
                            title={t('No questions found')}
                            description={t('Get started by creating your first question.')}
                            hasFilters={!!(filters.question_name || filters.question_type || filters.required_answer || filters.enabled)}
                            onClearFilters={clearFilters}
                            createPermission="create-questions"
                            onCreateClick={() => openModal('add')}
                            createButtonText={t('Create Question')}
                            className="h-auto"
                        />
                    ) : (
                        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                            {(questions?.data || []).map((question: Question) => (
                                <QuestionCardItem
                                    key={question.id}
                                    question={question}
                                    auth={auth}
                                    openModal={openModal}
                                    openDeleteDialog={openDeleteDialog}
                                />
                            ))}
                        </div>
                    )}
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="px-4 py-2 border-t bg-muted/30">
                    <Pagination
                        data={questions || { data: [], links: [], meta: {} }}
                        routeName="appointment.questions.index"
                        filters={{ ...filters, per_page: perPage }}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' &&
                    <Create onSuccess={closeModal} />
                }
                {modalState.mode === 'edit' && modalState.data && (
                    <EditQuestion
                        question={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Question')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
