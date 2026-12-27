<?php

namespace Workdo\Retainer\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Http\Controllers\Controller;
use Workdo\Retainer\Models\SalesRetainerPayment;
use Workdo\Retainer\Models\SalesRetainer;
use Workdo\Retainer\Models\RetainerPaymentAllocation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Models\BankAccount;
use Workdo\Retainer\Events\CreateRetainerPayment;
use Workdo\Retainer\Events\UpdateRetainerPaymentStatus;
use Workdo\Retainer\Events\DestroyRetainerPayment;
use Workdo\Retainer\Http\Requests\StoreSalesRetainerPaymentRequest;
use Workdo\Account\Services\BankTransactionsService;
use Illuminate\Validation\ValidationException;

class RetainerPaymentController extends Controller
{
    protected $bankTransactionsService;

    public function __construct(BankTransactionsService $bankTransactionsService)
    {
        $this->bankTransactionsService = $bankTransactionsService;
    }
    public function index(Request $request)
    {
        if (Auth::user()->can('manage-retainer-payments')) {
            $query = SalesRetainerPayment::with([
                'retainer:id,retainer_number',
                'customer:id,name',
                'customerDetails:user_id,company_name,contact_person_name',
                'bankAccount:id,account_name,account_number',
                'allocations:id,payment_id,retainer_id,allocated_amount',
                'allocations.retainer:id,retainer_number',
            ])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-retainer-payments')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-retainer-payments')) {
                        $q->where('creator_id', Auth::id())->orWhere('customer_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });

              // Apply filters
            if ($request->customer_id) {
                $query->where('customer_id', $request->customer_id);
            }
            if ($request->status) {
                $query->where('status', $request->status);
            }
            if ($request->search) {
                $search = trim((string) $request->search);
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
            if ($request->date_from && strtotime((string) $request->date_from)) {
                $query->whereDate('payment_date', '>=', $request->date_from);
            }
            if ($request->date_to && strtotime((string) $request->date_to)) {
                $query->whereDate('payment_date', '<=', $request->date_to);
            }
            if ($request->bank_account_id) {
                $query->where('bank_account_id', $request->bank_account_id);
            }

            $sortField     = in_array($request->get('sort'), ['payment_number', 'payment_date', 'payment_amount', 'status'], true) ? $request->get('sort') : 'created_at';
            $sortDirection = $request->get('direction') === 'asc' ? 'asc' : 'desc';
            $query->orderBy($sortField, $sortDirection);

            $payments = $query->paginate(min(100, max(1, (int) $request->get('per_page', 10))))->withQueryString();

            // Clients open this page too: the company's customers and bank accounts are only for people who work with payments.
            $canCreate = Auth::user()->can('create-retainer-payments');

            $customers = $canCreate || Auth::user()->can('manage-any-retainer-payments')
                ? User::where('type', 'client')->where('created_by', creatorId())->orderBy('name')->get(['id', 'name'])
                : [];

            $bankAccounts = $canCreate
                ? BankAccount::where('is_active', true)->where('created_by', creatorId())->orderBy('account_name')->get(['id', 'account_name', 'account_number'])
                : [];

            return Inertia::render('Retainer/RetainerPayments/Index', [
                'payments'     => $payments,
                'customers'    => $customers,
                'bankAccounts' => $bankAccounts,
                'filters'      => $request->only(['customer_id', 'status', 'search', 'date_from', 'date_to', 'bank_account_id'])
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreSalesRetainerPaymentRequest $request)
    {
        if (Auth::user()->can('create-retainer-payments')) {
            if (!$request->allocations || count($request->allocations) === 0) {
                return back()->with('error', __('At least one retainer allocation is required to create a payment.'));
            }

            $allocations = collect($request->allocations);
            $retainers = SalesRetainer::query()
                ->whereIn('id', $allocations->pluck('retainer_id'))
                ->where('customer_id', $request->customer_id)
                ->where('created_by', creatorId())
                ->whereIn('status', ['accepted', 'partial'])
                ->where('balance_amount', '>', 0)
                ->get()
                ->keyBy('id');

            if ($allocations->pluck('retainer_id')->unique()->count() !== $retainers->count()) {
                throw ValidationException::withMessages([
                    'allocations' => __('Select outstanding retainers belonging to this customer.'),
                ]);
            }

            foreach ($allocations->groupBy('retainer_id') as $retainerId => $retainerAllocations) {
                $retainer = $retainers->get($retainerId);
                if ($retainerAllocations->sum('amount') > (float) $retainer->balance_amount + 0.01) {
                    throw ValidationException::withMessages([
                        'allocations' => __('Retainer allocation cannot exceed the outstanding balance.'),
                    ]);
                }
            }

            $retainerPayment = app(AuditTrail::class)->created(function () use ($request, $allocations) {
                // Create payment
                $retainerPayment                   = new SalesRetainerPayment();
                $retainerPayment->payment_date     = $request->payment_date;
                $retainerPayment->customer_id      = $request->customer_id;
                $retainerPayment->bank_account_id  = $request->bank_account_id;
                $retainerPayment->reference_number = $request->reference_number;
                // The money received is what is put on the retainers; a different amount would leave the accounts wrong.
                $retainerPayment->payment_amount   = round($allocations->sum('amount'), 2);
                $retainerPayment->notes            = $request->notes;
                $retainerPayment->creator_id       = Auth::id();
                $retainerPayment->created_by       = creatorId();
                $retainerPayment->save();

                // Create allocations
                if ($request->allocations) {
                    foreach ($request->allocations as $allocation) {
                        $paymentAllocation                   = new RetainerPaymentAllocation();
                        $paymentAllocation->payment_id       = $retainerPayment->id;
                        $paymentAllocation->retainer_id      = $allocation['retainer_id'];
                        $paymentAllocation->allocated_amount = $allocation['amount'];
                        $paymentAllocation->creator_id       = $retainerPayment->creator_id;
                        $paymentAllocation->created_by       = $retainerPayment->created_by;
                        $paymentAllocation->save();
                    }
                }

                return $retainerPayment;
            });

            try {
                CreateRetainerPayment::dispatch($request, $retainerPayment);
            } catch (\Throwable $th) {
                return back()->with('error', $th->getMessage());
            }
            return redirect()->route('retainer-payments.index')->with('success', __('The retainer payment has been created successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }
    public function updateStatus(Request $request, SalesRetainerPayment $retainerPayment)
    {
        if (Auth::user()->can($request->status === 'cancelled' ? 'cancelled-retainer-payments' : 'cleared-retainer-payments') && $this->canAccessPayment($retainerPayment)) {
            if (!in_array($request->status, ['cleared', 'cancelled'], true)) {
                return back()->with('error', __('Choose a valid payment status.'));
            }

            try {
                // Locked and re-checked inside one transaction: a second click or a second tab cannot post
                // the journal, the bank entry and the retainer balances twice.
                $updated = app(AuditTrail::class)->record($retainerPayment, $request->status, function () use ($request, $retainerPayment) {
                    $locked = SalesRetainerPayment::whereKey($retainerPayment->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status !== 'pending') {
                        return false;
                    }

                    if ($request->status === 'cleared') {
                        // Two payments can wait on one retainer, or it was invoiced meanwhile: never take more than is owed.
                        $retainers = SalesRetainer::whereIn('id', $locked->allocations->pluck('retainer_id'))->lockForUpdate()->get()->keyBy('id');
                        foreach ($locked->allocations->groupBy('retainer_id') as $retainerId => $parts) {
                            $retainer = $retainers->get($retainerId);
                            if (!$retainer || $retainer->converted_to_invoice || $parts->sum('allocated_amount') > (float) $retainer->balance_amount + 0.01) {
                                throw new \RuntimeException(__('This retainer is already invoiced or the payment is more than its balance.'));
                            }
                        }

                        // Posts the journal and the bank entry (Account module listener).
                        UpdateRetainerPaymentStatus::dispatch($request, $locked);

                        // Update retainer balances for each allocation
                        foreach ($locked->allocations as $allocation) {
                            $retainer = $retainers->get($allocation->retainer_id);
                            app(AuditTrail::class)->record($retainer, 'payment_applied', function () use ($retainer, $allocation) {
                                $retainer->paid_amount    += $allocation->allocated_amount;
                                $retainer->balance_amount -= $allocation->allocated_amount;

                                if ($retainer->balance_amount <= 0) {
                                    $retainer->status = 'paid';
                                } elseif ($retainer->paid_amount > 0) {
                                    $retainer->status = 'partial';
                                }
                                $retainer->save();
                            });
                        }
                    }

                    $locked->update(['status' => $request->status]);

                    return true;
                });

                if (!$updated) {
                    return back()->with('error', __('This payment is no longer pending, so its status was not changed.'));
                }

                return back()->with('success', __('The payment status has been updated successfully.'));
            } catch (\Throwable $e) {
                return back()->with('error', $e->getMessage());
            }
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(SalesRetainerPayment $retainerPayment)
    {
        if (Auth::user()->can('delete-retainer-payments') && $this->canAccessPayment($retainerPayment) && $retainerPayment->status === 'pending') {

            $deleted = app(AuditTrail::class)->record($retainerPayment, 'deleted', function () use ($retainerPayment) {
                DestroyRetainerPayment::dispatch($retainerPayment);

                return $retainerPayment->delete();
            }, status: 'pending');
            if ($deleted === false) {
                return back()->with('error', __('This payment is no longer pending, so its status was not changed.'));
            }
            return back()->with('success', __('The retainer payment has been deleted.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    /** The same rule as the list. */
    private function canAccessPayment(SalesRetainerPayment $retainerPayment): bool
    {
        return $retainerPayment->created_by == creatorId()
            && (Auth::user()->can('manage-any-retainer-payments')
                || (Auth::user()->can('manage-own-retainer-payments') && ($retainerPayment->creator_id == Auth::id() || $retainerPayment->customer_id == Auth::id())));
    }

    public function getOutstandingRetainers($customerId)
    {
        abort_unless(Auth::user()->can('create-retainer-payments'), 403);

        $customerExists = User::whereKey($customerId)
            ->where('type', 'client')
            ->where('created_by', creatorId())
            ->exists();
        abort_unless($customerExists, 404);

        $retainers = SalesRetainer::where('customer_id', $customerId)
            ->where('created_by', creatorId())
            ->whereIn('status', ['accepted', 'partial'])
            ->where('balance_amount', '>', 0)
            ->select('id', 'retainer_number', 'total_amount', 'paid_amount', 'balance_amount', 'status')
            ->get();

        return response()->json(['retainers' => $retainers]);
    }
}
