import { useState } from 'react';
import { Head, usePage, useForm, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages'; 
import { usePageButtons } from '@/hooks/usePageButtons';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { MultiSelectEnhanced } from '@/components/ui/multi-select-enhanced';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { DatePicker } from '@/components/ui/date-picker';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { formatCurrency, formatDate, downloadFile } from '@/utils/helpers';
import { getImagePath } from '@/utils/helpers';
import { Plus, Trash2, Edit, FolderKanban, Kanban, List, Bug, CheckSquare, Calendar, Activity, Image, File, FileText, Video, Music, Download, Eye, HardHat, MapPin, ExternalLink, BarChart3, ArrowLeft } from "lucide-react";
import { Slider } from "@/components/ui/slider";
import { DataTable } from "@/components/ui/data-table";
import NoRecordsFound from '@/components/no-records-found';
import InputError from '@/components/ui/input-error';
import { LineChart } from '@/components/charts/LineChart';

import MediaPicker from "@/components/MediaPicker";
import { useFormFields } from '@/hooks/useFormFields';
import { LocationQrCode } from '@/components/location-qr-code';
import { formatCountryAddressLines } from '@/types/address';
import { ProjectPropertyFields } from './ProjectPropertyFields';
import { ProjectPropertyInformation, emptyProjectPropertyInformation } from './types';
import { ProjectCategory } from './types';
import { ProjectCategoryField } from './ProjectCategoryField';
import MilestoneView from './MilestoneView';



interface Project {
    id: number;
    name: string;
    category?: ProjectCategory;
    description?: string;
    budget?: number;
    start_date?: string;
    end_date?: string;
    status: 'Ongoing' | 'Onhold' | 'Finished';
    property_information?: ProjectPropertyInformation | null;
    user: { id: number; name: string; };
    creator: { id: number; name: string; };
    team_members: Array<{ id: number; name: string; }>;
    clients: Array<{ id: number; name: string; }>;
    milestones: Array<{
        id: number;
        title: string;
        cost?: number;
        start_date?: string;
        end_date?: string;
        summary?: string;
        status: string;
        progress: number;
    }>;
}

interface ShowProps {
    project: Project;
    teamMembers: Array<{ id: number; name: string; }>;
    available_clients: Array<{ id: number; name: string; }>;
    projectStats: {
        taskCount: number;
        bugCount: number;
        daysLeft: number;
        budget: number;
    };
    chartData: Array<{ name: string; [key: string]: any; }>;
    chartLines: Array<{ dataKey: string; color: string; name: string; }>;
    activityLogs: Array<{
        id: number;
        log_type: string;
        remark: string;
        created_at: string;
        user: { id: number; name: string; };
    }>;
    projectFiles: Array<{
        id: number;
        file_name: string;
        file_path: string;
    }>;
    projectContracts: Array<{
        id: number;
        type: 'main' | 'subcontractor';
        scope_of_work: string;
        contract_value: number;
        amount_paid: number;
        remaining_balance: number;
        work_start_date: string;
        completion_date: string;
        vendor: { id: number; company_name: string; vendor_code: string };
        parent_contract?: { id: number; vendor?: { id: number; company_name: string } } | null;
    }>;
    auth: {
        user: {
            permissions: string[];
        };
    };
}

export default function Show() {
    const { t } = useTranslation();
    const isRTL = typeof window !== 'undefined' && document.documentElement.dir === 'rtl';
    const { industry } = usePage<any>().props as { industry?: { key: string } };
    const { project, teamMembers, available_clients, projectStats, chartData, chartLines, activityLogs, projectFiles, projectContracts, auth } = usePage<ShowProps>().props;
    const videoHubButtons = usePageButtons('projectShowButtons', { project });
    const spreadsheetButtons = usePageButtons('spreadsheetBtn', { module: 'Projects', id: project.id });
    const businessProcessMappingButtons = usePageButtons('businessProcessMappingBtn', { module: 'Taskly', submodule: 'Projects', id: project.id });
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isClientModalOpen, setIsClientModalOpen] = useState(false);
    const [isMilestoneModalOpen, setIsMilestoneModalOpen] = useState(false);
    const [isEditMilestoneModalOpen, setIsEditMilestoneModalOpen] = useState(false);
    const [isEditProjectModalOpen, setIsEditProjectModalOpen] = useState(false);
    const [isImagesModalOpen, setIsImagesModalOpen] = useState(false);
    const [editingMilestone, setEditingMilestone] = useState<any>(null);
    const [projectEditData, setProjectEditData] = useState<any>(null);
    const [loadingProjectData, setLoadingProjectData] = useState(false);
    const [contractorType, setContractorType] = useState<'main' | 'subcontractor'>('main');

    const [deleteState, setDeleteState] = useState({ isOpen: false, userId: null as number | null, userName: '' });
    const [deleteClientState, setDeleteClientState] = useState({ isOpen: false, clientId: null as number | null, clientName: '' });

    const [milestoneDeleteState, setMilestoneDeleteState] = useState({ isOpen: false, milestoneId: null as number | null });
    const [viewingMilestoneId, setViewingMilestoneId] = useState<number | null>(null);

    const customFields = useFormFields('getCustomFields', { ...project, module: 'Taskly', sub_module: 'Projects', id: project.id }, () => {}, {}, 'view', t);

    const openMilestoneDeleteDialog = (milestoneId: number) => {
        setMilestoneDeleteState({ isOpen: true, milestoneId });
    };

    const closeMilestoneDeleteDialog = () => {
        setMilestoneDeleteState({ isOpen: false, milestoneId: null });
    };

    const openViewMilestone = (milestoneId: number) => {
        setViewingMilestoneId(milestoneId);
    };

    const closeViewMilestone = () => {
        setViewingMilestoneId(null);
    };

    const confirmMilestoneDelete = () => {
        if (milestoneDeleteState.milestoneId) {
            router.delete(route('project.milestones.delete', project.id), {
                data: { id: milestoneDeleteState.milestoneId },
                onSuccess: () => closeMilestoneDeleteDialog()
            });
        }
    };

    const { data, setData, post, processing, errors, reset } = useForm({
        user_ids: [],
    });

    const { data: clientData, setData: setClientData, post: postClient, processing: clientProcessing, errors: clientErrors, reset: resetClient } = useForm({
        client_ids: [],
    });

    const { data: milestoneData, setData: setMilestoneData, post: postMilestone, processing: milestoneProcessing, errors: milestoneErrors, reset: resetMilestone } = useForm({
        title: '',
        cost: '',
        start_date: '',
        end_date: '',
        summary: '',
    });

    const { data: editMilestoneData, setData: setEditMilestoneData, put: putMilestone, processing: editMilestoneProcessing, errors: editMilestoneErrors, reset: resetEditMilestone } = useForm({
        title: '',
        cost: '',
        start_date: '',
        end_date: '',
        summary: '',
        status: 'Incomplete',
        progress: 0,
        milestone_id: null,
    });

    const { data: editProjectData, setData: setEditProjectData, put: putProject, processing: editProjectProcessing, errors: editProjectErrors, reset: resetEditProject } = useForm({
        name: '',
        category: 'general' as ProjectCategory,
        description: '',
        budget: 0,
        start_date: '',
        end_date: '',
        status: 'Ongoing',
        property_information: emptyProjectPropertyInformation(),
    });

    const { data: imagesData, setData: setImagesData, post: postImages, processing: imagesProcessing, errors: imagesErrors, reset: resetImages } = useForm({
        images: [],
    });

    // AI hooks for milestone forms
    const milestoneCreateTitleAI = useFormFields('aiField', milestoneData, setMilestoneData, milestoneErrors, 'create', 'title', 'Title', 'taskly', 'milestone');
    const milestoneCreateSummaryAI = useFormFields('aiField', milestoneData, setMilestoneData, milestoneErrors, 'create', 'summary', 'Summary', 'taskly', 'milestone');
    const milestoneEditTitleAI = useFormFields('aiField', editMilestoneData, setEditMilestoneData, editMilestoneErrors, 'edit', 'title', 'Title', 'taskly', 'milestone');
    const milestoneEditSummaryAI = useFormFields('aiField', editMilestoneData, setEditMilestoneData, editMilestoneErrors, 'edit', 'summary', 'Summary', 'taskly', 'milestone');

    const openEditProjectModal = async () => {
        if (!auth.user?.permissions?.includes('edit-project')) {
            return;
        }

        setLoadingProjectData(true);
        try {
            const response = await axios.get(route('project.edit', project.id));
            const projectData = response.data.project;

            setProjectEditData(projectData);
            setEditProjectData({
                name: projectData.name || '',
                category: projectData.category || 'general',
                description: projectData.description || '',
                budget: projectData.budget || 0,
                start_date: projectData.start_date || '',
                end_date: projectData.end_date || '',
                status: projectData.status || 'Ongoing',
                property_information: { ...emptyProjectPropertyInformation(), ...(projectData.property_information || {}) },
            });
            setIsEditProjectModalOpen(true);
        } catch (error) {
            console.error('Failed to fetch project data:', error);
        } finally {
            setLoadingProjectData(false);
        }
    };

    useFlashMessages();

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('project.invite', project.id), {
            onSuccess: () => {
                setIsModalOpen(false);
                reset();
            }
        });
    };

    const handleClientSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        postClient(route('project.invite-client', project.id), {
            onSuccess: () => {
                setIsClientModalOpen(false);
                resetClient();
            }
        });
    };

    const handleMilestoneSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        postMilestone(route('project.milestones.store', project.id), {
            onSuccess: () => {
                setIsMilestoneModalOpen(false);
                resetMilestone();
            }
        });
    };

    const openEditMilestone = (milestone: any) => {
        setEditingMilestone(milestone);
        setEditMilestoneData({
            title: milestone.title,
            cost: milestone.cost || '',
            start_date: milestone.start_date || '',
            end_date: milestone.end_date || '',
            summary: milestone.summary || '',
            status: milestone.status || 'Incomplete',
            progress: milestone.progress || 0,
            milestone_id: milestone.id,
        });
        setIsEditMilestoneModalOpen(true);
    };

    const handleEditMilestoneSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        putMilestone(route('project.milestones.update', project.id), {
            onSuccess: () => {
                setIsEditMilestoneModalOpen(false);
                resetEditMilestone();
                setEditingMilestone(null);
            }
        });
    };

    const handleEditProjectSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        putProject(route('project.update', project.id), {
            onSuccess: () => {
                setIsEditProjectModalOpen(false);
                resetEditProject();
                setProjectEditData(null);
            }
        });
    };



    const openDeleteDialog = (userId: number, userName: string) => {
        setDeleteState({ isOpen: true, userId, userName });
    };

    const closeDeleteDialog = () => {
        setDeleteState({ isOpen: false, userId: null, userName: '' });
    };

    const confirmDelete = () => {
        if (deleteState.userId) {
            router.delete(route('project.delete-member', project.id), {
                data: { user_id: deleteState.userId },
                onSuccess: () => closeDeleteDialog()
            });
        }
    };

    const openDeleteClientDialog = (clientId: number, clientName: string) => {
        setDeleteClientState({ isOpen: true, clientId, clientName });
    };

    const closeDeleteClientDialog = () => {
        setDeleteClientState({ isOpen: false, clientId: null, clientName: '' });
    };

    const confirmDeleteClient = () => {
        if (deleteClientState.clientId) {
            router.delete(route('project.delete-client', project.id), {
                data: { client_id: deleteClientState.clientId },
                onSuccess: () => closeDeleteClientDialog()
            });
        }
    };

    const actionButtons = (
        <>
            <Button
                variant="outline"
                size="sm"
                onClick={() => router.visit(route('project.index'))}
            >
                <ArrowLeft className="h-4 w-4" />
                <span className="hidden sm:inline">{t('Back')}</span>
            </Button>
            {industry?.key === 'construction' && auth.user?.permissions?.includes('manage-project-boq') && (
                <Button variant="outline" size="sm" onClick={() => router.get(route('project.boq', project.id))}>
                    <span>{t('BOQ and claims')}</span>
                </Button>
            )}
            {project.category === 'production' && auth.user?.permissions?.some(permission => [
                'view-video-production',
                'view-video-production-dashboard',
                'manage-video-production',
                'manage-video-production-settings',
            ].includes(permission)) && (
                <Button size="sm" onClick={() => router.get(route('video-production.dashboard', project.id))}>
                    <Video className="h-4 w-4" />
                    {t('Production')}
                </Button>
            )}
            <TooltipProvider>
                {videoHubButtons.map((button) => (
                    <div key={button.id} className="flex-shrink-0">
                        {button.component}
                    </div>
                ))}
                {spreadsheetButtons.map((button) => (
                    <div key={button.id} className="flex-shrink-0">
                        {button.component}
                    </div>
                ))}
                {businessProcessMappingButtons.map((button) => (
                    <div key={button.id} className="flex-shrink-0">
                        {button.component}
                    </div>
                ))}

                {auth.user?.permissions?.includes('manage-project-task') && (
                    <Tooltip delayDuration={0}>
                        <TooltipTrigger asChild>
                            <Button size="sm"  variant="outline" onClick={() => router.get(route('project.tasks.calendar', project.id))} className="flex-shrink-0">
                                <Calendar className="h-4 w-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            <p>{t('Calendar View')}</p>
                        </TooltipContent>
                    </Tooltip>
                )}

                {auth.user?.permissions?.includes('manage-project-task') && (
                    <Tooltip delayDuration={0}>
                        <TooltipTrigger asChild>
                            <Button size="sm" variant="outline" onClick={() => router.get(route('project.gantt', project.id))} className="flex-shrink-0">
                                <BarChart3 className="h-4 w-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            <p>{t('Gantt Chart')}</p>
                        </TooltipContent>
                    </Tooltip>
                )}

                {auth.user?.permissions?.includes('manage-project-task') && (
                    <Tooltip delayDuration={0}>
                        <TooltipTrigger asChild>
                            <Button size="sm" onClick={() => router.get(route('project.tasks.kanban', project.id))} className="flex-shrink-0">
                                <Kanban className="h-4 w-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            <p>{t('Task Kanban')}</p>
                        </TooltipContent>
                    </Tooltip>
                )}

                {auth.user?.permissions?.includes('manage-project-bug') && (
                    <Tooltip delayDuration={0}>
                        <TooltipTrigger asChild>
                            <Button size="sm" onClick={() => router.get(route('project.bugs.kanban', project.id))} className="flex-shrink-0">
                                <Bug className="h-4 w-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            <p>{t('Bug')}</p>
                        </TooltipContent>
                    </Tooltip>
                )}
            </TooltipProvider>
        </>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Project'), url: route('project.dashboard.index')},
                { label: t('Projects'), url: route('project.index') },
                { label: project.name }
            ]}
            pageTitle={project.name}
            pageActions={
                <div className="hidden sm:flex gap-2 overflow-x-auto overflow-y-hidden pb-1 scrollbar-hide">
                    {actionButtons}
                </div>
            }
        >
            <Head title={project.name} />

            <div className="flex sm:hidden flex-wrap gap-2 mb-4 w-full">
                {actionButtons}
            </div>

            {/* Project Summary */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <Card className="shadow-sm">
                    <CardHeader className="p-6 border-b bg-gray-50/50 dark:bg-white/5">
                        <CardTitle className="text-lg flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <FolderKanban className="h-5 w-5 text-blue-600 dark:text-blue-300" />
                                {t('Project Details')}
                            </div>
                            <TooltipProvider>
                                {auth.user?.permissions?.includes('edit-project') && (
                                    <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={openEditProjectModal}
                                            disabled={loadingProjectData}
                                            className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300"
                                        >
                                            <Edit className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Edit')}</p>
                                    </TooltipContent>
                                </Tooltip>
                                )}
                            </TooltipProvider>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-6">
                        <div className="space-y-4">
                            <div className="flex justify-between items-start">
                                <span className="text-sm font-medium text-gray-600 dark:text-slate-300 min-w-0 flex-shrink-0">{t('Status')}</span>
                                <span className={`text-sm px-2 py-1 rounded-full text-right ${
                                    project.status === 'Finished' ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' :
                                    project.status === 'Ongoing' ? 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300' :
                                    'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300'
                                }`}>
                                    {t(project.status)}
                                </span>
                            </div>
                            <div className="flex justify-between items-start">
                                <span className="text-sm font-medium text-gray-600 dark:text-slate-300 min-w-0 flex-shrink-0">{t('Start Date')}</span>
                                <span className="text-sm text-gray-900 dark:text-slate-100 text-right">{project.start_date ? formatDate(project.start_date) : '-'}</span>
                            </div>
                            <div className="flex justify-between items-start">
                                <span className="text-sm font-medium text-gray-600 dark:text-slate-300 min-w-0 flex-shrink-0">{t('End Date')}</span>
                                <span className={`text-sm text-right ${
                                    project.end_date && new Date(project.end_date) < new Date() ? 'text-red-600 dark:text-red-300' : 'text-gray-900 dark:text-slate-100'
                                }`}>{project.end_date ? formatDate(project.end_date) : '-'}</span>
                            </div>
                            {/* Custom Fields */}
                            {customFields.length > 0 && (
                                <div className="pt-4 border-t border-gray-100 dark:border-white/10">
                                    <div className="grid grid-cols-1 gap-4">
                                        {customFields.map((field, index) => (
                                            <div key={index} className="flex justify-between items-start">
                                                <span className="text-sm font-medium text-gray-600 dark:text-slate-300 min-w-0 flex-shrink-0">{field.label}</span>
                                                <span className="text-sm text-gray-900 dark:text-slate-100 text-right max-w-xs break-words">
                                                    {field.component}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                            {project.description && (
                                <div className="pt-2 border-t border-gray-100 dark:border-white/10">
                                    <span className="text-sm font-medium text-gray-600 dark:text-slate-300 block mb-2">{t('Description')}</span>
                                    <p className="text-sm text-gray-900 dark:text-slate-100 leading-relaxed">{project.description}</p>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <Card className="shadow-sm">
                    <CardHeader className="p-6 border-b bg-gray-50/50 dark:bg-white/5">
                        <CardTitle className="text-lg flex items-center gap-2">
                            <FolderKanban className="h-5 w-5 text-blue-600 dark:text-blue-300" />
                            {t('Project Overview')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-6">
                        <div className="grid grid-cols-2 gap-4">
                            <div className={`text-center p-4 bg-blue-50 dark:bg-blue-950/40 rounded-lg border border-blue-100 dark:border-blue-800/60 relative ${auth.user?.permissions?.includes('manage-project-task') ? 'cursor-pointer' : ''}`} onClick={() => auth.user?.permissions?.includes('manage-project-task') && router.get(route('project.tasks.index', { project_id: project.id }))}>
                                <div className="text-2xl font-bold text-blue-600 dark:text-blue-300">{projectStats.taskCount}</div>
                                <div className="text-sm font-medium text-gray-600 dark:text-slate-300">{t('Tasks')}</div>
                                <TooltipProvider>
                                    <Tooltip delayDuration={0}>
                                        <TooltipTrigger asChild>
                                            <div className="absolute top-2 right-2">
                                                <CheckSquare className="h-4 w-4 text-blue-600 dark:text-blue-300" />
                                            </div>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            <p>{t('View Tasks')}</p>
                                        </TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                            </div>
                            <div className={`text-center p-4 bg-red-50 dark:bg-red-950/40 rounded-lg border border-red-100 dark:border-red-800/60 relative ${auth.user?.permissions?.includes('manage-project-bug') ? 'cursor-pointer' : ''}`} onClick={() => auth.user?.permissions?.includes('manage-project-bug') && router.get(route('project.bugs.index', { project_id: project.id }))}>
                                <div className="text-2xl font-bold text-red-600 dark:text-red-300">{projectStats.bugCount}</div>
                                <div className="text-sm font-medium text-gray-600 dark:text-slate-300">{t('Bug')}</div>
                                <TooltipProvider>
                                    <Tooltip delayDuration={0}>
                                        <TooltipTrigger asChild>
                                            <div className="absolute top-2 right-2">
                                                <Bug className="h-4 w-4 text-red-600 dark:text-red-300" />
                                            </div>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            <p>{t('View Bug')}</p>
                                        </TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                            </div>
                            <div className="text-center p-4 bg-green-50 dark:bg-green-950/40 rounded-lg border border-green-100 dark:border-green-800/60">
                                <div className="text-2xl font-bold text-green-600 dark:text-green-300">{Math.round(projectStats.daysLeft)}</div>
                                <div className="text-sm font-medium text-gray-600 dark:text-slate-300">{t('Days Left')}</div>
                            </div>
                            <div className="text-center p-4 bg-yellow-50 dark:bg-yellow-950/40 rounded-lg border border-yellow-100 dark:border-yellow-800/60">
                                <div className="text-2xl font-bold text-yellow-600 dark:text-yellow-300">{formatCurrency(projectStats.budget)}</div>
                                <div className="text-sm font-medium text-gray-600 dark:text-slate-300">{t('Budget')}</div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card className="mb-6 shadow-sm">
                <CardHeader className="border-b bg-gray-50/50 dark:bg-white/5 p-6">
                    <CardTitle className="flex items-center gap-2 text-lg">
                        <MapPin className="h-5 w-5 text-blue-600 dark:text-blue-300" />
                        {t('Project Property Information')}
                    </CardTitle>
                </CardHeader>
                <CardContent className="p-6">
                    {project.property_information ? (
                        <div className="grid grid-cols-1 gap-6 md:grid-cols-[minmax(0,1fr)_10rem]">
                            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                <div>
                                    <span className="block text-sm font-medium text-gray-600 dark:text-slate-300">{t('Property Address')}</span>
                                    <div className="mt-1 space-y-1 text-sm text-gray-900 dark:text-slate-100">
                                        {formatCountryAddressLines(project.property_information, t).map((line, index) => <p key={index}>{line}</p>)}
                                    </div>
                                </div>
                                <div className="space-y-4">
                                    <div>
                                        <span className="block text-sm font-medium text-gray-600 dark:text-slate-300">{t('Plot Number')}</span>
                                        <span className="text-sm text-gray-900 dark:text-slate-100">{project.property_information.plot_number}</span>
                                    </div>
                                    <div>
                                        <span className="block text-sm font-medium text-gray-600 dark:text-slate-300">{t('Property Number')}</span>
                                        <span className="text-sm text-gray-900 dark:text-slate-100">{project.property_information.property_number}</span>
                                    </div>
                                    <div>
                                        <span className="block text-sm font-medium text-gray-600 dark:text-slate-300">{t('Location Map Link')}</span>
                                        <a
                                            href={project.property_information.location_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="mt-1 inline-flex max-w-full items-center gap-1 break-all text-sm text-blue-600 dark:text-blue-300 hover:underline"
                                        >
                                            {project.property_information.location_url}
                                            <ExternalLink className="h-3.5 w-3.5 shrink-0" />
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <LocationQrCode url={project.property_information.location_url} className="self-start" />
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">{t('Not provided')}</p>
                    )}
                </CardContent>
            </Card>



            <div className="grid grid-cols-1 md:grid-cols-9 gap-6">
                <Card className="md:col-span-3">
                    <CardHeader 
                        className="flex flex-row items-center justify-between"
                        style={isRTL ? { flexDirection: 'row' } : undefined}
                    >
                        <CardTitle className="text-xl">{t('Team Members')}</CardTitle>
                        {auth.user?.permissions?.includes('invite-project-member') && (
                        <TooltipProvider>
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => setIsModalOpen(true)}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Create')}</p>
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                        )}
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-2 max-h-48 overflow-y-auto">
                            {project.team_members.map((member) => (
                                <div key={member.id} className="flex items-center justify-between p-2 bg-gray-50 dark:bg-white/5 rounded">
                                    <span className="text-sm">{member.name}</span>
                                    {auth.user?.permissions?.includes('delete-project-member') && (
                                        <TooltipProvider>
                                            <Tooltip delayDuration={0}>
                                                <TooltipTrigger asChild>
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => openDeleteDialog(member.id, member.name)}
                                                        className="h-6 w-6 p-0 text-red-600 dark:text-red-300 hover:text-red-700 dark:hover:text-red-300"
                                                    >
                                                        <Trash2 className="h-3 w-3" />
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    <p>{t('Delete')}</p>
                                                </TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    )}
                                </div>
                            ))}
                            {project.team_members.length === 0 && (
                                <p className="text-sm text-gray-500 dark:text-slate-400">{t('No team members added yet.')}</p>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <Card className="md:col-span-3">
                    <CardHeader 
                        className="flex flex-row items-center justify-between"
                        style={isRTL ? { flexDirection: 'row' } : undefined}
                    >
                        <CardTitle className="text-xl">{t('Clients')}</CardTitle>
                        {auth.user?.permissions?.includes('invite-project-client') && (
                        <TooltipProvider>
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => setIsClientModalOpen(true)}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Create')}</p>
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                        )}
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-2 max-h-48 overflow-y-auto">
                            {project.clients?.map((client) => (
                                <div key={client.id} className="flex items-center justify-between p-2 bg-gray-50 dark:bg-white/5 rounded">
                                    <span className="text-sm">{client.name}</span>
                                    {auth.user?.permissions?.includes('delete-project-client') && (
                                        <TooltipProvider>
                                            <Tooltip delayDuration={0}>
                                                <TooltipTrigger asChild>
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => openDeleteClientDialog(client.id, client.name)}
                                                        className="h-6 w-6 p-0 text-red-600 dark:text-red-300 hover:text-red-700 dark:hover:text-red-300"
                                                    >
                                                        <Trash2 className="h-3 w-3" />
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    <p>{t('Delete')}</p>
                                                </TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    )}
                                </div>
                            ))}
                            {(!project.clients || project.clients.length === 0) && (
                                <p className="text-sm text-gray-500 dark:text-slate-400">{t('No clients added yet.')}</p>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <Card className="md:col-span-3">
                    <CardHeader>
                        <CardTitle className="text-xl">{t('Progress')}</CardTitle>
                    </CardHeader>
                    <CardContent className="px-0 py-4">
                        <LineChart
                            data={chartData || []}
                            dataKey=""
                            xAxisKey="name"
                            height={200}
                            showGrid={false}
                            lines={chartLines || []}
                            margin={{ left: 0, right: 0, top: 5, bottom: 5 }}
                        />
                    </CardContent>
                </Card>
            </div>

            {auth.user?.permissions?.includes('manage-project-contractors') && (
                <Card className="mt-6 shadow-sm">
                    <CardHeader className="space-y-4 border-b bg-gray-50/50 dark:bg-white/5 p-6">
                        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                            <CardTitle className="flex items-center gap-2 text-xl">
                                <HardHat className="h-5 w-5 text-amber-600 dark:text-amber-300" />
                                {t('Contractors')}
                            </CardTitle>
                            <Button size="sm" variant="outline" onClick={() => router.get(route('project.contractors.index'), { project_id: project.id, type: contractorType })}>
                                {t('Manage Contractors')}
                            </Button>
                        </div>
                        <div className="flex border-b">
                            {(['main', 'subcontractor'] as const).map((type) => (
                                <button
                                    key={type}
                                    type="button"
                                    onClick={() => setContractorType(type)}
                                    className={`border-b-2 px-4 py-2 text-sm font-medium ${contractorType === type ? 'border-primary text-primary' : 'border-transparent text-muted-foreground'}`}
                                >
                                    {type === 'main' ? t('Main Contractors') : t('Subcontractors')}
                                </button>
                            ))}
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {(projectContracts || []).filter((contract) => contract.type === contractorType).length > 0 ? (
                            <>
                                <div className="hidden overflow-x-auto md:block">
                                    <table className="w-full text-sm">
                                        <thead className="border-b bg-muted/30 text-left">
                                            <tr>
                                                {[t('Contractor Name'), t('Scope of Work'), t('Contract Value'), t('Amount Paid'), t('Remaining Balance'), t('Work Start Date'), t('Completion Date')].map((heading) => (
                                                    <th key={heading} className="whitespace-nowrap px-4 py-3 font-medium">{heading}</th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {projectContracts.filter((contract) => contract.type === contractorType).map((contract) => (
                                                <tr key={contract.id} className="border-b last:border-0">
                                                    <td className="px-4 py-3 font-medium">{contract.vendor?.company_name ?? t('Vendor removed')}</td>
                                                    <td className="px-4 py-3">{contract.scope_of_work}</td>
                                                    <td className="whitespace-nowrap px-4 py-3">{formatCurrency(contract.contract_value)}</td>
                                                    <td className="whitespace-nowrap px-4 py-3">{formatCurrency(contract.amount_paid)}</td>
                                                    <td className={`whitespace-nowrap px-4 py-3 font-medium ${contract.remaining_balance < 0 ? 'text-destructive' : ''}`}>{formatCurrency(contract.remaining_balance)}</td>
                                                    <td className="whitespace-nowrap px-4 py-3">{formatDate(contract.work_start_date)}</td>
                                                    <td className="whitespace-nowrap px-4 py-3">{formatDate(contract.completion_date)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <div className="grid gap-3 p-3 md:hidden">
                                    {projectContracts.filter((contract) => contract.type === contractorType).map((contract) => (
                                        <div key={contract.id} className="space-y-3 rounded-lg border p-4">
                                            <div><p className="font-semibold">{contract.vendor?.company_name ?? t('Vendor removed')}</p><p className="text-sm text-muted-foreground">{contract.scope_of_work}</p></div>
                                            <div className="grid grid-cols-2 gap-3 text-sm">
                                                <div><p className="text-muted-foreground">{t('Contract Value')}</p><p>{formatCurrency(contract.contract_value)}</p></div>
                                                <div><p className="text-muted-foreground">{t('Amount Paid')}</p><p>{formatCurrency(contract.amount_paid)}</p></div>
                                                <div><p className="text-muted-foreground">{t('Remaining Balance')}</p><p className={contract.remaining_balance < 0 ? 'font-medium text-destructive' : ''}>{formatCurrency(contract.remaining_balance)}</p></div>
                                                <div><p className="text-muted-foreground">{t('Completion Date')}</p><p>{formatDate(contract.completion_date)}</p></div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </>
                        ) : (
                            <div className="px-4 py-12 text-center text-sm text-muted-foreground">{t('No contractors have been added to this project yet.')}</div>
                        )}
                    </CardContent>
                </Card>
            )}

            {(auth.user?.permissions?.includes('manage-project-milestone')) && (
                <Card className="mt-6 shadow-sm">
                    <CardHeader
                        className="flex flex-row items-center justify-between p-6 border-b bg-gray-50/50 dark:bg-white/5"
                        style={isRTL ? { flexDirection: 'row' } : undefined}
                    >
                        <CardTitle className="text-xl">{t('Milestones')}</CardTitle>
                        {auth.user?.permissions?.includes('create-project-milestone') && (
                            <TooltipProvider>
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button size="sm" onClick={() => setIsMilestoneModalOpen(true)}>
                                            <Plus className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Create')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        )}
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                                <DataTable
                                    data={project.milestones || []}
                                    columns={[
                                        {
                                            key: 'title',
                                            header: t('Title')
                                        },
                                        {
                                            key: 'cost',
                                            header: t('Cost'),
                                            render: (value: any) => value ? formatCurrency(value) : '-'
                                        },
                                        {
                                            key: 'start_date',
                                            header: t('Start Date'),
                                            render: (value: string) => value ? formatDate(value) : '-'
                                        },
                                        {
                                            key: 'end_date',
                                            header: t('End Date'),
                                            render: (value: string) => {
                                                if (!value) return '-';
                                                const isOverdue = new Date(value) < new Date();
                                                return (
                                                    <span className={isOverdue ? 'text-red-600 dark:text-red-300' : ''}>
                                                        {formatDate(value)}
                                                    </span>
                                                );
                                            }
                                        },
                                        {
                                            key: 'status',
                                            header: t('Status'),
                                            render: (value: string) => (
                                                <span className={`px-2 py-1 rounded-full text-sm ${
                                                    value === 'Complete' ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' :
                                                    value === 'Ongoing' ? 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300' :
                                                    'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300'
                                                }`}>
                                                    {t(value)}
                                                </span>
                                            )
                                        },
                                        {
                                            key: 'progress',
                                            header: t('Progress'),
                                            render: (value: number) => {
                                                if (!value) return '-';
                                                return (
                                                    <div className="flex items-center gap-2 min-w-24">
                                                        <div className="flex-1 bg-gray-200 dark:bg-white/10 rounded-full h-2">
                                                            <div
                                                                className="bg-blue-600 h-2 rounded-full transition-all duration-300"
                                                                style={{ width: `${value}%` }}
                                                            />
                                                        </div>
                                                        <span className="text-xs font-medium text-gray-600 dark:text-slate-300 min-w-8">{value}%</span>
                                                    </div>
                                                );
                                            }
                                        },
                                        {
                                            key: 'actions',
                                            header: t('Action'),
                                            render: (_: any, milestone: any) => (
                                                <div className="flex gap-1">
                                                    {auth.user?.permissions?.includes('manage-project-milestone') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openViewMilestone(milestone.id)} className="h-8 w-8 p-0 text-green-600 hover:text-green-700">
                                                                    <Eye className="h-4 w-4" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('View')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('edit-project-milestone') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openEditMilestone(milestone)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                    <Edit className="h-4 w-4" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('Edit')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('delete-project-milestone') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openMilestoneDeleteDialog(milestone.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                                                    <Trash2 className="h-4 w-4" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('Delete')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                </div>
                                            )
                                        }
                                    ]}
                                    className="rounded-none"
                                    emptyState={
                                        <NoRecordsFound
                                            icon={FolderKanban}
                                            title={t('No milestones found')}
                                            description={t('Get started by creating your first milestone.')}
                                            hasFilters={false}
                                            onClearFilters={() => {}}
                                            createPermission="create-milestone"
                                            onCreateClick={() => setIsMilestoneModalOpen(true)}
                                            createButtonText={t('Create Milestone')}
                                            className="h-auto"
                                        />
                                    }
                                />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            )}

            {/* Recent Activity */}
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mt-6">
                <div className="lg:col-span-2">
                    <Card className="shadow-sm h-full flex flex-col">
                        <CardHeader className="p-6 border-b bg-gray-50/50 dark:bg-white/5">
                            <CardTitle className="text-lg flex items-center gap-2">
                                <Activity className="h-5 w-5 text-green-600 dark:text-green-300" />
                                {t('Recent Activity')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="p-4 flex-1 flex flex-col">
                            <div className="flex-1 overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-96">
                                {activityLogs && activityLogs.length > 0 ? (
                                    <div className="grid grid-cols-2 gap-4">
                                        {activityLogs.map((log) => {
                                            return (
                                                <div key={log.id} className="flex items-start gap-3 p-3 bg-gray-50 dark:bg-white/5 rounded-lg">
                                                    <div className="flex-shrink-0 w-6 h-6 bg-green-100 dark:bg-green-950/40 rounded-full flex items-center justify-center">
                                                        <Activity className="h-3 w-3 text-green-600 dark:text-green-300" />
                                                    </div>
                                                    <div className="flex-1 min-w-0">
                                                        <div className="text-xs font-medium text-gray-900 dark:text-slate-100 line-clamp-2" dangerouslySetInnerHTML={{ __html: log.remark }} />
                                                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                                                            {formatDate(log.created_at)}
                                                        </p>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                ) : (
                                    <div className="text-center py-8 text-gray-500 dark:text-slate-400 flex-1 flex flex-col items-center justify-center">
                                        <Activity className="h-12 w-12 mx-auto mb-2 opacity-50" />
                                        <p>{t('No recent activity')}</p>
                                    </div>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Project Files */}
                <div className="lg:col-span-1">
                    <div className="bg-white dark:bg-card border rounded-lg p-6 shadow-sm h-full flex flex-col">
                        <h4 className="text-lg font-semibold text-gray-800 dark:text-slate-100 mb-4">{t('Files')}</h4>
                        <div className="mb-4">
                            <MediaPicker
                                value={imagesData.images}
                                onChange={(value) => {
                                    const items = Array.isArray(value) ? value : [value].filter(Boolean);
                                    if (items.length > 0) {
                                        const formData = { images: items };
                                        router.post(route('project.files.store', project.id), formData, {
                                            onSuccess: () => {
                                                setImagesData('images', []);
                                            }
                                        });
                                    }
                                }}
                                multiple={true}
                                placeholder={t('Select files')}
                                showPreview={false}
                                label=""
                            />
                            <InputError message={imagesErrors.images} />
                        </div>
                        {projectFiles && projectFiles.length > 0 ? (
                            <div className="space-y-2 flex-1 overflow-y-auto max-h-96 scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100">
                                {projectFiles.map((file) => {
                                    const getFileIcon = (fileName: string) => {
                                        const ext = fileName.split('.').pop()?.toLowerCase();
                                        if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'].includes(ext || '')) {
                                            return <Image className="h-5 w-5 text-blue-500" />;
                                        } else if (['mp4', 'avi', 'mov', 'wmv', 'flv', 'webm'].includes(ext || '')) {
                                            return <Video className="h-5 w-5 text-purple-500" />;
                                        } else if (['mp3', 'wav', 'flac', 'aac', 'ogg'].includes(ext || '')) {
                                            return <Music className="h-5 w-5 text-green-500" />;
                                        } else if (['txt', 'doc', 'docx', 'pdf', 'rtf'].includes(ext || '')) {
                                            return <FileText className="h-5 w-5 text-red-500" />;
                                        } else {
                                            return <File className="h-5 w-5 text-gray-500 dark:text-slate-400" />;
                                        }
                                    };

                                    const isImage = (fileName: string) => {
                                        const ext = fileName.split('.').pop()?.toLowerCase();
                                        return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'].includes(ext || '');
                                    };

                                    let imageUrl = getImagePath(file.file_path);
                                    return (
                                        <div key={file.id} className="flex items-center gap-3 p-3 bg-gray-50 dark:bg-white/5 rounded-lg border hover:bg-gray-100 dark:hover:bg-white/5 transition-colors group">
                                            <div className="flex-shrink-0">
                                                {isImage(file.file_path) ? (
                                                    <img
                                                        src={imageUrl}
                                                        alt={file.file_name}
                                                        className="w-10 h-10 object-cover rounded border"
                                                    />
                                                ) : (
                                                    <div className="w-10 h-10 bg-white dark:bg-card rounded border flex items-center justify-center">
                                                        {getFileIcon(file.file_name)}
                                                    </div>
                                                )}
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <p className="text-sm font-medium text-gray-900 dark:text-slate-100 truncate" title={file.file_name}>
                                                    {file.file_name}
                                                </p>
                                                <p className="text-xs text-gray-500 dark:text-slate-400">
                                                    {file.file_name.split('.').pop()?.toUpperCase()} file
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                                                <TooltipProvider>
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => window.open(imageUrl, '_blank')}
                                                                className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300"
                                                            >
                                                                <Eye className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            <p>{t('View')}</p>
                                                        </TooltipContent>
                                                    </Tooltip>
                                                </TooltipProvider>
                                                <TooltipProvider>
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => downloadFile(imageUrl)}
                                                                className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300"
                                                            >
                                                                <Download className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            <p>{t('Download')}</p>
                                                        </TooltipContent>
                                                    </Tooltip>
                                                </TooltipProvider>
                                                <TooltipProvider>
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => router.delete(route('project.files.delete', file.id))}
                                                                className="h-8 w-8 p-0 text-red-600 dark:text-red-300 hover:text-red-700 dark:hover:text-red-300"
                                                            >
                                                                <Trash2 className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            <p>{t('Delete')}</p>
                                                        </TooltipContent>
                                                    </Tooltip>
                                                </TooltipProvider>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="text-center py-8 text-gray-500 dark:text-slate-400 flex-1 flex flex-col items-center justify-center">
                                <File className="h-12 w-12 mx-auto mb-2 opacity-50" />
                                <p className="text-sm">{t('No files uploaded yet')}</p>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Team Member')}</DialogTitle>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div>
                            <Label required>{t('Users')}</Label>
                            <MultiSelectEnhanced
                                options={teamMembers.map(user => ({ value: user.id.toString(), label: user.name }))}
                                value={data.user_ids.map(id => id.toString())}
                                onValueChange={(value) => setData('user_ids', value.map(v => parseInt(v)))}
                                placeholder={t('Select users')}
                                searchable={true}
                            />
                            {errors.user_ids && <p className="text-sm text-red-500 mt-1">{errors.user_ids}</p>}
                        </div>

                        <div className="flex justify-end gap-2 pt-4">
                            <Button type="button" variant="outline" onClick={() => setIsModalOpen(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing ? t('Adding...') : t('Add')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={isClientModalOpen} onOpenChange={setIsClientModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Share To Client')}</DialogTitle>
                    </DialogHeader>

                    <form onSubmit={handleClientSubmit} className="space-y-4">
                        <div>
                            <Label required>{t('Clients')}</Label>
                            <MultiSelectEnhanced
                                options={available_clients.map(client => ({ value: client.id.toString(), label: client.name }))}
                                value={clientData.client_ids.map(id => id.toString())}
                                onValueChange={(value) => setClientData('client_ids', value.map(v => parseInt(v)))}
                                placeholder={t('Select clients')}
                                searchable={true}
                            />
                            {clientErrors.client_ids && <p className="text-sm text-red-500 mt-1">{clientErrors.client_ids}</p>}
                        </div>
                        {available_clients.length === 0 && auth.user?.permissions?.includes('create-users') && (
                            <p className="text-xs text-gray-500 dark:text-slate-400 mb-1">
                                {t('Create client here.')} <button type="button" onClick={(e) => { e.preventDefault(); router.get(route('users.index')); }} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create client')}</button>
                            </p>
                        )}

                        <div className="flex justify-end gap-2 pt-4">
                            <Button type="button" variant="outline" onClick={() => setIsClientModalOpen(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={clientProcessing}>
                                {clientProcessing ? t('Inviting...') : t('Invite')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={isMilestoneModalOpen} onOpenChange={setIsMilestoneModalOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Create Milestone')}</DialogTitle>
                    </DialogHeader>

                    <form onSubmit={handleMilestoneSubmit} className="space-y-4">
                        <div>
                            <div className="flex gap-2 items-end">
                                <div className="flex-1">
                                    <Label htmlFor="title">{t('Milestone Title')}</Label>
                                    <Input
                                        id="title"
                                        value={milestoneData.title}
                                        onChange={(e) => setMilestoneData('title', e.target.value)}
                                        placeholder={t('Enter milestone title')}
                                        className={milestoneErrors.title ? 'border-red-500' : ''}
                                        required
                                    />
                                    {milestoneErrors.title && <p className="text-sm text-red-500 mt-1">{milestoneErrors.title}</p>}
                                </div>
                                {milestoneCreateTitleAI.map(field => <div key={field.id}>{field.component}</div>)}
                            </div>
                        </div>

                        <div>
                            <CurrencyInput
                                id="cost"
                                required
                                label={t('Milestone Cost')}
                                value={milestoneData.cost}
                                onChange={(value) => setMilestoneData('cost', value)}
                                error={milestoneErrors.cost}
                            />
                        </div>

                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label required>{t('Start Date')}</Label>
                                <DatePicker
                                    value={milestoneData.start_date}
                                    onChange={(value) => setMilestoneData('start_date', value)}
                                    placeholder={t('Select start date')}
                                />
                                {milestoneErrors.start_date && <p className="text-sm text-red-500 mt-1">{milestoneErrors.start_date}</p>}
                            </div>
                            <div>
                                <Label required>{t('End Date')}</Label>
                                <DatePicker
                                    value={milestoneData.end_date}
                                    onChange={(value) => setMilestoneData('end_date', value)}
                                    placeholder={t('Select end date')}
                                />
                                {milestoneErrors.end_date && <p className="text-sm text-red-500 mt-1">{milestoneErrors.end_date}</p>}
                            </div>
                        </div>

                        <div>
                            <div className="flex items-center justify-between mb-2">
                                <Label htmlFor="summary">{t('Summary')}</Label>
                                <div className="flex gap-2">
                                    {milestoneCreateSummaryAI.map(field => <div key={field.id}>{field.component}</div>)}
                                </div>
                            </div>
                            <Textarea
                                id="summary"
                                rows={3}
                                value={milestoneData.summary}
                                onChange={(e) => setMilestoneData('summary', e.target.value)}
                                placeholder={t('Enter summary')}
                                className={milestoneErrors.summary ? 'border-red-500' : ''}
                            />
                            {milestoneErrors.summary && <p className="text-sm text-red-500 mt-1">{milestoneErrors.summary}</p>}
                        </div>

                        <div className="flex justify-end gap-2 pt-4">
                            <Button type="button" variant="outline" onClick={() => setIsMilestoneModalOpen(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={milestoneProcessing}>
                                {milestoneProcessing ? t('Creating...') : t('Create')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={isEditMilestoneModalOpen} onOpenChange={setIsEditMilestoneModalOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Edit Milestone')}</DialogTitle>
                    </DialogHeader>

                    <form onSubmit={handleEditMilestoneSubmit} className="space-y-4">
                        <div>
                            <div className="flex gap-2 items-end">
                                <div className="flex-1">
                                    <Label htmlFor="edit-title">{t('Milestone Title')}</Label>
                                    <Input
                                        id="edit-title"
                                        value={editMilestoneData.title}
                                        onChange={(e) => setEditMilestoneData('title', e.target.value)}
                                        placeholder={t('Enter milestone title')}
                                        className={editMilestoneErrors.title ? 'border-red-500' : ''}
                                        required
                                    />
                                    {editMilestoneErrors.title && <p className="text-sm text-red-500 mt-1">{editMilestoneErrors.title}</p>}
                                </div>
                                {milestoneEditTitleAI.map(field => <div key={field.id}>{field.component}</div>)}
                            </div>
                        </div>

                        <div>
                            <CurrencyInput
                                id="edit-cost"
                                required
                                label={t('Milestone Cost')}
                                value={editMilestoneData.cost}
                                onChange={(value) => setEditMilestoneData('cost', value)}
                                error={editMilestoneErrors.cost}
                            />
                        </div>

                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <Label required>{t('Start Date')}</Label>
                                <DatePicker
                                    value={editMilestoneData.start_date}
                                    onChange={(value) => setEditMilestoneData('start_date', value)}
                                    placeholder={t('Select start date')}
                                />
                                {editMilestoneErrors.start_date && <p className="text-sm text-red-500 mt-1">{editMilestoneErrors.start_date}</p>}
                            </div>
                            <div>
                                <Label required>{t('End Date')}</Label>
                                <DatePicker
                                    value={editMilestoneData.end_date}
                                    onChange={(value) => setEditMilestoneData('end_date', value)}
                                    placeholder={t('Select end date')}
                                />
                                {editMilestoneErrors.end_date && <p className="text-sm text-red-500 mt-1">{editMilestoneErrors.end_date}</p>}
                            </div>
                        </div>

                        <div>
                            <Label required>{t('Status')}</Label>
                            <Select value={editMilestoneData.status} onValueChange={(value) => setEditMilestoneData({ ...editMilestoneData, status: value, progress: value === 'Incomplete' ? 0 : value === 'Complete' ? 100 : editMilestoneData.progress })}>
                                <SelectTrigger className={editMilestoneErrors.status ? 'border-red-500' : ''}>
                                    <SelectValue placeholder={t('Select status')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="Incomplete">{t('Incomplete')}</SelectItem>
                                    <SelectItem value="Ongoing">{t('Ongoing')}</SelectItem>
                                    <SelectItem value="Complete">{t('Complete')}</SelectItem>
                                </SelectContent>
                            </Select>
                            {editMilestoneErrors.status && <p className="text-sm text-red-500 mt-1">{editMilestoneErrors.status}</p>}
                        </div>

                        <div>
                            <Label htmlFor="edit-progress" required={editMilestoneData.status === 'Ongoing'}>{t('Progress')} ({editMilestoneData.progress}%)</Label>
                            <Slider
                                value={[editMilestoneData.progress]}
                                onValueChange={(value) => setEditMilestoneData('progress', value[0])}
                                disabled={editMilestoneData.status !== 'Ongoing'}
                                max={100}
                                step={1}
                                className="mt-2"
                            />
                            {editMilestoneErrors.progress && <p className="text-sm text-red-500 mt-1">{editMilestoneErrors.progress}</p>}
                        </div>

                        <div>
                            <div className="flex items-center justify-between mb-2">
                                <Label htmlFor="edit-summary">{t('Summary')}</Label>
                                <div className="flex gap-2">
                                    {milestoneEditSummaryAI.map(field => <div key={field.id}>{field.component}</div>)}
                                </div>
                            </div>
                            <Textarea
                                id="edit-summary"
                                rows={3}
                                value={editMilestoneData.summary}
                                onChange={(e) => setEditMilestoneData('summary', e.target.value)}
                                placeholder={t('Enter summary')}
                                className={editMilestoneErrors.summary ? 'border-red-500' : ''}
                            />
                            {editMilestoneErrors.summary && <p className="text-sm text-red-500 mt-1">{editMilestoneErrors.summary}</p>}
                        </div>

                        <div className="flex justify-end gap-2 pt-4">
                            <Button type="button" variant="outline" onClick={() => setIsEditMilestoneModalOpen(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={editMilestoneProcessing}>
                                {editMilestoneProcessing ? t('Updating...') : t('Update')}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Remove Team Member')}
                message={t('Are you sure you want to remove {{name}} from this project?', { name: deleteState.userName })}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />

            <ConfirmationDialog
                open={deleteClientState.isOpen}
                onOpenChange={closeDeleteClientDialog}
                title={t('Remove Client')}
                message={t('Are you sure you want to remove {{name}} from this project?', { name: deleteClientState.clientName })}
                confirmText={t('Delete')}
                onConfirm={confirmDeleteClient}
                variant="destructive"
            />
            <ConfirmationDialog
                open={milestoneDeleteState.isOpen}
                onOpenChange={closeMilestoneDeleteDialog}
                title={t('Delete Milestone')}
                message={t('Are you sure you want to delete this milestone?')}
                confirmText={t('Delete')}
                onConfirm={confirmMilestoneDelete}
                variant="destructive"
            />

            <Dialog open={isEditProjectModalOpen} onOpenChange={setIsEditProjectModalOpen}>
                <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{t('Edit Project')}</DialogTitle>
                    </DialogHeader>

                    {projectEditData && (
                        <form onSubmit={handleEditProjectSubmit} className="space-y-4">
                            <ProjectCategoryField
                                value={editProjectData.category}
                                onChange={(value) => setEditProjectData('category', value)}
                                error={editProjectErrors.category}
                            />
                            <div>
                                <Label htmlFor="edit_project_name">{t('Name')}</Label>
                                <Input
                                    id="edit_project_name"
                                    value={editProjectData.name}
                                    onChange={(e) => setEditProjectData('name', e.target.value)}
                                    placeholder={t('Enter project name')}
                                    className={editProjectErrors.name ? 'border-red-500' : ''}
                                    required
                                />
                                <InputError message={editProjectErrors.name} />
                            </div>

                            {editProjectData.category !== 'production' && <div className="grid grid-cols-2 gap-4">
                                <div>
                                    <Label required>{t('Start Date')}</Label>
                                    <DatePicker
                                        value={editProjectData.start_date}
                                        onChange={(value) => setEditProjectData('start_date', value)}
                                        placeholder={t('Select start date')}
                                    />
                                    <InputError message={editProjectErrors.start_date} />
                                </div>
                                <div>
                                    <Label required>{t('End Date')}</Label>
                                    <DatePicker
                                        value={editProjectData.end_date}
                                        onChange={(value) => setEditProjectData('end_date', value)}
                                        placeholder={t('Select end date')}
                                    />
                                    <InputError message={editProjectErrors.end_date} />
                                </div>
                            </div>}

                            {editProjectData.category !== 'production' && <div>
                                <CurrencyInput
                                    label={t('Budget')}
                                    value={editProjectData.budget.toString()}
                                    onChange={(value) => setEditProjectData('budget', parseFloat(value) || 0)}
                                    error={editProjectErrors.budget}
                                    required
                                />
                            </div>}

                            {editProjectData.category === 'property' && (
                                <ProjectPropertyFields
                                    value={editProjectData.property_information}
                                    onChange={(value) => setEditProjectData('property_information', value)}
                                    errors={editProjectErrors}
                                />
                            )}

                            <div>
                                <Label htmlFor="edit_project_status">{t('Status')}</Label>
                                <Select value={editProjectData.status} onValueChange={(value) => setEditProjectData('status', value)}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="Ongoing">{t('Ongoing')}</SelectItem>
                                        <SelectItem value="Onhold">{t('Onhold')}</SelectItem>
                                        <SelectItem value="Finished">{t('Finished')}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={editProjectErrors.status} />
                            </div>

                            <div>
                                <Label htmlFor="edit_project_description">{t('Description')}</Label>
                                <Textarea
                                    id="edit_project_description"
                                    rows={3}
                                    value={editProjectData.description}
                                    onChange={(e) => setEditProjectData('description', e.target.value)}
                                    placeholder={t('Enter project description')}
                                    className={editProjectErrors.description ? 'border-red-500' : ''}
                                />
                                <InputError message={editProjectErrors.description} />
                            </div>

                            <div className="flex justify-end gap-2 pt-4">
                                <Button type="button" variant="outline" onClick={() => setIsEditProjectModalOpen(false)}>
                                    {t('Cancel')}
                                </Button>
                                <Button type="submit" disabled={editProjectProcessing}>
                                    {editProjectProcessing ? t('Updating...') : t('Update')}
                                </Button>
                            </div>
                        </form>
                    )}
                </DialogContent>
            </Dialog>



            <Dialog open={viewingMilestoneId !== null} onOpenChange={(open) => !open && closeViewMilestone()}>
                {viewingMilestoneId !== null && (
                    <MilestoneView
                        milestone={{ id: viewingMilestoneId }}
                        onClose={closeViewMilestone}
                    />
                )}
            </Dialog>

        </AuthenticatedLayout>
    );
}
