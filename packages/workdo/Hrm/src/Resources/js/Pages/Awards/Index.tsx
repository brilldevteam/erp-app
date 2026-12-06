import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Eye, Tag as TagIcon,FileImage, User as UserIcon, Trophy, Award as CupIcon } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import Create from './Create';
import EditAward from './Edit';
import View from './View';

import NoRecordsFound from '@/components/no-records-found';
import { Award, AwardsIndexProps, AwardFilters, AwardModalState } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';

export default function Index() {
    const { t } = useTranslation();
    const { awards, auth, employees, awardTypes } = usePage<AwardsIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);
    
    const [filters, setFilters] = useState<AwardFilters>({
        name: urlParams.get('name') || '',
        employee_id: urlParams.get('employee_id') || '',
        award_type_id: urlParams.get('award_type_id') || '',
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');

    const [modalState, setModalState] = useState<AwardModalState>({
        isOpen: false,
        mode: '',
        data: null
    });
    const [viewingItem, setViewingItem] = useState<Award | null>(null);

    const [showFilters, setShowFilters] = useState(false);

    // Auto-show filters panel when filters are applied from URL
    useEffect(() => {
        const hasFilters = urlParams.get('employee_id') || urlParams.get('award_type_id');
        if (hasFilters) {
            setShowFilters(true);
        }
    }, []);



    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'hrm.awards.destroy',
        defaultMessage: t('Are you sure you want to delete this award?')
    });

    const handleFilter = () => {
        router.get(route('hrm.awards.index'), {...filters, per_page: perPage, sort: sortField, direction: sortDirection}, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('hrm.awards.index'), {...filters, per_page: perPage, sort: field, direction}, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({
            name: '',
            employee_id: '',
            award_type_id: '',
        });
        router.get(route('hrm.awards.index'), {per_page: perPage});
    };

    const openModal = (mode: 'add' | 'edit', data: Award | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const isCurrentMonth = (awardDate: string) => {
        if (!awardDate) return false;
        const awardMonth = new Date(awardDate);
        const currentDate = new Date();
        return awardMonth.getMonth() === currentDate.getMonth() && 
               awardMonth.getFullYear() === currentDate.getFullYear();
    };

    const getCurrentMonthAwards = () => {
        return awards?.data?.filter(award => isCurrentMonth(award.award_date)) || [];
    };

    const getOtherAwards = () => {
        return awards?.data?.filter(award => !isCurrentMonth(award.award_date)) || [];
    };

    const renderAwardBox = (award: Award, index: number) => {
        const employee = award.employee;
        const badgeColors = ['bg-purple-100 text-purple-700', 'bg-cyan-100 text-cyan-700', 'bg-blue-100 text-blue-700'];
        const colorIndex = index % 3;
        
        return (
            <div
                key={award.id}
                className="bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-700 rounded-lg overflow-hidden hover:shadow-md transition-shadow flex flex-col h-full"
            >
                {/* Top Header with Award Type and Date */}
                <div className="flex items-center justify-between px-5 pt-4 pb-3">
                    <div className="flex items-center gap-2">
                        <span className={`inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold ${badgeColors[colorIndex]}`}>
                            {award.award_type?.name || t('Award')}
                        </span>
                        {isCurrentMonth(award.award_date) && (
                            <CupIcon className="h-4 w-4 text-yellow-500" />
                        )}
                    </div>
                    <span className="text-xs text-gray-600 dark:text-gray-400 font-medium flex items-center gap-1">
                         {award.award_date ? formatDate(award.award_date) : '-'}
                    </span>
                </div>

                {/* Divider */}
                <div className="px-5 py-2">
                    <div className="h-px bg-gray-100 dark:bg-slate-700"></div>
                </div>

                {/* Employee Info Section */}
                <div className="px-5 py-4">
                    <div className="flex gap-3 items-center">
                        {/* Avatar */}
                        <div className="w-16 h-16 rounded-full overflow-hidden bg-gray-200 dark:bg-slate-700 border-2 border-gray-300 dark:border-slate-600 flex items-center justify-center flex-shrink-0">
                            {employee?.avatar ? (
                                <img
                                    src={getImagePath(employee.avatar)}
                                    alt={employee.name}
                                    className="w-full h-full object-cover"
                                />
                            ) : (
                                <span className="text-lg font-bold text-gray-600 dark:text-gray-400">{employee?.name?.charAt(0)}</span>
                            )}
                        </div>
                        {/* Info */}
                        <div className="flex-1 min-w-0">
                            <p className="font-semibold text-sm text-gray-900 dark:text-white">{employee?.name || '-'}</p>
                            <p className="text-xs text-gray-600 dark:text-gray-400 truncate">{employee?.email || '-'}</p>
                            <div className="mt-2 flex items-center gap-2 flex-wrap">
                                {(award as any)?.employee_data?.designation?.designation_name && (
                                    <div className="flex items-center gap-1">
                                        <span className="text-xs text-gray-500 dark:text-gray-400 font-medium">{t('Designation')}:</span>
                                        <span className="text-xs text-gray-700 dark:text-gray-300">{(award as any).employee_data.designation.designation_name}</span>
                                    </div>
                                )}
                                {(award as any)?.employee_data?.department?.department_name && (
                                    <div className="flex items-center gap-1">
                                        <span className="text-xs text-gray-500 dark:text-gray-400 font-medium">{t('Department')}:</span>
                                        <span className="text-xs text-gray-700 dark:text-gray-300">{(award as any).employee_data.department.department_name}</span>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                </div>

                {/* Description Section */}
                {award.description && (
                    <>
                        <div className="px-5 py-2">
                            <div className="h-px bg-gray-100 dark:bg-slate-700"></div>
                        </div>
                        <div className="px-5 py-3">
                            <p className="text-xs text-gray-700 dark:text-gray-300 line-clamp-2 leading-relaxed">{award.description}</p>
                        </div>
                    </>
                )}

                {/* Actions Footer */}
                <div className="mt-auto px-5 py-3 flex gap-2 justify-center items-center bg-gray-50 dark:bg-slate-700 border-t border-gray-100 dark:border-slate-600">
                    <TooltipProvider>
                        {award.certificate && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" asChild className="h-8 w-8 p-0 text-purple-600 hover:text-purple-700">
                                        <a href={getImagePath(award.certificate)} target="_blank" rel="noreferrer">
                                            <FileImage className="h-4 w-4" />
                                        </a>
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Certificate')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('view-awards') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => setViewingItem(award)} className="h-8 w-8 p-0 text-green-600 hover:text-green-700">
                                        <Eye className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('View')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('edit-awards') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', award)} className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700">
                                        <EditIcon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Edit')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('delete-awards') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(award.id)}
                                        className="h-8 w-8 p-0 text-red-600 hover:text-red-700"
                                    >
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Delete')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                    </TooltipProvider>
                </div>
            </div>
        );
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('HRM'), url: route('hrm.index') },
                {label: t('Recognition')},
                {label: t('Awards')}
            ]}
            pageTitle={t('Manage Awards')}
            pageActions={
                <TooltipProvider>
                    {auth.user?.permissions?.includes('create-awards') && (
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
            <Head title={t('Awards')} />

            {/* Main Content Card */}
            <div className="bg-white dark:bg-slate-900 rounded-lg border border-gray-200 dark:border-slate-700 shadow-sm">
                {/* Search & Controls Header */}
                <div className="p-3 sm:p-4 lg:p-6 border-b bg-white dark:bg-slate-900 dark:border-slate-700">
                    <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                        <div className="flex-1 min-w-0">
                            <SearchInput
                                value={filters.name}
                                onChange={(value) => setFilters({...filters, name: value})}
                                onSearch={handleFilter}
                                placeholder={t('Search Employee...')}
                                className="w-full"
                            />
                        </div>
                        <div className="flex items-center gap-2 flex-shrink-0">
                            <PerPageSelector
                                routeName="hrm.awards.index"
                                filters={{...filters}}
                                className="w-28 sm:w-32"
                            />
                            <div className="relative">
                                <FilterButton
                                    showFilters={showFilters}
                                    onToggle={() => setShowFilters(!showFilters)}
                                />
                            </div>
                        </div>
                    </div>
                </div>

                {/* Advanced Filters */}
                {showFilters && (
                    <div className="p-3 sm:p-4 lg:p-6 bg-gray-50 dark:bg-slate-800 border-b dark:border-slate-700">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Employee')}</label>
                                <Select value={filters.employee_id || 'all'} onValueChange={(value) => setFilters({...filters, employee_id: value === 'all' ? '' : value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All Employees')} />
                                    </SelectTrigger>
                                    <SelectContent searchable={true}>
                                        <SelectItem value="all">{t('All Employees')}</SelectItem>
                                        {employees?.map((employee: any) => (
                                            <SelectItem key={employee.id} value={employee.id.toString()}>
                                                {employee.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Award Type')}</label>
                                <Select value={filters.award_type_id || 'all'} onValueChange={(value) => setFilters({...filters, award_type_id: value === 'all' ? '' : value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All Award Types')} />
                                    </SelectTrigger>
                                    <SelectContent searchable={true}>
                                        <SelectItem value="all">{t('All Award Types')}</SelectItem>
                                        {awardTypes?.map((type: any) => (
                                            <SelectItem key={type.id} value={type.id.toString()}>
                                                {type.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="flex flex-col sm:flex-row items-stretch sm:items-end gap-2">
                                <Button onClick={handleFilter} size="sm" className="w-full sm:w-auto">{t('Apply')}</Button>
                                <Button variant="outline" onClick={clearFilters} size="sm" className="w-full sm:w-auto">{t('Clear')}</Button>
                            </div>
                        </div>
                    </div>
                )}

                {/* Box Content - Grid View */}
                <div className="p-3 sm:p-4 lg:p-6 bg-white dark:bg-slate-900 dark:text-white">
                    {awards?.data && awards.data.length > 0 ? (
                        <>
                            {/* This Month's Spotlight Section */}
                            {getCurrentMonthAwards().length > 0 && (
                                <div className="mb-8">
                                    <div className="flex items-center gap-2 mb-5">
                                        <h2 className="text-lg font-bold text-gray-900 dark:text-white">{t('This Month Spotlight')}</h2>
                                        <Trophy className="h-5 w-5 text-yellow-500" />
                                    </div>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5 gap-4">
                                        {getCurrentMonthAwards().map((award, index) => renderAwardBox(award, index))}
                                    </div>
                                </div>
                            )}

                            {/* Other Awards Section */}
                            {getOtherAwards().length > 0 && (
                                <div>
                                    <h2 className="text-lg font-bold text-gray-900 dark:text-white mb-5">{t('All Awards')}</h2>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5 gap-4">
                                        {getOtherAwards().map((award, index) => renderAwardBox(award, index))}
                                    </div>
                                </div>
                            )}
                        </>
                    ) : (
                        <NoRecordsFound
                            icon={TagIcon}
                            title={t('No Awards found')}
                            description={t('Get started by creating your first Award.')}
                            hasFilters={!!(filters.name || filters.employee_id || filters.award_type_id)}
                            onClearFilters={clearFilters}
                            createPermission="create-awards"
                            onCreateClick={() => openModal('add')}
                            createButtonText={t('Create Award')}
                            className="h-auto"
                        />
                    )}
                </div>

                {/* Pagination Footer */}
                <div className="px-2 sm:px-4 py-2 border-t bg-white dark:bg-slate-900 dark:border-slate-700 dark:text-white overflow-x-auto">
                    <Pagination
                        data={awards || { data: [], links: [], meta: {} }}
                        routeName="hrm.awards.index"
                        filters={{...filters, per_page: perPage}}
                    />
                </div>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditAward
                        award={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>



            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View award={viewingItem} />}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Award')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />

        </AuthenticatedLayout>
    );
}
