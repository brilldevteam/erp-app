<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\CustomerPaymentAllocation;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\CreditNoteApplication;
use Workdo\Account\Http\Requests\StoreCustomerPaymentRequest;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\BankTransactionsService;
use App\Models\User;
use App\Models\SalesInvoice;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\Account\Events\CreateCustomerPayment;
use Workdo\Account\Events\UpdateCustomerPaymentStatus;
use Workdo\Account\Events\DestroyCustomerPayment;
use App\Models\EmailTemplate;
use App\Models\DocumentTemplate;

class CustomerPaymentController extends Controller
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
        if(Auth::user()->can('manage-customer-payments')){
            $visiblePayments = fn () => CustomerPayment::where(function($q) {
                if(Auth::user()->can('manage-any-customer-payments')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-customer-payments')) {
                    $q->where('creator_id', Auth::id())->orWhere('customer_id',Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

            $query = $visiblePayments()->with($this->paymentRelations());

            // Apply filters
            if ($request->customer_id) {
                $query->where('customer_id', $request->customer_id);
            }
            if ($request->status) {
                $query->where('status', $request->status);
            }
            if ($request->search) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('payment_number', 'like', "%{$search}%")
                        ->orWhere('reference_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('customerDetails', function ($customer) use ($search) {
                            $customer->where('company_name', 'like', "%{$search}%")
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
            $customers = User::query()
                ->accountingCustomers(creatorId())
                ->orderBy('name')
                ->get(['id', 'name', 'preferred_currency_code']);

            $bankAccounts = BankAccount::where('is_active', true)
                ->where('created_by', creatorId())
                ->orderBy('account_name')
                ->get(['id', 'account_name', 'account_number']);

            return Inertia::render('Account/CustomerPayments/Index', [
                'payments' => $payments,
                'customers' => $customers,
                'bankAccounts' => $bankAccounts,
                'summary' => [
                    'total' => $visiblePayments()->count(),
                    'cleared' => $visiblePayments()->where('status', 'cleared')->count(),
                    'pending' => $visiblePayments()->where('status', 'pending')->count(),
                ],
                'filters' => $request->only(['customer_id', 'status', 'search', 'bank_account_id', 'date_from', 'date_to', 'sort', 'direction', 'per_page'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreCustomerPaymentRequest $request)
    {
        if(Auth::user()->can('create-customer-payments')){
            $allocations = collect($request->input('allocations', []));
            $creditNotes = collect($request->input('credit_notes', []));
            $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)
                ->transactionValues($request->validated(), 'payment_amount');
            $allocationInvoices = SalesInvoice::query()
                ->whereIn('id', $allocations->pluck('invoice_id'))
                ->where('customer_id', $request->customer_id)
                ->where('created_by', creatorId())
                ->get()->keyBy('id');
            $allocationCreditNotes = CreditNote::query()
                ->whereIn('id', $creditNotes->pluck('credit_note_id'))
                ->where('customer_id', $request->customer_id)
                ->where('created_by', creatorId())
                ->get()->keyBy('id');

            foreach ($allocations->groupBy('invoice_id') as $invoiceId => $invoiceAllocations) {
                $invoice = $allocationInvoices->get($invoiceId);
                if (!$invoice || $invoiceAllocations->sum('amount') > (float) $invoice->balance_amount + 0.01) {
                    throw ValidationException::withMessages([
                        'allocations' => __('Invoice allocations cannot exceed the invoice balance.'),
                    ]);
                }
            }

            foreach ($creditNotes->groupBy('credit_note_id') as $creditNoteId => $noteApplications) {
                $creditNote = $allocationCreditNotes->get($creditNoteId);
                if (!$creditNote || $noteApplications->sum('amount') > (float) $creditNote->balance_amount + 0.01) {
                    throw ValidationException::withMessages([
                        'credit_notes' => __('Credit note applications cannot exceed the available balance.'),
                    ]);
                }
            }
            // Invoices must be in the payment currency, so allocations are compared in that currency: a rate that moved since
            // the invoice changes only the base amounts (the exchange gain or loss), never how much of the invoice is paid.
            $totalInvoiceAmount = (float) $allocations->sum(fn ($allocation) => (float) $allocation['amount']);
            $totalCreditNoteAmount = (float) $creditNotes->sum(function ($creditNote) use ($allocationCreditNotes, $currency) {
                return $this->inPaymentCurrency((float) $creditNote['amount'], $allocationCreditNotes->get($creditNote['credit_note_id']), $currency);
            });

            // Validate credit note amount doesn't exceed invoice allocation amount
            if ($creditNotes->isNotEmpty()) {
                if ($totalCreditNoteAmount > $totalInvoiceAmount + 0.01) {
                    return back()->with('error', __('Credit note amount cannot exceed the total invoice allocation amount.'));
                }
            }

            if ($totalInvoiceAmount > (float) $request->payment_amount + $totalCreditNoteAmount + 0.01) {
                return back()->with('error', __('Invoice allocations cannot exceed the payment and credit note total.'));
            }

            try {
                $payment = app(AuditTrail::class)->created(function () use ($request, $allocations, $creditNotes, $currency) {
                    $payment = new CustomerPayment();
                    $payment->payment_date = $request->payment_date;
                    $payment->payment_mode = $request->payment_mode;
                    $payment->customer_id = $request->customer_id;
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

                    foreach ($allocations as $allocation) {
                        $invoice = SalesInvoice::query()
                            ->whereKey($allocation['invoice_id'])
                            ->where('customer_id', $request->customer_id)
                            ->where('created_by', creatorId())
                            ->where('balance_amount', '>', 0)
                            ->whereNotIn('status', ['draft', 'cancelled'])
                            ->lockForUpdate()
                            ->first();

                        if (!$invoice) {
                            throw ValidationException::withMessages([
                                'allocations' => __('The selected invoice is not available for this customer payment.'),
                            ]);
                        }

                        if ((float) $allocation['amount'] > (float) $invoice->balance_amount) {
                            throw ValidationException::withMessages([
                                'allocations' => __('Invoice allocation cannot exceed the invoice balance.'),
                            ]);
                        }

                        if ($this->documentCurrency($invoice, $currency) !== $currency['currency_code']) {
                            throw ValidationException::withMessages([
                                'allocations' => __('All invoices must use the payment currency.'),
                            ]);
                        }

                        $carryingBase = round((float) $allocation['amount'] * (float) ($invoice->exchange_rate ?: 1), 2);
                        $settlementBase = round((float) $allocation['amount'] * (float) $currency['exchange_rate'], 2);

                        CustomerPaymentAllocation::create([
                            'payment_id' => $payment->id,
                            'invoice_id' => $allocation['invoice_id'],
                            'allocated_amount' => $allocation['amount'],
                            'carrying_base_amount' => $carryingBase,
                            'settlement_base_amount' => $settlementBase,
                            'exchange_difference' => round($settlementBase - $carryingBase, 2),
                            'creator_id' => Auth::id(),
                            'created_by' => creatorId(),
                        ]);
                    }

                    foreach ($creditNotes as $creditNote) {
                        $creditNoteModel = CreditNote::query()
                            ->whereKey($creditNote['credit_note_id'])
                            ->where('customer_id', $request->customer_id)
                            ->where('created_by', creatorId())
                            ->where('balance_amount', '>', 0)
                            ->lockForUpdate()
                            ->first();

                        if (!$creditNoteModel) {
                            throw ValidationException::withMessages([
                                'credit_notes' => __('The selected credit note is not available for this customer payment.'),
                            ]);
                        }

                        if ((float) $creditNote['amount'] > (float) $creditNoteModel->balance_amount) {
                            throw ValidationException::withMessages([
                                'credit_notes' => __('Credit note amount cannot exceed the available credit note balance.'),
                            ]);
                        }

                        CreditNoteApplication::create([
                            'credit_note_id' => $creditNote['credit_note_id'],
                            'payment_id' => $payment->id,
                            'applied_amount' => $creditNote['amount'],
                            'application_date' => $request->payment_date,
                            'creator_id' => Auth::id(),
                            'created_by' => creatorId()
                        ]);
                    }

                    return $payment;
                });
            } catch (ValidationException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                return back()->with('error', $exception->getMessage());
            }

            // Dispatch event
            CreateCustomerPayment::dispatch($request, $payment);

            $returnTo = $request->input('return_to');
            if (is_string($returnTo) && str_starts_with($returnTo, url('/'))) {
                return redirect()->to($returnTo)->with('success', __('The customer payment has been created successfully.'));
            }

            return redirect()->route('account.customer-payments.index')->with('success', __('The customer payment has been created successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }



    public function getOutstandingInvoices($customerId)
    {
        abort_unless(Auth::user()->can('create-customer-payments'), 403);

        $customerExists = User::query()
            ->accountingCustomers(creatorId())
            ->whereKey($customerId)
            ->exists();
        abort_unless($customerExists, 404);

        $invoices = SalesInvoice::where('customer_id', $customerId)
            ->where('balance_amount', '>', 0)
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->where('created_by', creatorId())
            ->get(['id', 'invoice_number', 'invoice_date', 'total_amount', 'balance_amount', 'status', 'currency_code', 'base_currency_code', 'exchange_rate']);

        $creditNotes = CreditNote::where('customer_id', $customerId)
            ->where('balance_amount', '>', 0)
            ->whereIn('status', ['approved', 'partial'])
            ->where('created_by', creatorId())
            ->get(['id', 'credit_note_number', 'balance_amount', 'total_amount', 'status', 'currency_code', 'base_currency_code', 'exchange_rate']);

        return response()->json([
            'invoices' => $invoices,
            'creditNotes' => $creditNotes
        ]);
    }

    public function updateStatus(Request $request, CustomerPayment $customerPayment)
    {
        if(Auth::user()->can('cleared-customer-payments') && $customerPayment->created_by == creatorId()){
            if (!in_array($request->status, ['cleared', 'cancelled'], true)) {
                return back()->with('error', __('Choose a valid payment status.'));
            }

            try {
                // Locked and re-checked inside one transaction: a second click or a second tab cannot post
                // the journal, the bank entry and the invoice balances twice.
                $updated = app(AuditTrail::class)->record($customerPayment, $request->status, function () use ($request, $customerPayment) {
                    $locked = CustomerPayment::whereKey($customerPayment->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status !== 'pending') {
                        return false;
                    }

                    if ($request->status === 'cleared') {
                        if ($locked->payment_amount > 0) {
                            $this->journalService->createCustomerPaymentJournal($locked);
                            $this->bankTransactionsService->createCustomerPayment($locked);
                        }
                        // Update invoice balances
                        foreach ($locked->allocations as $allocation) {
                            app(AuditTrail::class)->record($allocation->invoice, 'payment_applied', function () use ($allocation) {
                                // Read again after the lock, so two payments cleared together both count.
                                $invoice = $allocation->invoice()->lockForUpdate()->first();
                                $invoice->paid_amount += $allocation->allocated_amount;
                                // A bad-debt write-off (finance phase 2 D2b) stays out of the balance as well.
                                $invoice->balance_amount = $invoice->total_amount - $invoice->paid_amount - (float) ($invoice->written_off_amount ?? 0);

                                if ($invoice->balance_amount == 0) {
                                    $invoice->status = 'paid';
                                } elseif ($invoice->paid_amount > 0) {
                                    $invoice->status = 'partial';
                                }
                                $invoice->save();
                            });
                        }

                        // Credit notes are used up only when the payment clears, not when it is cancelled.
                        foreach (CreditNoteApplication::where('payment_id', $locked->id)->get() as $creditNote) {
                            $creditNoteModel = CreditNote::where('created_by', $locked->created_by)->lockForUpdate()->find($creditNote['credit_note_id']);
                            if (!$creditNoteModel) continue;
                            app(AuditTrail::class)->record($creditNoteModel, 'applied', function () use ($creditNoteModel, $creditNote) {
                                $creditNoteModel->applied_amount += $creditNote['applied_amount'];
                                $creditNoteModel->balance_amount = $creditNoteModel->total_amount - $creditNoteModel->applied_amount;
                                $creditNoteModel->status = $creditNoteModel->balance_amount <= 0 ? 'applied' : 'partial';
                                $creditNoteModel->save();
                            });
                        }
                    }

                    $locked->update(['status' => $request->status]);

                    return true;
                });

                if (!$updated) {
                    return back()->with('error', __('This payment is no longer pending, so its status was not changed.'));
                }
                $customerPayment->refresh();
                 // Dispatch event
                UpdateCustomerPaymentStatus::dispatch($request, $customerPayment);
                if($customerPayment->status == "cleared"){
                    // Send email notification
                    if(company_setting('Customer Payment') == 'on') {
                        $customerPayment->load('customer');
                        $emailData = [
                            'payment_number'   => $customerPayment->payment_number ?? null,
                            'payment_date'     => $customerPayment->payment_date ? \Carbon\Carbon::parse($customerPayment->payment_date)->format('d M Y') : null,
                            'customer_name'    => $customerPayment->customer->name ?? null,
                            'payment_amount'   => number_format($customerPayment->payment_amount, 2),
                            'reference_number' => $customerPayment->reference_number ?? null,
                        ];
                        $message = EmailTemplate::sendEmailTemplate('Customer Payment', [$customerPayment->customer->email ?? null], $emailData);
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

    public function applyDeposit(Request $request, CustomerPayment $customerPayment)
    {
        if (!Auth::user()->can('cleared-customer-payments') || $customerPayment->created_by != creatorId()) {
            return back()->with('error', __('Permission denied'));
        }

        $validated = $request->validate([
            'invoice_id' => 'required|integer|exists:sales_invoices,id',
            'amount' => 'required|numeric|min:0.01',
        ]);

        try {
            app(AuditTrail::class)->record($customerPayment, 'deposit_applied', function () use ($customerPayment, $validated) {
                $payment = CustomerPayment::query()
                    ->whereKey($customerPayment->id)
                    ->where('created_by', creatorId())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($payment->status !== 'cleared') {
                    throw ValidationException::withMessages([
                        'amount' => __('Only cleared customer deposits can be applied.'),
                    ]);
                }

                $invoice = SalesInvoice::query()
                    ->whereKey($validated['invoice_id'])
                    ->where('customer_id', $payment->customer_id)
                    ->where('created_by', creatorId())
                    ->whereNotIn('status', ['draft', 'cancelled'])
                    ->lockForUpdate()
                    ->first();

                if (!$invoice || (float) $invoice->balance_amount <= 0) {
                    throw ValidationException::withMessages([
                        'invoice_id' => __('The selected invoice is not available for this deposit.'),
                    ]);
                }

                $availableDepositBase = (float) $payment->available_deposit_base;
                $amount = (float) $validated['amount'];
                $amountBase = $amount * (float) ($invoice->exchange_rate ?: 1);

                if ($amountBase > $availableDepositBase + 0.01 || $amount > (float) $invoice->balance_amount) {
                    throw ValidationException::withMessages([
                        'amount' => __('The applied amount cannot exceed the available deposit or invoice balance.'),
                    ]);
                }

                CustomerPaymentAllocation::create([
                    'payment_id' => $payment->id,
                    'invoice_id' => $invoice->id,
                    'allocated_amount' => $amount,
                    'carrying_base_amount' => $amountBase,
                    'settlement_base_amount' => $amountBase,
                    'exchange_difference' => 0,
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId(),
                ]);

                app(AuditTrail::class)->record($invoice, 'payment_applied', function () use ($invoice, $amount) {
                    $invoice->paid_amount = (float) $invoice->paid_amount + $amount;
                    $invoice->balance_amount = max(0, (float) $invoice->total_amount - (float) $invoice->paid_amount - (float) ($invoice->written_off_amount ?? 0));
                    $invoice->status = $invoice->balance_amount <= 0 ? 'paid' : 'partial';
                    $invoice->save();
                });

                $this->journalService->createCustomerDepositApplicationJournal($payment, $invoice, $amountBase);
            });

            return back()->with('success', __('The customer deposit has been applied successfully.'));
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function receipt(CustomerPayment $customerPayment)
    {
        $canViewOwnPayment = $customerPayment->customer_id === Auth::id() || $customerPayment->creator_id === Auth::id();

        if (!Auth::user()->can('view-customer-payments') || ($customerPayment->created_by != creatorId() && !$canViewOwnPayment)) {
            return back()->with('error', __('Permission denied'));
        }

        $customerPayment->load($this->paymentRelations(includePortalEmail: true));

        $paymentTemplate = DocumentTemplate::query()
            ->forCompany((int) $customerPayment->created_by)
            ->forType(DocumentTemplate::TYPE_PAYMENT)
            ->active()
            ->where('is_default', true)
            ->first();

        return Inertia::render('Account/CustomerPayments/Receipt', [
            'payment' => $customerPayment,
            'documentTemplate' => $paymentTemplate,
            'requiresPaymentTemplate' => $paymentTemplate === null,
        ]);
    }
    public function destroy(CustomerPayment $customerPayment)
    {
        if(Auth::user()->can('delete-customer-payments') && $customerPayment->created_by == creatorId() && $customerPayment->status === 'pending'){

            // Dispatch event before deletion
            $deleted = app(AuditTrail::class)->record($customerPayment, 'deleted', function () use ($customerPayment) {
                DestroyCustomerPayment::dispatch($customerPayment);

                return $customerPayment->delete();
            }, status: 'pending');
            if ($deleted === false) {
                return back()->with('error', __('This payment is no longer pending, so its status was not changed.'));
            }
            return back()->with('success', __('The customer payment has been deleted.'));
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
            $includePortalEmail ? 'customer:id,name,email' : 'customer:id,name',
            'customerDetails:user_id,company_name,contact_person_name,contact_person_email',
            'bankAccount:id,account_name,account_number',
            'allocations:id,payment_id,invoice_id,allocated_amount,carrying_base_amount,settlement_base_amount,exchange_difference',
            'allocations.invoice:id,invoice_number,invoice_date,total_amount,balance_amount,currency_code,exchange_rate',
            'creditNoteApplications:id,payment_id,credit_note_id,applied_amount,application_date',
            'creditNoteApplications.creditNote:id,credit_note_number,currency_code',
        ];
    }
}
