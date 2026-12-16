<?php

namespace App\Services\BulkImport;

use App\Models\BulkImport;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Services\Audit\AuditDocuments;
use App\Services\Audit\AuditTrail;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\BankTransfer;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\Revenue;
use Workdo\Account\Models\VendorPayment;
use Workdo\PettyCashManagement\Models\PettyCash;

/**
 * Imports one document of an Excel file, with all its rows, and writes one audit record for it in the same
 * transaction. Nothing is recorded for a skipped document. Master records are not in the audit trail yet.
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
    ];

    public function __construct(private readonly AuditTrail $audit) {}

    /** $identity is the document number in lower case, as the import definitions compare it. */
    public function run(BulkImport $import, string $identity, Closure $work): mixed
    {
        return $this->audit->withSource('import', function () use ($import, $identity, $work) {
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

    private function find(string $class, string $identity, int $tenantId): ?Model
    {
        $number = AuditDocuments::for(new $class)['number'];

        return $class::where('created_by', $tenantId)
            ->when($class === JournalEntry::class, fn ($query) => $query->where('entry_type', 'manual'))
            ->whereRaw("LOWER({$number}) = ?", [$identity])
            ->first();
    }
}
