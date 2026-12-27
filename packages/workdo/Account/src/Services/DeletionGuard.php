<?php

namespace Workdo\Account\Services;

use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\AuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CostCentre;
use Workdo\Account\Models\FinanceProject;
use Workdo\Hrm\Models\Allowance;
use Workdo\Hrm\Models\Deduction;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\Loan;
use Workdo\Hrm\Models\Overtime;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\WarehouseStock;

/**
 * Stops deletions that would take accounting history with them. The database deletes the linked rows by itself
 * (cascade), so without this check deleting an account also removes its journal lines, and deleting a bank account
 * also removes its payments, expenses and transfers. A warehouse or an item takes its POS sales and stock transfers along.
 */
class DeletionGuard
{
    /** Deletes the record unless it is in use; returns the reason when it is refused, null when it is deleted. */
    public function delete(ChartOfAccount|AccountType|BankAccount|Warehouse|ProductServiceItem|CostCentre|FinanceProject $record, ?callable $beforeDelete = null): ?string
    {
        return DB::transaction(function () use ($record, $beforeDelete) {
            // Holding the row makes a journal or payment that is being saved right now wait, so it cannot slip in after the check.
            $locked = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            $problem = match (true) {
                $locked instanceof ChartOfAccount => $this->accountProblem($locked),
                $locked instanceof AccountType => $this->accountTypeProblem($locked),
                $locked instanceof Warehouse => $this->warehouseProblem($locked),
                $locked instanceof ProductServiceItem => $this->productProblem($locked),
                $locked instanceof CostCentre => $locked->isUsed()
                    ? __('This cost centre is used, so it cannot be deleted. Make it inactive instead.')
                    : null,
                $locked instanceof FinanceProject => $locked->isUsed()
                    ? __('This project is used on entries and cannot be deleted. Close it instead.')
                    : null,
                default => $this->bankAccountProblem($locked),
            };
            if ($problem !== null) {
                return $problem;
            }

            app(AuditTrail::class)->record($locked, 'deleted', function () use ($locked, $beforeDelete) {
                if ($beforeDelete) {
                    $beforeDelete();
                }
                $this->recordLostStock($locked);
                $locked->delete();
            });

            return null;
        });
    }

    /**
     * Deletes a user unless invoices, payments or payrolls would go along; returns the reason when it is refused.
     * The owner of a company is never refused: deleting a company removes all its data on purpose.
     */
    public function deleteUser(User $user): ?string
    {
        return DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $owner = $user->type === 'company';
            if (!$owner && $problem = $this->partyUserProblem($user->id)) {
                return $problem;
            }

            // The database deletes the salary parts of the user and empties the user of the employee.
            $parts = [];
            foreach ($owner ? [] : [Employee::class => 'user_id', Allowance::class => 'employee_id', Deduction::class => 'employee_id',
                Loan::class => 'employee_id', Overtime::class => 'employee_id'] as $class => $column) {
                if (Schema::hasTable((new $class())->getTable())) {
                    $parts = [...$parts, ...$class::where($column, $user->id)->get()->all()];
                }
            }
            $audit = app(AuditTrail::class);
            $audit->record($user, 'deleted', fn () => $audit->affecting($parts, fn () => $user->delete()));

            return null;
        });
    }

    public function accountProblem(ChartOfAccount $account): ?string
    {
        if ($account->is_system_account) {
            return __('This is a system account and cannot be deleted.');
        }
        if (round((float) $account->opening_balance, 2) != 0) {
            return __('This account has an opening balance and cannot be deleted. Make it inactive instead.');
        }

        $uses = $this->uses($account->id, [
            [__('journal entries'), ['journal_entry_items' => ['account_id']]],
            [__('sub-accounts'), ['chart_of_accounts' => ['parent_account_id']]],
            [__('bank accounts'), ['bank_accounts' => ['gl_account_id'], 'bank_reconciliations' => ['gl_account_id']]],
            [__('invoices or bills'), ['sales_invoices' => ['revenue_account_id'], 'purchase_invoice_items' => ['account_id']]],
            [__('expenses or revenues'), ['expenses' => ['chart_of_account_id'], 'revenues' => ['chart_of_account_id']]],
            [__('categories'), ['expense_categories' => ['gl_account_id'], 'revenue_categories' => ['gl_account_id'], 'petty_cash_categories' => ['account_id']]],
            [__('budgets or balance sheets'), ['budget_allocations' => ['account_id'], 'balance_sheet_items' => ['account_id'], 'opening_balances' => ['account_id']]],
        ]);

        return $uses ? __('This account cannot be deleted because it is used in: :uses. Make it inactive instead.', ['uses' => $uses]) : null;
    }

    public function accountTypeProblem(AccountType $type): ?string
    {
        if ($type->is_system_type) {
            return __('This is a system account type and cannot be deleted.');
        }

        return DB::table('chart_of_accounts')->where('account_type_id', $type->id)->exists()
            ? __('This account type cannot be deleted because accounts use it.')
            : null;
    }

    public function bankAccountProblem(BankAccount $bank): ?string
    {
        $uses = $this->uses($bank->id, [
            [__('bank transactions'), ['bank_transactions' => ['bank_account_id']]],
            [__('bank transfers'), ['bank_transfers' => ['from_account_id', 'to_account_id']]],
            [__('payments'), ['customer_payments' => ['bank_account_id'], 'vendor_payments' => ['bank_account_id'],
                'sales_retainer_payments' => ['bank_account_id'], 'project_payments' => ['bank_account_id']]],
            [__('expenses or revenues'), ['expenses' => ['bank_account_id'], 'revenues' => ['bank_account_id']]],
            [__('petty cash, POS sales or payroll'), ['petty_cashes' => ['bank_account_id'], 'pos' => ['bank_account_id'], 'payrolls' => ['bank_account_id']]],
        ]);

        return $uses ? __('This bank account cannot be deleted because it is used in: :uses. Make it inactive instead.', ['uses' => $uses]) : null;
    }

    public function warehouseProblem(Warehouse $warehouse): ?string
    {
        $uses = $this->uses($warehouse->id, [
            [__('POS sales'), ['pos' => ['warehouse_id']]],
            [__('stock transfers'), ['transfers' => ['from_warehouse', 'to_warehouse']]],
        ]);

        return $uses ? __('This warehouse cannot be deleted because it is used in: :uses. Make it inactive instead.', ['uses' => $uses]) : null;
    }

    public function productProblem(ProductServiceItem $item): ?string
    {
        $uses = $this->uses($item->id, [
            [__('POS sales'), ['pos_items' => ['product_id']]],
            [__('stock transfers'), ['transfers' => ['product_id']]],
            [__('recipes'), ['recipe_items' => ['ingredient_id']]],
        ]);

        return $uses ? __('This item cannot be deleted because it is used in: :uses.', ['uses' => $uses]) : null;
    }

    /** The stock on hand goes with its warehouse or item; the record keeps how much it was. */
    private function recordLostStock(Model $record): void
    {
        $column = match (true) {
            $record instanceof Warehouse => 'warehouse_id',
            $record instanceof ProductServiceItem => 'product_id',
            default => null,
        };
        $stocks = $column ? WarehouseStock::where($column, $record->id)->where('quantity', '!=', 0)->orderBy('id')->get(['product_id', 'warehouse_id', 'quantity']) : collect();
        if ($stocks->isNotEmpty()) {
            app(AuditTrail::class)->summary($column === 'warehouse_id' ? 'warehouse' : 'product', (int) $record->created_by, $record->id, $record->name,
                'stock_deleted', ['stocks' => $stocks->toArray()]);
        }
    }

    /** The login of a deleted customer or vendor still carries its invoices, bills and payments. */
    public function partyUserProblem(int $userId): ?string
    {
        $uses = $this->uses($userId, [
            [__('customers or vendors'), ['customers' => ['user_id'], 'vendors' => ['user_id']]],
            [__('invoices or bills'), ['sales_invoices' => ['customer_id'], 'purchase_invoices' => ['vendor_id']]],
            [__('returns or credit notes'), ['sales_invoice_returns' => ['customer_id'], 'purchase_returns' => ['vendor_id'],
                'credit_notes' => ['customer_id'], 'debit_notes' => ['vendor_id']]],
            [__('payments'), ['customer_payments' => ['customer_id'], 'vendor_payments' => ['vendor_id'], 'sales_retainer_payments' => ['customer_id']]],
            [__('retainers'), ['sales_retainers' => ['customer_id']]],
            [__('quotations or purchase orders'), ['sales_quotations' => ['customer_id'], 'purchase_orders' => ['vendor_id']]],
            [__('payrolls'), ['payroll_entries' => ['employee_id']]],
            [__('journal entries'), ['journal_entry_items' => ['contact_id']]],
        ]);

        return $uses ? __('This user cannot be deleted because it is used in: :uses.', ['uses' => $uses]) : null;
    }

    /** @param  array<int, array{0: string, 1: array<string, array<int, string>>}>  $places  Name shown to the user, then table => columns. */
    private function uses(int $id, array $places): string
    {
        $found = [];
        foreach ($places as [$name, $tables]) {
            foreach ($tables as $table => $columns) {
                // Tables and columns of modules that are not installed are skipped.
                $columns = array_filter($columns, fn ($column) => Schema::hasColumn($table, $column));
                if ($columns && DB::table($table)->where(function ($query) use ($columns, $id) {
                    foreach ($columns as $column) {
                        $query->orWhere($column, $id);
                    }
                })->exists()) {
                    $found[] = $name;
                    break;
                }
            }
        }

        return implode(', ', $found);
    }
}
