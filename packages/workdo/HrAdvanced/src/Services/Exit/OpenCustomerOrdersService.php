<?php

namespace Workdo\HrAdvanced\Services\Exit;

use App\Models\SalesInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Workdo\Hrm\Models\Employee;

/**
 * Customers of a leaving employee that still owe money or wait for delivery: the data behind the clearance item
 * "customers with open orders" (department head section). Read only; it never changes a sales record.
 *
 * An invoice belongs to the employee when
 *  - its salesperson (the quotation salesperson list) has the same e-mail as the employee's login, or
 *  - it has no salesperson and the employee created it.
 * An invoice is "open" when it is posted, partly paid or overdue and still has a balance (SalesInvoice::RECEIVABLE_STATUSES).
 * The sales module has no delivery status, so "not delivered" cannot be told apart from "not paid".
 */
class OpenCustomerOrdersService
{
    public const LIMIT = 200;

    public function available(): bool
    {
        return class_exists(SalesInvoice::class) && Schema::hasTable('sales_invoices');
    }

    /**
     * @return array{available: bool, matched_by: string|null, count: int, customers: int, total_balance: float, truncated: bool, rows: array<int, array<string, mixed>>}
     */
    public function forEmployee(int $companyId, Employee $employee): array
    {
        $empty = ['available' => $this->available(), 'matched_by' => null, 'count' => 0, 'customers' => 0, 'total_balance' => 0.0, 'truncated' => false, 'rows' => []];
        if (!$empty['available'] || !$employee->user_id) {
            return $empty;
        }
        $email = (string) DB::table('users')->where('id', $employee->user_id)->value('email');
        $salespersonIds = ($email !== '' && Schema::hasTable('quotation_salespersons'))
            ? DB::table('quotation_salespersons')->where('created_by', $companyId)->whereRaw('lower(email) = ?', [mb_strtolower($email)])->pluck('id')->all()
            : [];

        $query = SalesInvoice::query()
            ->where('created_by', $companyId)
            ->whereIn('status', SalesInvoice::RECEIVABLE_STATUSES)
            ->where('balance_amount', '>', 0)
            ->where(function ($q) use ($salespersonIds, $employee) {
                if ($salespersonIds) {
                    $q->whereIn('salesperson_id', $salespersonIds);
                    $q->orWhere(fn ($w) => $w->whereNull('salesperson_id')->where('creator_id', $employee->user_id));
                } else {
                    $q->whereNull('salesperson_id')->where('creator_id', $employee->user_id);
                }
            });

        $total = (clone $query)->count();
        $invoices = $query->orderBy('due_date')->orderBy('id')->limit(self::LIMIT)->get();
        $names = DB::table('users')->whereIn('id', $invoices->pluck('customer_id')->unique())->pluck('name', 'id');

        $rows = $invoices->map(fn (SalesInvoice $i) => [
            'id' => $i->id,
            'number' => $i->invoice_number,
            'customer_id' => $i->customer_id,
            'customer' => $names[$i->customer_id] ?? '-',
            'invoice_date' => $i->invoice_date?->toDateString(),
            'due_date' => $i->due_date?->toDateString(),
            'status' => $i->status,
            'total' => (float) $i->total_amount,
            'paid' => (float) $i->paid_amount,
            'balance' => (float) $i->balance_amount,
            'overdue' => $i->due_date !== null && $i->due_date->isPast(),
        ])->values()->all();

        return [
            'available' => true,
            'matched_by' => $salespersonIds ? 'salesperson' : 'creator',
            'count' => $total,
            'customers' => $invoices->pluck('customer_id')->unique()->count(),
            'total_balance' => round((float) $invoices->sum('balance_amount'), 2),
            'truncated' => $total > self::LIMIT,
            'rows' => $rows,
        ];
    }
}
