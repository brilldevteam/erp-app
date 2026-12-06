import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { Switch } from "@/components/ui/switch";
import { Users as UsersIcon, User as UserIcon, Mail, Phone, ArrowLeft } from "lucide-react";
import { getImagePath } from '@/utils/helpers';
import { SearchInput } from '@/components/ui/search-input';
import NoRecordsFound from '@/components/no-records-found';
import { User, AdminHubProps, UserFilters } from './types';

export default function AdminHub() {
    const { t } = useTranslation();
    const { company, companyUsers, totalActiveUsers, totalInactiveUsers, auth } = usePage<AdminHubProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<UserFilters>({
        name: urlParams.get('name') || '',
        email: '',
        role: '',
        is_enable_login: ''
    });

    const [togglingUserId, setTogglingUserId] = useState<number | null>(null);

    useFlashMessages();

    const handleToggleStatus = (userId: number) => {
        setTogglingUserId(userId);
        router.patch(route('users.toggle-status', userId), {}, {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => setTogglingUserId(null),
        });
    };

    const hasActiveFilters = !!filters.name;

    const handleSearch = () => {
        router.get(route('users.admin-hub', company.id), { name: filters.name }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ name: '', email: '', role: '', is_enable_login: '' });
        router.get(route('users.admin-hub', company.id), {});
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Users'), url: route('users.index')},
                {label: t('Admin Hub')}
            ]}
            pageTitle={t('Admin Hub')}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('users.index'))}
                >
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('Admin Hub')} />

            {/* Simple Header Card */}
            <Card className="mb-6 border">
                <CardContent className="p-4 sm:p-6">
                    <div className="flex flex-col sm:flex-row items-start sm:items-center gap-4 sm:gap-6">
                        {/* Company Avatar */}
                        <div className="w-16 h-16 sm:w-20 sm:h-20 rounded-lg overflow-hidden bg-gray-200 border flex items-center justify-center flex-shrink-0">
                            {company.avatar ? (
                                <img src={getImagePath(company.avatar)} alt={company.name} className="w-full h-full object-cover" />
                            ) : (
                                <UsersIcon className="w-8 h-8 sm:w-10 sm:h-10 text-gray-400" />
                            )}
                        </div>

                        {/* Company Info */}
                        <div className="flex-1 min-w-0">
                            <h2 className="text-lg sm:text-xl font-bold text-gray-900 truncate">{company.name}</h2>
                            <div className="mt-2 space-y-1 text-xs sm:text-sm text-gray-600">
                                <div className="flex items-center gap-2 truncate">
                                    <Mail className="w-3 h-3 sm:w-4 sm:h-4 flex-shrink-0" />
                                    <span className="truncate">{company.email}</span>
                                </div>
                                {company.mobile_no && (
                                    <div className="flex items-center gap-2 truncate">
                                        <Phone className="w-3 h-3 sm:w-4 sm:h-4 flex-shrink-0" />
                                        <span className="truncate">{company.mobile_no}</span>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Statistics */}
                        <div className="grid grid-cols-3 gap-2 sm:gap-4 w-full sm:w-auto">
                            <div className="text-center">
                                <p className="text-xl sm:text-2xl font-bold text-gray-900">{companyUsers?.length || 0}</p>
                                <p className="text-xs text-gray-500 mt-1">{t('Total Users')}</p>
                            </div>
                            <div className="text-center">
                                <p className="text-xl sm:text-2xl font-bold text-green-600">{totalActiveUsers}</p>
                                <p className="text-xs text-gray-500 mt-1">{t('Active')}</p>
                            </div>
                            <div className="text-center">
                                <p className="text-xl sm:text-2xl font-bold text-red-600">{totalInactiveUsers}</p>
                                <p className="text-xs text-gray-500 mt-1">{t('Inactive')}</p>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            {/* Users Grid */}
            <Card className="border">
                {/* Search */}
                <CardContent className="p-4 sm:p-6 border-b">
                    <div className="w-full">
                        <SearchInput
                            value={filters.name}
                            onChange={(value) => setFilters({...filters, name: value})}
                            onSearch={handleSearch}
                            placeholder={t('Search by name, email...')}
                        />
                    </div>
                </CardContent>

                {/* Users Grid - 3 per row */}
                <CardContent className="p-4 sm:p-6">
                    {companyUsers && companyUsers.length > 0 ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-6">
                            {companyUsers.map((user: User) => (
                                <div key={user.id} className="border rounded-lg p-3 sm:p-4 hover:shadow-md transition-shadow flex flex-col sm:flex-row sm:items-center gap-3 sm:justify-between">
                                    {/* Left: Avatar + Info */}
                                    <div className="flex items-center gap-3 flex-1 min-w-0">
                                        {/* Avatar */}
                                        <div className="w-10 h-10 rounded-lg overflow-hidden bg-gray-200 border flex items-center justify-center flex-shrink-0">
                                            {user.avatar ? (
                                                <img src={getImagePath(user.avatar)} alt={user.name} className="w-full h-full object-cover" />
                                            ) : (
                                                <UserIcon className="w-5 h-5 text-gray-400" />
                                            )}
                                        </div>

                                        {/* Name and Email */}
                                        <div className="flex-1 min-w-0">
                                            <h3 className="text-sm sm:text-xs font-semibold text-gray-900 truncate">{user.name}</h3>
                                            <p className="text-xs text-gray-500 truncate leading-tight">{user.email}</p>
                                        </div>
                                    </div>

                                    {/* Right: Toggle */}
                                    <div className="flex justify-end sm:justify-start">
                                        <Switch
                                            checked={user.is_enable_login}
                                            disabled={togglingUserId === user.id}
                                            onCheckedChange={() => handleToggleStatus(user.id)}
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <NoRecordsFound
                            icon={UsersIcon}
                            title={t('No users found')}
                            description={hasActiveFilters ? t('No users match your search.') : t('This company has no sub-users yet.')}
                            hasFilters={hasActiveFilters}
                            onClearFilters={clearFilters}
                            className="h-auto py-12"
                        />
                    )}
                </CardContent>
            </Card>
        </AuthenticatedLayout>
    );
}
