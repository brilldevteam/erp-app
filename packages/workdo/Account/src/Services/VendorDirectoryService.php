<?php

namespace Workdo\Account\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Workdo\Account\Models\Vendor;

/**
 * Vendor list for the Vendors page: the purchasing mirror of CustomerWorkspaceService::directory().
 * Balances come from posted bills (purchase_invoices.vendor_id = vendors.user_id); draft bills are not debts yet.
 */
class VendorDirectoryService
{
    public function directory(Request $request, int $tenantId): LengthAwarePaginator
    {
        $search = $request->string('search')->trim()->squish()->value();
        $baseCurrency = app(CurrencyConversionService::class)->baseCurrency($tenantId);
        $searchTokens = collect(preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY))
            ->unique()
            ->take(8)
            ->values();

        // Bills that count as money owed to the vendor.
        $bills = fn ($query) => $query->from('purchase_invoices')
            ->whereColumn('purchase_invoices.vendor_id', 'vendors.user_id')
            ->where('purchase_invoices.created_by', $tenantId)
            ->where('purchase_invoices.status', '!=', 'draft');

        $query = Vendor::query()
            ->with(['user:id,name,email,mobile_no,avatar,is_disable,is_enable_login,preferred_currency_code', 'attachments.uploader:id,name'])
            ->when(Schema::hasTable('project_contracts'), function ($query) {
                $query->with(['projectContracts' => function ($contractQuery) {
                    $contractQuery->where('created_by', creatorId())
                        ->with('project:id,name')
                        ->withSum('purchaseInvoices as amount_paid', 'paid_amount')
                        ->latest();
                }]);
            })
            ->where('vendors.created_by', $tenantId)
            ->when(! auth()->user()->can('manage-any-vendors'), fn ($query) => $query->where('vendors.creator_id', auth()->id()))
            ->when($searchTokens->isNotEmpty(), function ($query) use ($searchTokens) {
                // Names match at word boundaries; codes and numbers keep "contains" matching.
                foreach ($searchTokens as $token) {
                    $wordPrefix = '(^|[^[:alnum:]])' . preg_quote($token, '/');
                    $identifierLike = '%' . addcslashes($token, '%_\\') . '%';

                    $query->where(function ($query) use ($wordPrefix, $identifierLike) {
                        $query->whereRaw('LOWER(vendors.company_name) REGEXP ?', [$wordPrefix])
                            ->orWhereRaw('LOWER(vendors.contact_person_name) REGEXP ?', [$wordPrefix])
                            ->orWhereRaw('LOWER(vendors.contact_person_email) REGEXP ?', [$wordPrefix])
                            ->orWhere('vendors.vendor_code', 'like', $identifierLike)
                            ->orWhere('vendors.contact_person_mobile', 'like', $identifierLike)
                            ->orWhere('vendors.cr_number', 'like', $identifierLike)
                            ->orWhere('vendors.tax_number', 'like', $identifierLike);
                    });
                }
            })
            ->when($request->string('currency')->trim()->upper()->value(), function ($query, $currency) use ($baseCurrency) {
                $query->whereHas('user', function ($user) use ($currency, $baseCurrency) {
                    $user->where(function ($user) use ($currency, $baseCurrency) {
                        $user->whereRaw('UPPER(preferred_currency_code) = ?', [$currency]);
                        if ($currency === $baseCurrency) {
                            $user->orWhereNull('preferred_currency_code')->orWhere('preferred_currency_code', '');
                        }
                    });
                });
            })
            ->when($request->string('portal')->value() === 'enabled', fn ($query) => $query->whereHas('user', fn ($user) => $user->where('is_enable_login', true)->where('is_disable', false)))
            ->when($request->string('portal')->value() === 'disabled', fn ($query) => $query->whereHas('user', fn ($user) => $user->where(fn ($user) => $user->where('is_enable_login', false)->orWhere('is_disable', true))))
            ->when($request->date('activity_from'), fn ($query, $date) => $query->whereExists(fn ($bill) => $bill->selectRaw('1')->from('purchase_invoices')
                ->whereColumn('purchase_invoices.vendor_id', 'vendors.user_id')->where('purchase_invoices.created_by', $tenantId)->whereDate('purchase_invoices.updated_at', '>=', $date)))
            ->select('vendors.*')
            ->selectSub(fn ($query) => $bills($query)->selectRaw('COALESCE(SUM(balance_amount * COALESCE(NULLIF(exchange_rate, 0), 1)), 0)'), 'outstanding_base')
            ->selectSub(fn ($query) => $bills($query)->selectRaw('COALESCE(SUM(balance_amount * COALESCE(NULLIF(exchange_rate, 0), 1)), 0)')
                ->where('balance_amount', '>', 0)->whereDate('due_date', '<', today()), 'overdue_base')
            ->selectSub(fn ($query) => $query->from('purchase_invoices')->selectRaw('MAX(updated_at)')
                ->whereColumn('purchase_invoices.vendor_id', 'vendors.user_id')->where('purchase_invoices.created_by', $tenantId), 'last_activity_at');

        $view = $request->string('view', 'all')->value();
        if ($view === 'outstanding') {
            $query->whereExists(fn ($q) => $bills($q)->selectRaw('1')->where('balance_amount', '>', 0));
        } elseif ($view === 'overdue') {
            $query->whereExists(fn ($q) => $bills($q)->selectRaw('1')->where('balance_amount', '>', 0)->whereDate('due_date', '<', today()));
        } elseif ($view === 'portal_disabled') {
            $query->whereHas('user', fn ($q) => $q->where(fn ($q) => $q->where('is_enable_login', false)->orWhere('is_disable', true)));
        } elseif ($view === 'inactive') {
            $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('purchase_invoices')
                ->whereColumn('purchase_invoices.vendor_id', 'vendors.user_id')->where('purchase_invoices.created_by', $tenantId)
                ->where('purchase_invoices.updated_at', '>=', now()->subDays(90)));
        }

        $direction = $request->string('direction', 'asc')->lower()->value() === 'desc' ? 'desc' : 'asc';
        $sortColumn = match ($request->string('sort', 'company_name')->value()) {
            'outstanding' => 'outstanding_base',
            'overdue' => 'overdue_base',
            'last_activity' => 'last_activity_at',
            'created_at' => 'vendors.created_at',
            default => 'vendors.company_name',
        };

        if ($search !== '') {
            $escapedSearch = addcslashes(mb_strtolower($search), '%_\\');
            $companyWordPrefix = '(^|[^[:alnum:]])' . preg_quote(mb_strtolower($search), '/');
            $query->orderByRaw(
                'CASE
                    WHEN LOWER(vendors.company_name) = ? THEN 0
                    WHEN LOWER(vendors.company_name) LIKE ? ESCAPE \'\\\\\' THEN 1
                    WHEN LOWER(vendors.company_name) REGEXP ? THEN 2
                    WHEN LOWER(vendors.vendor_code) = ? THEN 3
                    WHEN LOWER(vendors.vendor_code) LIKE ? ESCAPE \'\\\\\' THEN 4
                    WHEN LOWER(vendors.contact_person_name) LIKE ? ESCAPE \'\\\\\' THEN 5
                    ELSE 6
                END',
                [$search, $escapedSearch . '%', $companyWordPrefix, $search, $escapedSearch . '%', $escapedSearch . '%']
            );
        }

        return $query->orderBy($sortColumn, $direction)->paginate(20, ['*'], 'directory_page')->withQueryString();
    }

    /**
     * Company-wide totals for the summary cards (same vendor visibility as the list, posted bills only).
     */
    public function summary(int $tenantId): array
    {
        $vendors = Vendor::query()
            ->where('vendors.created_by', $tenantId)
            ->when(! auth()->user()->can('manage-any-vendors'), fn ($query) => $query->where('vendors.creator_id', auth()->id()));

        $openBills = \Illuminate\Support\Facades\DB::table('purchase_invoices')
            ->where('purchase_invoices.created_by', $tenantId)
            ->where('purchase_invoices.status', '!=', 'draft')
            ->where('purchase_invoices.balance_amount', '>', 0)
            ->whereIn('purchase_invoices.vendor_id', (clone $vendors)->select('vendors.user_id'));

        return [
            'total' => (clone $vendors)->count(),
            'owed_vendors' => (clone $openBills)->distinct()->count('purchase_invoices.vendor_id'),
            'owed_amount' => round((float) (clone $openBills)->sum(\Illuminate\Support\Facades\DB::raw('balance_amount * COALESCE(NULLIF(exchange_rate, 0), 1)')), 2),
            'overdue_amount' => round((float) (clone $openBills)->whereDate('purchase_invoices.due_date', '<', today())->sum(\Illuminate\Support\Facades\DB::raw('balance_amount * COALESCE(NULLIF(exchange_rate, 0), 1)')), 2),
        ];
    }
}
