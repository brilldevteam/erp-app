import { Head, useForm, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useFormFields } from '@/hooks/useFormFields';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { MultiSelectEnhanced } from '@/components/ui/multi-select-enhanced';
import { Switch } from '@/components/ui/switch';
import InputError from '@/components/ui/input-error';
import { ArrowLeft, Calendar, Phone, HelpCircle, ToggleLeft } from 'lucide-react';
import QuestionPicker from '../../components/QuestionPicker';
import { CreateAppointmentFormData, WEEK_DAYS, CreatePageProps } from './types';

export default function Create() {
    const { t } = useTranslation();
    const { questions, auth } = usePage<CreatePageProps>().props;
    const from = new URLSearchParams(window.location.search).get('from');
    const backRoute = from === 'active-forms' ? route('appointment.appointments.active-forms') : route('appointment.appointments.index');

    useFlashMessages();

    const { data, setData, post, processing, errors } = useForm<CreateAppointmentFormData>({
        appointment_name: '',
        appointment_type: '0',
        week_day: [],
        duration: '',
        phone_enabled: false,
        question_ids: [],
        enabled: true,
        redirect_to: from === 'active-forms' ? 'active' : 'index',
    });

    const appointmentNameAI = useFormFields('aiField', data, setData, errors, 'create', 'appointment_name', 'Appointment Name', 'appointment', 'appointment');

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('appointment.appointments.store'));
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Appointment'), url: route('appointment.index') },
                { label: t('Appointments'), url: backRoute },
                { label: t('Create Appointment') },
            ]}
            pageTitle={t('Create Appointment')}
            pageActions={
                <div className="hidden sm:flex gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => router.visit(backRoute)}
                    >
                        <ArrowLeft className="h-4 w-4" />
                        <span className="hidden sm:inline">{t('Back')}</span>
                    </Button>
                </div>
            }
        >
            <Head title={t('Create Appointment')} />

            <div className="flex sm:hidden flex-wrap gap-2 mb-4 w-full">
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(backRoute)}
                >
                    <ArrowLeft className="h-4 w-4" />
                    <span className="hidden sm:inline">{t('Back')}</span>
                </Button>
            </div>

            <form onSubmit={submit}>
                <div className="w-full max-w-4xl mx-auto space-y-6 px-4 sm:px-6 lg:px-0">

                    <div className="space-y-6">

                        {/* Basic Info */}
                        <Card className="shadow-sm">
                            <CardHeader className="pb-3 border-b bg-muted/40">
                                <CardTitle className="text-sm font-semibold flex items-center gap-2">
                                    <Calendar className="h-4 w-4 text-muted-foreground" />
                                    {t('Basic Information')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="pt-5 space-y-4">

                                {/* Name */}
                                <div>
                                    <Label htmlFor="appointment_name">{t('Appointment Name')}</Label>
                                    <div className="flex gap-2 items-center">
                                        <Input
                                            id="appointment_name"
                                            value={data.appointment_name}
                                            onChange={e => setData('appointment_name', e.target.value)}
                                            placeholder={t('Enter appointment name')}
                                            className="flex-1"
                                            required
                                        />
                                        {appointmentNameAI.map(field => <div key={field.id}>{field.component}</div>)}
                                    </div>
                                    <InputError message={errors.appointment_name} />
                                </div>

                                {/* Type + Duration */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <Label htmlFor="appointment_type">{t('Appointment Type')}</Label>
                                        <Select
                                            value={data.appointment_type}
                                            onValueChange={value => setData('appointment_type', value)}
                                        >
                                            <SelectTrigger id="appointment_type" required>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="0">{t('Paid')}</SelectItem>
                                                <SelectItem value="1">{t('Free')}</SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.appointment_type} />
                                    </div>
                                    <div>
                                        <Label htmlFor="duration">{t('Duration (Minutes)')}</Label>
                                        <Input
                                            id="duration"
                                            type="number"
                                            step="1"
                                            min="1"
                                            value={data.duration}
                                            onChange={e => setData('duration', e.target.value)}
                                            placeholder={t('e.g. 30')}
                                            required
                                        />
                                        <InputError message={errors.duration} />
                                    </div>
                                </div>

                                {/* Available Days */}
                                <div>
                                    <Label htmlFor="week_day" required>{t('Available Days')}</Label>
                                    <MultiSelectEnhanced
                                        id="week_day"
                                        options={WEEK_DAYS.map(day => ({
                                            value: day,
                                            label: t(day.charAt(0).toUpperCase() + day.slice(1))
                                        }))}
                                        value={data.week_day}
                                        onValueChange={value => setData('week_day', value)}
                                        placeholder={t('Select available days...')}
                                        searchable={false}
                                        required
                                    />
                                    <InputError message={errors.week_day} />
                                </div>

                                {/* Toggles */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                                    <div className="flex items-center justify-between rounded-lg border px-4 py-3 bg-muted/20">
                                        <div>
                                            <p className="text-sm font-medium flex items-center gap-1.5">
                                                <Phone className="h-3.5 w-3.5 text-muted-foreground" />
                                                {t('Phone Enabled')}
                                            </p>
                                            <p className="text-xs text-muted-foreground mt-0.5 ps-5">
                                                {t('Collect phone number')}
                                            </p>
                                        </div>
                                        <Switch
                                            id="phone_enabled"
                                            checked={data.phone_enabled}
                                            onCheckedChange={checked => setData('phone_enabled', checked)}
                                        />
                                    </div>

                                    <div className="flex items-center justify-between rounded-lg border px-4 py-3 bg-muted/20">
                                        <div>
                                            <p className="text-sm font-medium flex items-center gap-1.5">
                                                <ToggleLeft className="h-3.5 w-3.5 text-muted-foreground" />
                                                {t('Active')}
                                            </p>
                                            <p className="text-xs text-muted-foreground mt-0.5 ps-5">
                                                {t('Make appointment bookable')}
                                            </p>
                                        </div>
                                        <Switch
                                            id="enabled"
                                            checked={data.enabled}
                                            onCheckedChange={checked => setData('enabled', checked)}
                                        />
                                    </div>
                                </div>

                            </CardContent>
                        </Card>

                        {/* Questions */}
                        <Card className="shadow-sm">
                            <CardHeader className="pb-3 border-b bg-muted/40">
                                <CardTitle className="text-sm font-semibold flex items-center gap-2">
                                    <HelpCircle className="h-4 w-4 text-muted-foreground" />
                                    {t('Questions & Custom Fields')}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="pt-5">
                                {questions.length === 0 ? (
                                    <div className="flex flex-col items-center justify-center py-8 text-center gap-3">
                                        <HelpCircle className="h-10 w-10 text-muted-foreground/30" />
                                        <div>
                                            <p className="text-sm font-medium">{t('No questions available')}</p>
                                            <p className="text-xs text-muted-foreground mt-1">{t('Create questions first to attach them to appointments.')}</p>
                                        </div>
                                        {auth.user?.permissions?.includes('manage-questions') && (
                                            <button
                                                type="button"
                                                onClick={() => router.visit(route('appointment.questions.index'))}
                                                className="inline-flex items-center gap-1.5 rounded-md bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground hover:bg-primary/90 transition-colors"
                                            >
                                                {t('Manage Questions')}
                                            </button>
                                        )}
                                    </div>
                                ) : (
                                    <>
                                        <QuestionPicker
                                            questions={questions}
                                            value={data.question_ids}
                                            onChange={value => setData('question_ids', value)}
                                        />
                                        <InputError message={errors.question_ids} />
                                    </>
                                )}
                            </CardContent>
                        </Card>

                        {/* Actions */}
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => router.visit(backRoute)}>
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing ? t('Creating...') : t('Create')}
                            </Button>
                        </div>
                    </div>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
