import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { BarChart } from '@/components/charts/BarChart';
import { PieChart } from '@/components/charts/PieChart';
import { Calendar } from 'lucide-react';
import { DatePicker } from "@/components/ui/date-picker";

interface LeadReportsProps {
    weeklyConversions: any[];
    sourcesConversion: any[];
    monthlyLeads: any[];
    staffLeads: any[];
    pipelineLeads: any[];
}

export default function LeadReports() {
    const { t } = useTranslation();
    const { weeklyConversions, sourcesConversion, monthlyLeads, staffLeads, pipelineLeads } = usePage<LeadReportsProps>().props;
    
    const [selectedMonth, setSelectedMonth] = useState('all');
    const [fromDate, setFromDate] = useState(new URLSearchParams(window.location.search).get('from_date') || '');
    const [toDate, setToDate] = useState(new URLSearchParams(window.location.search).get('to_date') || '');
    const [filteredStaffLeads, setFilteredStaffLeads] = useState(staffLeads);

    useEffect(() => {
        setFilteredStaffLeads(staffLeads);
    }, [staffLeads]);

    const PIE_COLORS = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#06b6d4'];

    const weeklyChartData = (weeklyConversions || [])
        .filter((item: any) => item.value > 0)
        .map((item: any, idx: number) => ({
            ...item,
            color: item.color || PIE_COLORS[idx % PIE_COLORS.length]
        }));

    const months = [
        { value: 1, label: t('January') },
        { value: 2, label: t('February') },
        { value: 3, label: t('March') },
        { value: 4, label: t('April') },
        { value: 5, label: t('May') },
        { value: 6, label: t('June') },
        { value: 7, label: t('July') },
        { value: 8, label: t('August') },
        { value: 9, label: t('September') },
        { value: 10, label: t('October') },
        { value: 11, label: t('November') },
        { value: 12, label: t('December') }
    ];

    const monthlyChartData = selectedMonth === 'all'
        ? (monthlyLeads || []).map(item => ({
            ...item,
            name: item.name?.replace(/\s\d{4}$/, '') || item.name
        }))
        : [{
            name: months.find(m => m.value.toString() === selectedMonth)?.label || '',
            leads: monthlyLeads?.find(item => item.month === parseInt(selectedMonth))?.leads || 0
        }];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('CRM'), url: route('lead.index')},
                {label: t('Reports')},
                {label: t('Lead Reports')}
            ]}
            pageTitle={t('Lead Reports')}
        >
            <Head title={t('Lead Reports')} />

            <Tabs defaultValue="general" className="w-full">
                <TabsList className="grid w-full grid-cols-1 sm:grid-cols-3 h-auto p-1 gap-1">
                    <TabsTrigger value="general">{t('General Report')}</TabsTrigger>
                    <TabsTrigger value="staff">{t('Staff Report')}</TabsTrigger>
                    <TabsTrigger value="pipeline">{t('Pipeline Report')}</TabsTrigger>
                </TabsList>

                <TabsContent value="general" className="space-y-6">
                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <Card className="lg:col-span-1">
                            <CardHeader>
                                <CardTitle className="text-lg">{t('This Week Leads Conversions')}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {weeklyChartData.length > 0 ? (
                                    <PieChart
                                        data={weeklyChartData}
                                        dataKey="value"
                                        nameKey="name"
                                        height={300}
                                        outerRadius={80}
                                        showLegend={true}
                                        showTooltip={true}
                                    />
                                ) : (
                                    <div className="h-[300px] flex items-center justify-center text-muted-foreground text-sm">
                                        {t('No data available')}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="lg:col-span-2">
                            <CardHeader className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                                <CardTitle className="text-lg">{t('Per Month Lead')} - {new Date().getFullYear()}</CardTitle>
                                <Select value={selectedMonth} onValueChange={(value) => setSelectedMonth(value)}>
                                    <SelectTrigger className="w-full sm:w-36">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('Select Month')}</SelectItem>
                                        {months.map((month) => (
                                            <SelectItem key={month.value} value={month.value.toString()}>
                                                {month.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </CardHeader>
                            <CardContent>
                                {monthlyChartData && monthlyChartData.length > 0 ? (
                                    <BarChart
                                        data={monthlyChartData}
                                        dataKey="leads"
                                        xAxisKey="name"
                                        color="#ff6b9d"
                                        height={300}
                                        showGrid={true}
                                        showTooltip={true}
                                    />
                                ) : (
                                    <div className="h-[300px] flex items-center justify-center text-muted-foreground text-sm">
                                        {t('No data available')}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">{t('Sources Conversion')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {sourcesConversion && sourcesConversion.length > 0 ? (
                                <div className="overflow-x-auto w-full scrollbar-thin">
                                    <div style={{ minWidth: sourcesConversion.length > 6 ? `${Math.max(650, sourcesConversion.length * 80)}px` : '100%' }}>
                                        <BarChart
                                            data={sourcesConversion}
                                            dataKey="value"
                                            xAxisKey="name"
                                            color="#8884d8"
                                            height={400}
                                            showGrid={true}
                                            showTooltip={true}
                                            xAxisAngle={-45}
                                            xAxisHeight={100}
                                            xAxisInterval={0}
                                        />
                                    </div>
                                </div>
                            ) : (
                                <div className="h-[350px] flex items-center justify-center text-muted-foreground text-sm">
                                    {t('No data available')}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="staff" className="space-y-6">
                    <Card>
                        <CardHeader>
                            <div className="flex flex-wrap items-end gap-4">
                                <div className="flex-1 min-w-[200px]">
                                    <Label htmlFor="from-date" className="text-sm font-medium">{t('From Date')}</Label>
                                    <DatePicker
                                        value={fromDate}
                                        onChange={(value) => setFromDate(value)}
                                        placeholder={t('Select from date')}
                                    />
                                </div>
                                <div className="flex-1 min-w-[200px]">
                                    <Label htmlFor="to-date" className="text-sm font-medium">{t('To Date')}</Label>
                                    <DatePicker
                                        value={toDate}
                                        onChange={(value) => setToDate(value)}
                                        placeholder={t('Select to date')}
                                    />
                                </div>
                                <Button 
                                    onClick={() => {
                                        if (fromDate && toDate) {
                                            router.get(route('lead.reports.leads'), {
                                                from_date: fromDate,
                                                to_date: toDate
                                            }, {
                                                preserveState: true,
                                                preserveScroll: true,
                                                only: ['staffLeads'],
                                                onSuccess: (page) => {
                                                    setFilteredStaffLeads(page.props.staffLeads);
                                                }
                                            });
                                        } else {
                                            alert(t('Please select both from and to dates'));
                                        }
                                    }}
                                    className="px-6 w-full sm:w-auto"
                                >
                                    <Calendar className="h-4 w-4 me-2" />
                                    {t('Generate')}
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            {filteredStaffLeads && filteredStaffLeads.length > 0 ? (
                                <div className="overflow-x-auto w-full scrollbar-thin">
                                    <div style={{ minWidth: filteredStaffLeads.length > 6 ? `${Math.max(650, filteredStaffLeads.length * 80)}px` : '100%' }}>
                                        <BarChart
                                            data={filteredStaffLeads}
                                            dataKey="leads"
                                            xAxisKey="name"
                                            color="#00C49F"
                                            height={400}
                                            showGrid={true}
                                            showTooltip={true}
                                            xAxisAngle={-45}
                                            xAxisHeight={100}
                                            xAxisInterval={0}
                                        />
                                    </div>
                                </div>
                            ) : (
                                <div className="h-[400px] flex items-center justify-center text-muted-foreground text-sm">
                                    {t('No data available')}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="pipeline" className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">{t('Pipelines')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {pipelineLeads && pipelineLeads.length > 0 ? (
                                <div className="overflow-x-auto w-full scrollbar-thin">
                                    <div style={{ minWidth: pipelineLeads.length > 8 ? `${Math.max(600, pipelineLeads.length * 75)}px` : '100%' }}>
                                        <BarChart
                                            data={pipelineLeads}
                                            dataKey="leads"
                                            xAxisKey="name"
                                            color="#ff7300"
                                            height={350}
                                            showGrid={true}
                                            showTooltip={true}
                                        />
                                    </div>
                                </div>
                            ) : (
                                <div className="h-[350px] flex items-center justify-center text-muted-foreground text-sm">
                                    {t('No data available')}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </AuthenticatedLayout>
    );
}