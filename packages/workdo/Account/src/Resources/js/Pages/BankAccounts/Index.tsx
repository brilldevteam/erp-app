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
import { Plus, Edit as EditIcon, Trash2, Eye, CreditCard as CreditCardIcon, Copy, Check } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { SearchInput } from "@/components/ui/search-input";
import { Input } from '@/components/ui/input';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import Create from './Create';
import EditBankAccount from './Edit';
import View from './View';
import NoRecordsFound from '@/components/no-records-found';
import { BankAccount, BankAccountsIndexProps, BankAccountFilters, BankAccountModalState } from './types';
import { formatCurrency } from '@/utils/helpers';
import { usePageButtons } from '@/hooks/usePageButtons';

export default function Index() {
    const { t } = useTranslation();
    const { bankaccounts, auth, chartofaccounts } = usePage<BankAccountsIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<BankAccountFilters>({
        account_number: urlParams.get('account_number') || '',
        account_name: urlParams.get('account_name') || '',
        bank_name: urlParams.get('bank_name') || '',
        account_type: urlParams.get('account_type') || '',
        is_active: urlParams.get('is_active') || '',
    });

    const [modalState, setModalState] = useState<BankAccountModalState>({
        isOpen: false,
        mode: '',
        data: null
    });
    const [viewingItem, setViewingItem] = useState<BankAccount | null>(null);
    const [copiedId, setCopiedId] = useState<number | null>(null);

    const copyBankDetails = (bankaccount: BankAccount) => {
        const accountTypeLabels: Record<string, string> = { '0': 'Checking', '1': 'Savings', '2': 'Credit', '3': 'Loan' };
        const lines = [
            `Bank Name: ${bankaccount.bank_name || '-'}`,
            `Branch Name: ${bankaccount.branch_name || '-'}`,
            `Account Name: ${bankaccount.account_name || '-'}`,
            `Account Number: ${bankaccount.account_number || '-'}`,
            `Account Type: ${accountTypeLabels[bankaccount.account_type] || bankaccount.account_type || '-'}`,
            bankaccount.iban ? `IBAN: ${bankaccount.iban}` : null,
            bankaccount.swift_code ? `SWIFT/BIC Code: ${bankaccount.swift_code}` : null,
            bankaccount.routing_number ? `Routing Number: ${bankaccount.routing_number}` : null,
        ].filter(Boolean).join('\n');
        navigator.clipboard.writeText(lines);
        setCopiedId(bankaccount.id);
        setTimeout(() => setCopiedId(null), 2000);
    };

    const [showFilters, setShowFilters] = useState(false);



    useFlashMessages();
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Bank Accounts', settingKey: 'GoogleDrive Bank Accounts' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Bank Accounts', settingKey: 'OneDrive Bank Accounts' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Bank Accounts', settingKey: 'Dropbox Bank Accounts' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Bank Accounts', settingKey: 'Box Bank Accounts' });
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'account.bank-accounts.destroy',
        defaultMessage: t('Are you sure you want to delete this bank account?')
    });

    const handleFilter = () => {
        router.get(route('account.bank-accounts.index'), { ...filters }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({
            account_number: '',
            account_name: '',
            bank_name: '',
            account_type: '',
            is_active: '',
        });
        router.get(route('account.bank-accounts.index'));
    };

    const openModal = (mode: 'add' | 'edit', data: BankAccount | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Accounting'), url:route('account.index')},
                {label: t('Bank Accounts')}
            ]}
            pageTitle={t('Manage Bank Accounts')}
            pageActions={
                <div className="flex items-center gap-2">
                    <TooltipProvider>
                        {googleDriveButtons.map((button) => (
                            <span key={button.id}>{button.component}</span>
                        ))}
                        {oneDriveButtons.map((button) => (
                            <span key={button.id}>{button.component}</span>
                        ))}
                        {dropboxBtn.map((button) => (
                            <span key={button.id}>{button.component}</span>
                        ))}
                        {boxBtn.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {auth.user?.permissions?.includes('create-bank-accounts') && (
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
                </div>
            }
        >
            <Head title={t('Bank Accounts')} />

            {/* Main Content Card */}
            <Card className="shadow-sm">
                {/* Search & Controls Header */}
                <CardContent className="p-6 border-b bg-gray-50/50">
                    <div className="flex items-center justify-between gap-4">
                        <div className="flex-1 max-w-md">
                            <SearchInput
                                value={filters.account_number}
                                onChange={(value) => setFilters({...filters, account_number: value})}
                                onSearch={handleFilter}
                                placeholder={t('Search Bank Accounts...')}
                            />
                        </div>
                        <div className="flex items-center gap-3">

                            <div className="relative">
                                <FilterButton
                                    showFilters={showFilters}
                                    onToggle={() => setShowFilters(!showFilters)}
                                />
                                {(() => {
                                    const activeFilters = [filters.bank_name, filters.account_type, filters.is_active].filter(f => f !== '' && f !== null && f !== undefined).length;
                                    return activeFilters > 0 && (
                                        <span className="absolute -top-2 -right-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">
                                            {activeFilters}
                                        </span>
                                    );
                                })()}
                            </div>
                        </div>
                    </div>
                </CardContent>

                {/* Advanced Filters */}
                {showFilters && (
                    <CardContent className="p-6 bg-blue-50/30 border-b">
                        <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Bank Name')}</label>
                                <Input
                                    placeholder={t('Filter by Bank Name')}
                                    value={filters.bank_name}
                                    onChange={(e) => setFilters({...filters, bank_name: e.target.value})}
                                />
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Account Type')}</label>
                                <Select value={filters.account_type} onValueChange={(value) => setFilters({...filters, account_type: value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by Account Type')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="0">{t('checking')}</SelectItem>
                                        <SelectItem value="1">{t('savings')}</SelectItem>
                                        <SelectItem value="2">{t('credit')}</SelectItem>
                                        <SelectItem value="3">{t('loan')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Status')}</label>
                                <Select value={filters.is_active} onValueChange={(value) => setFilters({...filters, is_active: value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by Status')} />
                                    </SelectTrigger>
                                    <SelectContent>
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

                {/* Grid Content */}
                <CardContent className="p-0">
                    <div className="overflow-auto max-h-[70vh] p-6">
                            {bankaccounts?.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-4">
                                    {bankaccounts?.map((bankaccount) => {
                                        const initials = (bankaccount.account_name || bankaccount.bank_name || '??')
                                            .split(' ').slice(0, 2).map((w: string) => w[0]?.toUpperCase()).join('');
                                        const accountTypeLabel = (() => { const options: any = { '0': 'Checking', '1': 'Savings', '2': 'Credit', '3': 'Loan' }; return options[bankaccount.account_type] || bankaccount.account_type; })();
                                        const maskedNumber = bankaccount.account_number ? String(bankaccount.account_number) : '-';
                                        const balance = parseFloat(bankaccount.current_balance?.toString() || '0');
                                        const isNegative = balance < 0;
                                        return (
                                            <Card key={bankaccount.id} className="border border-gray-200 dark:border-gray-700 flex flex-col rounded-2xl shadow-sm">
                                                <div className="p-4 flex-1 space-y-4">
                                                    {/* Top: initials + name + masked number */}
                                                    <div className="flex items-start justify-between">
                                                        <div className="flex items-center gap-3">
                                                            <div>
                                                                <p className="font-semibold text-sm text-gray-900 leading-tight">{bankaccount.bank_name || bankaccount.account_name}</p>
                                                                <p className="text-xs text-gray-400">{accountTypeLabel} · {maskedNumber}</p>
                                                            </div>
                                                        </div>
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => copyBankDetails(bankaccount)} className="h-8 w-8 p-0 text-gray-600 hover:text-gray-700">
                                                                    {copiedId === bankaccount.id ? <Check className="h-3.5 w-3.5 text-green-500" /> : <Copy className="h-3.5 w-3.5" />}
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{copiedId === bankaccount.id ? t('Copied!') : t('Copy Details')}</p></TooltipContent>
                                                        </Tooltip>
                                                    </div>
                                                    {/* Account name + balance */}
                                                    <div>
                                                        <p className="text-xs text-gray-600 mb-1">{bankaccount.account_name || t('Account')}</p>
                                                        <p className={`text-2xl font-bold ${isNegative ? 'text-red-500' : 'text-gray-900'}`}>
                                                            {formatCurrency(balance)}
                                                        </p>
                                                    </div>
                                                    {/* Extra details */}
                                                    <div className="space-y-1.5 pt-1 border-t border-gray-200 dark:border-gray-700">
                                                        <div className="flex justify-between items-center">
                                                            <span className="text-xs text-gray-600">{t('Bank Name')}</span>
                                                            <span className="text-xs font-medium text-gray-700">{bankaccount.bank_name || '-'}</span>
                                                        </div>
                                                        {bankaccount.payment_gateway && (
                                                            <div className="flex justify-between items-center">
                                                                <span className="text-xs text-gray-600">{t('Gateway')}</span>
                                                                <span className="text-xs font-medium text-gray-700">{bankaccount.payment_gateway}</span>
                                                            </div>
                                                        )}
                                                        {bankaccount.gl_account && (
                                                            <div className="flex justify-between items-center">
                                                                <span className="text-xs text-gray-600">{t('GL Account')}</span>
                                                                <span className="text-xs font-medium text-gray-700">{bankaccount.gl_account.account_name}</span>
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>
                                                {/* Bottom: status dot + actions */}
                                                <div className="flex items-center justify-between px-4 py-3 border-t border-gray-200 dark:border-gray-700">
                                                    <div className="flex items-center gap-1.5">
                                                        <span className={`w-2 h-2 rounded-full ${bankaccount.is_active ? 'bg-green-500' : 'bg-red-400'}`} />
                                                        <span className="text-xs text-gray-600">{bankaccount.is_active ? t('Active') : t('Inactive')}</span>
                                                    </div>
                                                    <div className="flex gap-1">
                                                        <TooltipProvider>
                                                            {auth.user?.permissions?.includes('view-bank-accounts') && (
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button variant="ghost" size="sm" onClick={() => setViewingItem(bankaccount)} className="h-8 w-8 p-0 text-green-600 hover:text-green-700">
                                                                            <Eye className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                            {auth.user?.permissions?.includes('edit-bank-accounts') && (
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button variant="ghost" size="sm" onClick={() => openModal('edit', bankaccount)} className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700">
                                                                            <EditIcon className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                            {auth.user?.permissions?.includes('delete-bank-accounts') && (
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(bankaccount.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                                                            <Trash2 className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                        </TooltipProvider>
                                                    </div>
                                                </div>
                                            </Card>
                                        );
                                    })}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={CreditCardIcon}
                                    title={t('No Bank Accounts found')}
                                    description={t('Get started by creating your first Bank Account.')}
                                    hasFilters={!!(filters.account_number || filters.bank_name || filters.account_type || filters.is_active)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-bank-accounts"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create Bank Account')}
                                />
                            )}
                        </div>
                </CardContent>


            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditBankAccount
                        bankaccount={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View bankaccount={viewingItem} />}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Bank Account')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
