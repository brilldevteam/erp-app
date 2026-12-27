<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\Account\Models\VendorPayment;
use Workdo\Account\Models\VendorPaymentAllocation;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\DebitNoteApplication;
use Workdo\Account\Http\Requests\StoreVendorPaymentRequest;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\BankTransactionsService;
use Workdo\Account\Services\OutstandingDocumentService;
use App\Models\User;
use App\Models\PurchaseInvoice;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Workdo\Account\Events\CreateVendorPayment;
use Workdo\Account\Events\UpdateVendorPaymentStatus;
use Workdo\Account\Events\DestroyVendorPayment; 
use App\Models\EmailTemplate;
use App\Models\DocumentTemplate;
use Illuminate\Validation\ValidationException;

class VendorPaymentController extends Controller
{
    protected $journalService;
    protected $bankTransactionsService;

    public function __construct(JournalService $journalService, BankTransactionsService $bankTransactionsService)
    {
        $this->journalService = $journalService;
        $this->bankTransactionsService = $bankTransactionsService;
    }

    public function index(Request $request)
    {
        if(Auth::user()->can('manage-vendor-payments')){
            $visiblePayments = fn () => VendorPayment::where(function($q) {
                if(Auth::user()->can('manage-any-vendor-payments')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-vendor-payments')) {
                    $q->where('creator_id', Auth::id())->orWhere('vendor_id',Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

            $query = $visiblePayments()->with($this->paymentRelations());

            // Apply filters
            if ($request->vendor_id) {
                $query->where('vendor_id', $request->vendor_id);
            }
            if ($request->status) {
                $query->where('status', $request->status);
            }
            if ($request->search) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('payment_number', 'like', "%{$search}%")
                        ->orWhere('reference_number', 'like', "%{$search}%")
                        ->orWhereHas('vendor', fn ($vendor) => $vendor->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('vendorDetails', function ($vendor) use ($search) {
                            $vendor->where('company_name', 'like', "%{$search}%")
                                ->orWhere('contact_person_name', 'like', "%{$search}%");
                        });
                });
            }
            if ($request->date_from) {
                $query->whereDate('payment_date', '>=', $request->date_from);
            }
            if ($request->date_to) {
                $query->whereDate('payment_date', '<=', $request->date_to);
            }
            if ($request->bank_account_id) {
                $query->where('bank_account_id', $request->bank_account_id);
            }

            $sortField = $request->get('sort', 'created_at');
            $sortDirection = $request->get('direction') === 'asc' ? 'asc' : 'desc';
            if (!in_array($sortField, ['payment_number', 'payment_date', 'payment_amount', 'status', 'created_at'], true)) {
                $sortField = 'created_at';
            }
            // Imported payments share timestamps, so the id keeps page order stable.
            $query->orderBy($sortField, $sortDirection)->orderBy('id', 'desc');

            $perPage = in_array((int) $request->get('per_page'), [10, 25, 50, 100], true) ? (int) $request->get('per_page') : 10;
            $payments = $query->paginate($perPage);
            $vendors = User::where('type', 'vendor')
                ->where('created_by', creatorId())
                ->orderBy('name')
                ->get(['id', 'name', 'preferred_currency_code']);

            $bankAccounts = BankAccount::where('is_active', true)
                ->where('created_by', creatorId())
                ->orderBy('account_name')
                ->get(['id', 'account_name', 'account_number']);

            return Inertia::render('Account/VendorPayments/Index', [
                'payments' => $payments,
                'vendors' => $vendors,
                'bankAccounts' => $bankAccounts,
                'summary' => [
                    'total' => $visiblePayments()->count(),
                    'cleared' => $visiblePayments()->where('status', 'cleared')->count(),
                    'pending' => $visiblePayments()->where('status', 'pending')->count(),
                ],
                'filters' => $request->only(['vendor_id', 'status', 'search', 'bank_account_id', 'date_from', 'date_to', 'sort', 'direction', 'per_page'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreVendorPaymentRequest $request)
    {
        if(Auth::user()->can('create-vendor-payments')){
            // Validate that at least one invoice allocation exists
            if (!$request->allocations || count($request->allocations) === 0) {
                return back()->with('error', __('At least one invoice allocation is required to create a payment.'));
            }

            $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)
                ->transactionValues($request->validated(), 'payment_amount');
            $allocationInvoiceQuery = PurchaseInvoice::query()
                ->whereIn('id', collect($request->allocations)->pluck('invoice_id'))
                ->where('vendor_id', $request->vendor_id)
                ->where('created_by', creatorId());
            $allocationInvoices = OutstandingDocumentService::apply($allocationInvoiceQuery)
                ->get()
                ->keyBy('id');
            $allocationDebitNotes = DebitNote::query()
                ->whereIn('id', collect($request->debit_notes ?? [])->pluck('debit_note_id'))
                ->where('vendor_id', $request->vendor_id)
                ->where('created_by', creatorId())
                ->get()->keyBy('id');

            if (collect($request->allocations)->pluck('invoice_id')->unique()->count() !== $allocationInvoices->count()) {
                throw ValidationException::withMessages([
                    'allocations' => __('Select payable invoices belonging to this vendor.'),
                ]);
            }

            foreach (collect($request->allocations)->groupBy('invoice_id') as $invoiceId => $invoiceAllocations) {
                $invoice = $allocationInvoices->get($invoiceId);
                if (!$invoice || $invoice->balance_amount <= 0 || in_array($invoice->status, ['draft', 'cancelled', 'paid'], true)) {
                    throw ValidationException::withMessages([
                        'allocations' => __('The selected invoice is not available for this vendor payment.'),
                    ]);
                }
                if ($invoiceAllocations->sum('amount') > (float) $invoice->balance_amount + 0.01) {
                    throw ValidationException::withMessages([
                        'allocations' => __('Invoice allocation cannot exceed the invoice balance.'),
                    ]);
                }
            }

            foreach (collect($request->debit_notes ?? [])->groupBy('debit_note_id') as $debitNoteId => $noteApplications) {
                $debitNote = $allocationDebitNotes->get($debitNoteId);
                if (!$debitNote || $noteApplications->sum('amount') > (float) $debitNote->balance_amount + 0.01) {
                    throw ValidationException::withMessages([
                        'debit_notes' => __('Debit note applications cannot exceed the available balance.'),
                    ]);
                }
            }
            // Bills must be in the payment currency, so allocations are compared in that currency: a rate that moved since
            // the bill changes only the base amounts (the exchange gain or loss), never how much of the bill is paid.
            $totalInvoiceAmount = (float) collect($request->allocations)->sum(fn ($allocation) => (float) $allocation['amount']);
            $totalDebitNoteAmount = (float) collect($request->debit_notes ?? [])->sum(function ($debitNote) use ($allocationDebitNotes, $currency) {
                return $this->inPaymentCurrency((float) $debitNote['amount'], $allocationDebitNotes->get($debitNote['debit_note_id']), $currency);
            });

            $requestedInvoiceIds = collect($request->allocations)->pluck('invoice_id')->unique();
            if ($requestedInvoiceIds->count() !== $allocationInvoices->count()) {
                throw ValidationException::withMessages([
                    'allocations' => __('Select valid outstanding bills for this vendor.'),
                ]);
            }

            foreach (collect($request->allocations)->groupBy('invoice_id') as $invoiceId => $allocations) {
                if ((float) $allocations->sum('amount') > (float) $allocationInvoices->get($invoiceId)->balance_amount + 0.01) {
                    throw ValidationException::withMessages([
                        'allocations' => __('Bill allocation cannot exceed the outstanding bill balance.'),
                    ]);
                }
            }

            // Every applied debit note must belong to this company and vendor.
            if (collect($request->debit_notes ?? [])->pluck('debit_note_id')->unique()->count() !== $allocationDebitNotes->count()) {
                return back()->with('error', __('Select valid debit notes for this vendor.'));
            }

            // Validate debit note amount doesn't exceed invoice allocation amount
            if ($request->debit_notes) {
                if ($totalDebitNoteAmount > $totalInvoiceAmount + 0.01) {
                    return back()->with('error', __('Debit note amount cannot exceed the total invoice allocation amount.'));
                }
            }

            if ($totalInvoiceAmount > (float) $request->payment_amount + $totalDebitNoteAmount + 0.01) {
                return back()->with('error', __('Invoice allocations cannot exceed the payment and debit note total.'));
            }

            // The payment and its allocations are saved together, or nothing is.
            $payment = app(AuditTrail::class)->created(function () use ($request, $currency, $allocationInvoices, $allocationDebitNotes) {
                // Create payment
                $payment = new VendorPayment();
                $payment->payment_date = $request->payment_date;
                $payment->payment_mode = $request->payment_mode;
                $payment->vendor_id = $request->vendor_id;
                $payment->bank_account_id = $request->bank_account_id;
                $payment->reference_number = $request->reference_number;
                $payment->payment_amount = $request->payment_amount;
                $bankCurrency = BankAccount::whereKey($request->bank_account_id)->where('created_by', creatorId())->value('currency_code');
                // The account is in the payment currency, or in the base currency (its register then takes the base equivalent).
                if ($bankCurrency && !in_array(strtoupper($bankCurrency), [$currency['currency_code'], $currency['base_currency_code']], true)) {
                    throw ValidationException::withMessages(['bank_account_id' => __('Select a bank account in the payment currency or the base currency.')]);
                }
                $payment->currency_code = $currency['currency_code'];
                $payment->base_currency_code = $currency['base_currency_code'];
                $payment->exchange_rate = $currency['exchange_rate'];
                $payment->base_amount = $currency['base_amount'];
                $payment->notes = $request->notes;
                $payment->creator_id = Auth::id();
                $payment->created_by = creatorId();
                $payment->save();

                // Create allocations if provided
                if ($request->allocations) {
                    foreach ($request->allocations as $allocation) {
                        $invoice = $allocationInvoices->get($allocation['invoice_id']);
                        if (!$invoice || $this->documentCurrency($invoice, $currency) !== $currency['currency_code']) {
                            throw ValidationException::withMessages([
                                'allocations' => __('All bills must use the payment currency.'),
                            ]);
                        }
                        $carryingBase = round((float) $allocation['amount'] * (float) ($invoice->exchange_rate ?: 1), 2);
                        $settlementBase = round((float) $allocation['amount'] * (float) $currency['exchange_rate'], 2);
                        $paymentAllocation = new VendorPaymentAllocation();
                        $paymentAllocation->payment_id = $payment->id;
                        $paymentAllocation->invoice_id = $allocation['invoice_id'];
                        $paymentAllocation->allocated_amount = $allocation['amount'];
                        $paymentAllocation->carrying_base_amount = $carryingBase;
                        $paymentAllocation->settlement_base_amount = $settlementBase;
                        $paymentAllocation->exchange_difference = round($settlementBase - $carryingBase, 2);
                        $paymentAllocation->save();
                    }
                }

                // Handle debit notes if provided
                if ($request->debit_notes) {
                    foreach ($request->debit_notes as $debitNote) {
                        $debitNoteModel = $allocationDebitNotes->get($debitNote['debit_note_id']);
                        if (!$debitNoteModel) continue;

                        // Create debit note application entry
                        DebitNoteApplication::create([
                            'debit_note_id' => $debitNote['debit_note_id'],
                            'payment_id' => $payment->id,
                            'applied_amount' => $debitNote['amount'],
                            'application_date' => $request->payment_date,
                            'creator_id' => Auth::id(),
                            'created_by' => creatorId()
                        ]);
                    }
                }

                return $payment;
            });

            // Dispatch event
            CreateVendorPayment::dispatch($request, $payment);

            return redirect()->route('account.vendor-payments.index')->with('success', __('The vendor payment has been created successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function getOutstandingInvoices($vendorId)
    {
        abort_unless(Auth::user()->can('create-vendor-payments'), 403);

        $vendorExists = User::whereKey($vendorId)
            ->where('type', 'vendor')
            ->where('created_by', creatorId())
            ->exists();
        abort_unless($vendorExists, 404);

        $invoiceQuery = PurchaseInvoice::where('vendor_id', $vendorId)
            ->where('created_by', creatorId());
        $invoices = OutstandingDocumentService::apply($invoiceQuery)
            ->get(['id', 'invoice_number', 'invoice_date', 'total_amount', 'balance_amount', 'status', 'currency_code', 'base_currency_code', 'exchange_rate']);

        $debitNotes = DebitNote::where('vendor_id', $vendorId)
            ->where('balance_amount', '>', 0)
            ->whereIn('status', ['approved', 'partial'])
            ->where('created_by', creatorId())
            ->get(['id', 'debit_note_number', 'balance_amount', 'total_amount', 'status', 'currency_code', 'base_currency_code', 'exchange_rate']);

        return response()->json([
            'invoices' => $invoices,
            'debitNotes' => $debitNotes
        ]);
    }

    public function updateStatus(Request $request, VendorPayment $vendorPayment)
    {
        if(Auth::user()->can('cleared-vendor-payments') && $vendorPayment->created_by == creatorId()){
            if (!in_array($request->status, ['cleared', 'cancelled'], true)) {
                return back()->with('error', __('Choose a valid payment status.'));
            }

            try {
                // Locked and re-checked inside one transaction: a second click or a second tab cannot post
                // the journal, the bank entry and the bill balances twice.
                $updated = app(AuditTrail::class)->record($vendorPayment, $request->status, function () use ($request, $vendorPayment) {
                    $locked = VendorPayment::whereKey($vendorPayment->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status !== 'pending') {
                        return false;
                    }

                    if ($request->status === 'cleared') {
                        if ($locked->payment_amount > 0) {
                            $this->journalService->createVendorPaymentJournal($locked);
                            $this->bankTransactionsService->createVendorPayment($locked);
                        }
                        // Update invoice balances
                        foreach ($locked->allocations as $allocation) {
                            app(AuditTrail::class)->record($allocation->invoice, 'payment_applied', function () use ($allocation) {
                                // Read again after the lock, so two payments cleared together both count.
                                $invoice = $allocation->invoice()->lockForUpdate()->first();
                                $invoice->paid_amount += $allocation->allocated_amount;
                                $state = OutstandingDocumentService::paymentState(
                                    (float) $invoice->total_amount,
                                    (float) $invoice->paid_amount
                                );
                                $invoice->balance_amount = $state['balance_amount'];
                                $invoice->status = $state['status'];
                                $invoice->save();
                            });
                        }

                        // Debit notes are used up only when the payment clears, not when it is cancelled.
                        foreach (DebitNoteApplication::where('payment_id', $locked->id)->get() as $debitNote) {
                            $debitNoteModel = DebitNote::where('created_by', $locked->created_by)->lockForUpdate()->find($debitNote['debit_note_id']);
                            if (!$debitNoteModel) continue;
                            app(AuditTrail::class)->record($debitNoteModel, 'applied', function () use ($debitNoteModel, $debitNote) {
                                $debitNoteModel->applied_amount += $debitNote['applied_amount'];
                                $debitNoteModel->balance_amount = $debitNoteModel->total_amount - $debitNoteModel->applied_amount;
                                $debitNoteModel->status = $debitNoteModel->balance_amount <= 0 ? 'applied' : 'partial';
                                $debitNoteModel->save();
                            });
                        }
                    }

                    $locked->update(['status' => $request->status]);

                    return true;
                });

                if (!$updated) {
                    return back()->with('error', __('This payment is no longer pending, so its status was not changed.'));
                }
                $vendorPayment->refresh();

                 // Dispatch event
                 UpdateVendorPaymentStatus::dispatch($request, $vendorPayment);

                if($vendorPayment->status == "cleared"){
                    // Send email notification
                    if(company_setting('Vendor Payment') == 'on') {
                        $vendorPayment->load('vendor');
                        $emailData = [
                            'payment_number'   => $vendorPayment->payment_number ?? null,
                            'payment_date'     => $vendorPayment->payment_date ? \Carbon\Carbon::parse($vendorPayment->payment_date)->format('d M Y') : null,
                            'vendor_name'      => $vendorPayment->vendor->name ?? null,
                            'payment_amount'   => number_format($vendorPayment->payment_amount, 2),
                            'reference_number' => $vendorPayment->reference_number ?? null,
                        ];
                        $message = EmailTemplate::sendEmailTemplate('Vendor Payment', [$vendorPayment->vendor->email ?? null], $emailData);
                        if($message['is_success'] == false && !empty($message['error'])) {
                            return back()
                                ->with('success', __('The payment status are updated successfully.'))
                                ->with('error', $message['error']);
                        }
                    }
                }

                return back()->with('success', __('The payment status are updated successfully.'));
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function voucher(VendorPayment $vendorPayment)
    {
        $canViewOwnPayment = $vendorPayment->vendor_id === Auth::id() || $vendorPayment->creator_id === Auth::id();

        if (!Auth::user()->can('view-vendor-payments') || ($vendorPayment->created_by != creatorId() && !$canViewOwnPayment)) {
            return back()->with('error', __('Permission denied'));
        }

        $vendorPayment->load($this->paymentRelations(includePortalEmail: true));

        $paymentTemplate = DocumentTemplate::query()
            ->forCompany((int) $vendorPayment->created_by)
            ->forType(DocumentTemplate::TYPE_PAYMENT)
            ->active()
            ->where('is_default', true)
            ->first();

        return Inertia::render('Account/VendorPayments/Voucher', [
            'payment' => $vendorPayment,
            'documentTemplate' => $paymentTemplate,
            'requiresPaymentTemplate' => $paymentTemplate === null,
        ]);
    }
    public function destroy(VendorPayment $vendorPayment)
    {
        if(Auth::user()->can('delete-vendor-payments') && $vendorPayment->created_by == creatorId() && $vendorPayment->status === 'pending'){

            // Dispatch event before deletion
            $deleted = app(AuditTrail::class)->record($vendorPayment, 'deleted', function () use ($vendorPayment) {
                DestroyVendorPayment::dispatch($vendorPayment);

                return $vendorPayment->delete();
            }, status: 'pending');
            if ($deleted === false) {
                return back()->with('error', __('This payment is no longer pending, so its status was not changed.'));
            }
            return back()->with('success', __('The vendor payment has been deleted.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    /** A document's currency. Documents saved before multi-currency have none: they are in their base currency. */
    private function documentCurrency($document, array $currency): string
    {
        return strtoupper((string) ($document->currency_code ?: ($document->base_currency_code ?: $currency['base_currency_code'])));
    }

    /** A credit in the payment currency: as is when it shares that currency, otherwise through its base amount. */
    private function inPaymentCurrency(float $amount, $note, array $currency): float
    {
        if (!$note || $this->documentCurrency($note, $currency) === $currency['currency_code']) {
            return $amount;
        }

        $paymentRate = (float) $currency['exchange_rate'];

        return $paymentRate > 0 ? $amount * (float) ($note->exchange_rate ?: 1) / $paymentRate : $amount;
    }

    private function paymentRelations(bool $includePortalEmail = false): array
    {
        return [
            $includePortalEmail ? 'vendor:id,name,email' : 'vendor:id,name',
            'vendorDetails:user_id,company_name,contact_person_name,contact_person_email',
            'bankAccount:id,account_name,account_number',
            'allocations:id,payment_id,invoice_id,allocated_amount,carrying_base_amount,settlement_base_amount,exchange_difference',
            'allocations.invoice:id,invoice_number,invoice_date,total_amount,balance_amount,currency_code,exchange_rate',
            'debitNoteApplications:id,payment_id,debit_note_id,applied_amount,application_date',
            'debitNoteApplications.debitNote:id,debit_note_number,currency_code',
        ];
    }
}
