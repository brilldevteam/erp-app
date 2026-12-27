<?php

namespace App\Services\BulkImport;

use App\Models\BulkImport;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\Warehouse;
use App\Services\Audit\AuditDocuments;
use App\Services\Audit\AuditTrail;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\BankTransfer;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\ExpenseCategories;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\Revenue;
use Workdo\Account\Models\RevenueCategories;
use Workdo\Account\Models\Vendor;
use Workdo\Account\Models\VendorPayment;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceTax;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\Quotation\Models\SalesQuotation;

/**
 * Imports one document of an Excel file, with all its rows, or one master record, and writes one audit record for it in
 * the same transaction. Nothing is recorded when it is skipped or stays the same.
 */
class AuditedImport
{
    private const DOCUMENTS = [
        'bank-transfers' => BankTransfer::class,
        'sales-invoices' => SalesInvoice::class,
        'purchase-invoices' => PurchaseInvoice::class,
        'customer-payments' => CustomerPayment::class,
        'vendor-payments' => VendorPayment::class,
        'revenues' => Revenue::class,
        'expenses' => Expense::class,
        'journal-entries' => JournalEntry::class,
        'petty-cashes' => PettyCash::class,
        'credit-notes' => CreditNote::class,
        'debit-notes' => DebitNote::class,
        'quotations' => SalesQuotation::class,
    ];

    /** Their definitions are a MasterRecordDefinition. */
    private const MASTER_RECORDS = [
        'customers' => Customer::class,
        'vendors' => Vendor::class,
        'product-service-categories' => ProductServiceCategory::class,
        'product-service-units' => ProductServiceUnit::class,
        'product-service-taxes' => ProductServiceTax::class,
        'product-service-items' => ProductServiceItem::class,
        'warehouses' => Warehouse::class,
        'account-types' => AccountType::class,
        'chart-of-accounts' => ChartOfAccount::class,
        'revenue-categories' => RevenueCategories::class,
        'expense-categories' => ExpenseCategories::class,
        'bank-accounts' => BankAccount::class,
    ];

    public function __construct(private readonly AuditTrail $audit) {}

    /** $row is the first row of the document, or the row of the master record. */
    public function run(BulkImport $import, EntityDefinition $definition, array $row, Closure $work): mixed
    {
        return $this->audit->withSource('import', function () use ($import, $definition, $row, $work) {
            if ($class = self::MASTER_RECORDS[$import->entity_type] ?? null) {
                return DB::transaction(fn () => $this->masterRecord($class, $definition->existingRecord($row, $import->tenant_id), $import->tenant_id, $work));
            }

            // The document number in lower case, as the import definitions compare it.
            $identity = $definition->identity($row);
            $class = self::DOCUMENTS[$import->entity_type] ?? null;
            if (!$class) {
                return DB::transaction($work);
            }

            if ($document = $this->find($class, $identity, $import->tenant_id)) {
                return $this->audit->record($document, 'changed', $work);
            }

            $result = null;
            $this->audit->created(function () use ($class, $identity, $import, $work, &$result) {
                $result = $work();

                return $this->find($class, $identity, $import->tenant_id);
            });

            return $result;
        });
    }

    private function masterRecord(string $class, ?Model $existing, int $tenantId, Closure $work): mixed
    {
        if ($existing) {
            return $this->audit->record($existing, 'changed', $work);
        }

        $result = null;
        $this->audit->created(function () use ($class, $tenantId, $work, &$result) {
            $result = $work();

            // The row made one new record. The search for it came first in this transaction, so records that others save meanwhile are not seen.
            return $class::where('created_by', $tenantId)->latest('id')->first();
        });

        return $result;
    }

    private function find(string $class, string $identity, int $tenantId): ?Model
    {
        $number = AuditDocuments::for(new $class)['number'];

        return $class::where('created_by', $tenantId)
            ->when($class === JournalEntry::class, fn ($query) => $query->where('entry_type', 'manual'))
            ->whereRaw("LOWER({$number}) = ?", [$identity])
            ->first();
    }
}
