<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Http\Controllers\Controller;
use App\Models\SalesInvoiceReturn;
use App\Models\User;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\CreditNoteItem;
use Workdo\Account\Models\CreditNoteItemTax;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Workdo\Account\Events\ApproveCreditNote;
use Workdo\Account\Events\DestroyCreditNote;
use Workdo\Account\Http\Requests\StoreCreditNoteRequest;
use Workdo\Account\Services\JournalService;
use Workdo\ProductService\Models\ProductServiceItem;
use App\Models\EmailTemplate;

class CreditNoteController extends Controller
{
    protected $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    private function checkCreditNoteAccess(CreditNote $creditNote)
    {
        if(Auth::user()->can('manage-any-credit-notes')) {
            return true;
        } elseif(Auth::user()->can('manage-own-credit-notes')) {
            if($creditNote->creator_id != Auth::id() && $creditNote->customer_id != Auth::id()) {
                return false;
            }
            if($creditNote->creator_id != Auth::id() && Auth::user()->type == 'client' && $creditNote->status == 'draft') {
                return false;
            }
            return true;
        }
        return false;
    }

    public function index(Request $request)
    {
        if(Auth::user()->can('manage-credit-notes')){
            // Same visibility for the list and the summary boxes.
            $scope = function($q) {
                if(Auth::user()->can('manage-any-credit-notes')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-credit-notes')) {
                    $q->where('creator_id', Auth::id())->orWhere('customer_id', Auth::id());
                    if(Auth::user()->type == 'client') {
                        $q->where('status','!=', 'draft');
                    }
                } else {
                    $q->whereRaw('1 = 0');
                }
            };
            $query = CreditNote::with(['customer', 'customerDetails:id,user_id,company_name', 'salesReturn', 'approvedBy'])
                ->where($scope);

            if ($request->customer_id) {
                $query->where('customer_id', $request->customer_id);
            }

            if ($request->status) {
                $query->where('status', $request->status);
            }

            if ($request->search) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('credit_note_number', 'like', "%{$search}%")
                        ->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('salesReturn', fn ($return) => $return->where('return_number', 'like', "%{$search}%"))
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('customerDetails', function ($customer) use ($search) {
                            $customer->where('company_name', 'like', "%{$search}%")
                                ->orWhere('contact_person_name', 'like', "%{$search}%");
                        });
                });
            }

            if ($request->sales_return_id) {
                $query->where('return_id', $request->sales_return_id);
            }

            if ($request->date_range) {
                $dates = explode(' - ', $request->date_range);
                if (count($dates) === 2) {
                    $query->whereBetween('credit_note_date', [$dates[0], $dates[1]]);
                }
            }

            // Only known columns; anything else falls back to newest first.
            $sortField = in_array($request->get('sort'), ['credit_note_number', 'credit_note_date', 'total_amount', 'balance_amount', 'created_at'], true) ? $request->get('sort') : 'created_at';
            $sortDirection = strtolower((string) $request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
            $query->orderBy($sortField, $sortDirection)->orderBy('id', $sortDirection);

            $creditNotes = $query->paginate($request->per_page ?? 10)->withQueryString();

            $open = fn () => CreditNote::query()->where($scope)->whereIn('status', ['approved', 'partial'])->where('balance_amount', '>', 0);
            $summary = [
                'total' => CreditNote::query()->where($scope)->count(),
                'to_approve' => CreditNote::query()->where($scope)->where('status', 'draft')->count(),
                'open_credit' => round((float) $open()->sum(\Illuminate\Support\Facades\DB::raw('balance_amount * COALESCE(NULLIF(exchange_rate, 0), 1)')), 2),
                'customers_with_credit' => $open()->distinct()->count('customer_id'),
            ];

            $customers = User::query()->accountingCustomers(creatorId())->get(['id', 'name', 'preferred_currency_code']);
            $salesReturns = SalesInvoiceReturn::where('created_by', creatorId())->get(['id', 'return_number']);

            return Inertia::render('Account/CreditNotes/Index', [
                'creditNotes' => $creditNotes,
                'customers' => $customers,
                'salesReturns' => $salesReturns,
                'summary' => $summary,
                'filters' => $request->only(['customer_id', 'status', 'sales_return_id', 'search', 'date_range'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        if(Auth::user()->can('create-credit-notes')){
            $customers = User::query()->accountingCustomers(creatorId())->get(['id', 'name']);
            $products = ProductServiceItem::where('created_by', creatorId())
                ->get(['id', 'name', 'sku', 'sale_price', 'unit', 'type', 'tax_ids'])
                ->map(fn($product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'sale_price' => $product->sale_price,
                    'unit' => $product->unit,
                    'type' => $product->type,
                    'taxes' => $product->taxes->map(fn($tax) => [
                        'id' => $tax->id,
                        'tax_name' => $tax->tax_name,
                        'rate' => $tax->rate,
                    ]),
                ]);

            return Inertia::render('Account/CreditNotes/Create', [
                'customers' => $customers,
                'products' => $products,
                'costCentres' => \Workdo\Account\Services\CostCentres::options(),
                'projects' => \Workdo\Account\Services\Projects::options(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreCreditNoteRequest $request)
    {
        if(Auth::user()->can('create-credit-notes')){
            $validated = $request->validated();
            $tenantId = creatorId();

            $productIds = collect($validated['items'])->pluck('product_id')->unique();
            $products = ProductServiceItem::where('created_by', $tenantId)
                ->whereIn('id', $productIds)
                ->get()
                ->keyBy('id');
            // Shakir #51 (C1a 8d): a project the user picks must be active and of this company; credit notes post to revenue.
            foreach ($validated['items'] as $index => $item) {
                $validated['items'][$index]['project_id'] = \Workdo\Account\Services\Projects::resolve($item['project_id'] ?? null, [], "items.$index.project_id");
            }

            $creditNote = app(AuditTrail::class)->created(function () use ($validated, $products, $tenantId) {
                $subtotal = 0;
                $taxAmount = 0;
                $lineData = [];

                foreach ($validated['items'] as $item) {
                    $product = $products->get($item['product_id']);
                    if (!$product) {
                        continue;
                    }

                    $lineSubtotal = $item['quantity'] * $item['unit_price'];
                    $taxRate = $product->taxes->sum('rate');
                    $lineTax = round($lineSubtotal * $taxRate / 100, 2);
                    $lineTotal = $lineSubtotal + $lineTax;

                    $subtotal += $lineSubtotal;
                    $taxAmount += $lineTax;

                    $lineData[] = [
                        'product_id' => $product->id,
                        'project_id' => $item['project_id'] ?? null,
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'tax_percentage' => $taxRate,
                        'tax_amount' => $lineTax,
                        'total_amount' => $lineTotal,
                        'taxes' => $product->taxes,
                    ];
                }

                $totalAmount = $subtotal + $taxAmount;
                $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->transactionValues(
                    [...$validated, 'total_amount' => $totalAmount], 'total_amount', $tenantId
                );

                $creditNote = CreditNote::create([
                    'credit_note_date' => $validated['credit_note_date'],
                    'customer_id' => $validated['customer_id'],
                    'cost_centre_id' => \Workdo\Account\Services\CostCentres::resolve($validated['cost_centre_id'] ?? null),
                    'reason' => $validated['reason'],
                    'status' => 'draft',
                    'subtotal' => $subtotal,
                    'tax_amount' => $taxAmount,
                    'discount_amount' => 0,
                    'total_amount' => $totalAmount,
                    'applied_amount' => 0,
                    'balance_amount' => $totalAmount,
                    'currency_code' => $currency['currency_code'],
                    'base_currency_code' => $currency['base_currency_code'],
                    'exchange_rate' => $currency['exchange_rate'],
                    'base_amount' => $currency['base_amount'],
                    'notes' => $validated['notes'] ?? null,
                    'creator_id' => Auth::id(),
                    'created_by' => $tenantId,
                ]);

                foreach ($lineData as $line) {
                    $creditNoteItem = CreditNoteItem::create([
                        'credit_note_id' => $creditNote->id,
                        'product_id' => $line['product_id'],
                        'project_id' => $line['project_id'],
                        'quantity' => $line['quantity'],
                        'unit_price' => $line['unit_price'],
                        'tax_percentage' => $line['tax_percentage'],
                        'tax_amount' => $line['tax_amount'],
                        'total_amount' => $line['total_amount'],
                    ]);

                    foreach ($line['taxes'] as $tax) {
                        CreditNoteItemTax::create([
                            'item_id' => $creditNoteItem->id,
                            'tax_name' => $tax->tax_name,
                            'tax_rate' => $tax->rate,
                        ]);
                    }
                }

                return $creditNote;
            });

            return redirect()->route('account.credit-notes.show', $creditNote->id)
                ->with('success', __('Credit note created successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function show(CreditNote $creditNote)
    {
        if(Auth::user()->can('view-credit-notes') &&
           (Auth::user()->type == 'client' ? $creditNote->customer_id == Auth::id() : $creditNote->created_by == creatorId())){
            if(!$this->checkCreditNoteAccess($creditNote)) {
                return redirect()->route('account.credit-notes.index')->with('error', __('Permission denied'));
            }

            $creditNote->load(['customer', 'customerDetails', 'items.product', 'items.taxes', 'salesReturn', 'invoice:id,invoice_number', 'costCentre:id,code,name', 'applications.payment']);

            return Inertia::render('Account/CreditNotes/View', [
                'creditNote' => $creditNote
            ]);
        }
        else{
            return redirect()->route('account.credit-notes.index')->with('error', __('Permission denied'));
        }
    }

    public function approve(CreditNote $creditNote)
    {
        if(Auth::user()->can('approve-credit-notes')){
            if ($creditNote->status !== 'draft') {
                return back()->with('error', __('Only draft credit notes can be approved.'));
            }
            try {
                // Everything is saved or nothing is. Locked and re-checked, so a second click cannot post it twice.
                $approved = app(AuditTrail::class)->record($creditNote, 'approved', function () use ($creditNote) {
                    $locked = CreditNote::whereKey($creditNote->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status !== 'draft') {
                        return false;
                    }

                    // Create journal entries
                    $this->journalService->createCreditNoteJournal($locked);
                    $this->journalService->createCreditNoteCOGSJournal($locked);
                    // Finance phase 2 E1b (PROVISIONAL, shadow): diagnostic only, for E1d. The cost comes from the linked
                    // sales return; a credit note without one is flagged untraceable, with no invented cost.
                    $this->recordCreditCogs($locked);

                    $locked->update([
                        'status' => 'approved',
                        'approved_by' => Auth::id()
                    ]);

                    return true;
                }, attempts: 3);

                if (!$approved) {
                    return back()->with('error', __('Only draft credit notes can be approved.'));
                }
                $creditNote->refresh();
                ApproveCreditNote::dispatch($creditNote);
                if(company_setting('Credit Note Approval') == 'on') {

                    $creditNote->load('customer', 'invoice', 'salesReturn');

                    $emailData = [
                        'credit_note_number' => $creditNote->credit_note_number ?? null,
                        'credit_note_date'   => $creditNote->credit_note_date ? \Carbon\Carbon::parse($creditNote->credit_note_date)->format('d M Y') : null,
                        'customer_name'      => $creditNote->customer->name ?? null,
                        'invoice_number'     => $creditNote->invoice->invoice_number ?? null,
                        'return_number'      => $creditNote->salesReturn->return_number ?? null,
                        'reason'             => $creditNote->reason ?? null,
                        'total_amount'       => number_format($creditNote->total_amount, 2),
                    ];
                    $message = EmailTemplate::sendEmailTemplate('Credit Note Approval', [$creditNote->customer->email ?? null], $emailData);
                    if($message['is_success'] == false && !empty($message['error'])) {
                        return redirect()
                            ->route('account.credit-notes.show', $creditNote)
                            ->with('success', __('Credit note approved successfully.'))
                            ->with('error', $message['error']);
                    }
                }

                return redirect()
                    ->route('account.credit-notes.show', $creditNote)
                    ->with('success', __('Credit note approved successfully.'));
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(CreditNote $creditNote)
    {
        if(Auth::user()->can('delete-credit-notes')){
            if ($creditNote->status !== 'draft') {
                return back()->with('error', __('Only draft credit notes can be deleted.'));
            }

            $deleted = app(AuditTrail::class)->record($creditNote, 'deleted', function () use ($creditNote) {
                DestroyCreditNote::dispatch($creditNote);

                return $creditNote->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return back()->with('error', __('Only draft credit notes can be deleted.'));
            }
            return back()->with('success', __('Credit note deleted successfully.'));
        }
        else {
            return back()->with('error', __('Permission denied'));
        }
    }

    /** Finance phase 2 E1b: one `credit_cogs` diagnostic per stocked line (no quantity, no value change). */
    private function recordCreditCogs(CreditNote $note): void
    {
        $company = (int) $note->created_by;
        if (!class_exists(\Workdo\ProductService\Services\StockCosting::class) || !\Workdo\ProductService\Services\StockCosting::enabled($company)) {
            return;
        }
        $costing = app(\Workdo\ProductService\Services\StockCosting::class);
        $return = $note->return_id ? $note->salesReturn : null;
        $date = (string) ($note->credit_note_date ?? now()->toDateString());
        foreach ($note->items()->whereNotNull('product_id')->get() as $item) {
            $cost = null;
            if ($return) {
                $returnItem = $return->items()->where('product_id', $item->product_id)->first();
                $cost = $returnItem ? $costing->inCost($company, 'sales_return', (int) $return->id, 'item:'.$returnItem->id) : null;
            }
            $costing->diagnostic($company, (int) $item->product_id, null, 'credit_cogs', 'credit_note', (int) $note->id, 'item:'.$item->id, $date, $cost,
                $cost === null ? null : round($cost * (float) $item->quantity, 2),
                $return ? ($cost === null ? 'Linked return has no costed line for this product.' : null) : 'Untraceable: no linked sales return, no original cost.');
        }
    }
}
