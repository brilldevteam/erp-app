<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\PurchaseReturnItemTax;
use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Models\Warehouse;
use App\Events\ApprovePurchaseReturn;
use App\Events\CompletePurchaseReturn;
use App\Events\CreatePurchaseReturn;
use App\Events\DestroyPurchaseReturn;
use Illuminate\Http\Request;
use App\Http\Requests\StorePurchaseReturnRequest;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use App\Models\EmailTemplate;

class PurchaseReturnController extends Controller
{
    private function checkReturnAccess(PurchaseReturn $return)
    {
        if(Auth::user()->can('manage-any-purchase-return-invoices')) {
            return true;
        } elseif(Auth::user()->can('manage-own-purchase-return-invoices')) {
            if($return->creator_id != Auth::id() && $return->vendor_id != Auth::id()) {
                return false;
            }
            if($return->creator_id != Auth::id() && Auth::user()->type == 'vendor' && $return->status == 'draft') {
                return false;
            }
            return true;
        }
        return false;
    }
    public function index(Request $request)
    {
        if(Auth::user()->can('manage-purchase-return-invoices')){
            // Same visibility for the list and the summary boxes.
            $scope = function($q) {
                if(Auth::user()->can('manage-any-purchase-return-invoices')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-purchase-return-invoices')) {
                    $q->where('creator_id', Auth::id())->orWhere('vendor_id',Auth::id());
                    if(Auth::user()->type == 'vendor') {
                        $q->where('status','!=', 'draft');
                    }
                } else {
                    $q->whereRaw('1 = 0');
                }
            };
            $query = PurchaseReturn::with(['vendor', 'vendorDetails:id,user_id,company_name,vendor_code', 'originalInvoice:id,invoice_number', 'items.product:id,name', 'warehouse'])
                ->where($scope);

        // Apply filters
        if ($request->vendor_id) {
            $query->where('vendor_id', $request->vendor_id);
        }
        if ($request->warehouse_id) {
            $query->where('warehouse_id', $request->warehouse_id);
        }
        if ($request->status) {
            $query->where('status', $request->status);
        }
        if (in_array($request->reason, ['defective', 'wrong_item', 'damaged', 'excess_quantity', 'other'], true)) {
            $query->where('reason', $request->reason);
        }
        if ($request->search) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('return_number', 'like', "%{$search}%")
                    ->orWhereHas('vendor', fn ($vendor) => $vendor->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('vendorDetails', function ($vendor) use ($search) {
                        $vendor->where('company_name', 'like', "%{$search}%")
                            ->orWhere('contact_person_name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('originalInvoice', fn ($bill) => $bill->where('invoice_number', 'like', "%{$search}%"));
            });
        }
        if ($request->date_range) {
            $dates = explode(' - ', $request->date_range);
            if (count($dates) === 2) {
                $query->whereBetween('return_date', [$dates[0], $dates[1]]);
            }
        }

        // Apply sorting
        $sortField = $request->get('sort', 'created_at');
        $sortDirection = strtolower((string) $request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        // Validate sort field to prevent SQL injection
        $allowedSortFields = ['return_number', 'return_date', 'total_amount', 'status', 'created_at'];
        if (!in_array($sortField, $allowedSortFields) || empty($sortField)) {
            $sortField = 'created_at';
        }

        $query->orderBy($sortField, $sortDirection)->orderBy('id', $sortDirection);

        $perPage = $request->get('per_page', 10);
        $returns = $query->paginate($perPage)->withQueryString();

        $vendors = User::where('type', 'vendor')->select('id', 'name', 'email')->where('created_by', creatorId())->get();
        $warehouses = Warehouse::where('is_active', true)->select('id', 'name')->where('created_by', creatorId())->get();

        $summaryQuery = fn () => PurchaseReturn::query()->where($scope);
        $summary = [
            'total' => $summaryQuery()->count(),
            'to_approve' => $summaryQuery()->where('status', 'draft')->count(),
            'to_complete' => $summaryQuery()->where('status', 'approved')->count(),
            'returned_this_month' => round((float) $summaryQuery()->whereIn('status', ['approved', 'completed'])
                ->whereBetween('return_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                ->sum(DB::raw('COALESCE(base_amount, total_amount)')), 2),
        ];

            return Inertia::render('PurchaseReturns/Index', [
                'returns' => $returns,
                'vendors' => $vendors,
                'warehouses' => $warehouses,
                'summary' => $summary,
                'filters' => $request->only(['vendor_id', 'warehouse_id', 'status', 'reason', 'search', 'date_range'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        if(Auth::user()->can('create-purchase-return-invoices')){
            $invoices = PurchaseInvoice::with(['vendor', 'warehouse', 'items.product', 'items.taxes', 'purchaseReturns.items'])
            ->where('created_by', creatorId())
            ->where('status', '!=', 'draft')
            ->whereDoesntHave('cancellation')
            ->when(Auth::user()->type == 'vendor', function($q) {
                $q->where('vendor_id', Auth::id());
            })
            ->get();

        // Calculate available quantities for each item
        foreach ($invoices as $invoice) {
            foreach ($invoice->items as $item) {
                $totalReturned = $invoice->purchaseReturns
                    ->where('status', '!=', 'cancelled')
                    ->flatMap->items
                    ->where('original_invoice_item_id', $item->id)
                    ->sum('return_quantity');

                $item->available_quantity = $item->quantity - $totalReturned;
            }
        }

        $warehouses = \App\Models\Warehouse::where('created_by', creatorId())->where('is_active', true)->get();

            return Inertia::render('PurchaseReturns/Create', [
                'invoices' => $invoices,
                'warehouses' => $warehouses
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StorePurchaseReturnRequest $request)
    {
        if(Auth::user()->can('create-purchase-return-invoices')){

        $totals = $this->calculateReturnTotals($request->items, $request->original_invoice_id);
        $sourceInvoice = \App\Models\PurchaseInvoice::whereKey($request->original_invoice_id)->where('created_by', creatorId())->firstOrFail();
        $return = new PurchaseReturn();
        $return->return_date = $request->return_date;
        $return->vendor_id = $request->vendor_id;
        $return->warehouse_id = $request->warehouse_id ?? null;
        $return->original_invoice_id = $request->original_invoice_id;
        $return->reason = $request->reason;
        $return->notes = $request->notes;
        $return->subtotal = $totals['subtotal'];
        $return->tax_amount = $totals['tax_amount'];
        $return->discount_amount = $totals['discount_amount'];
        $return->total_amount = $totals['total_amount'];
        $return->currency_code = $sourceInvoice->currency_code;
        $return->exchange_rate = $sourceInvoice->exchange_rate;
        $return->base_amount = app(\Workdo\Account\Services\CurrencyConversionService::class)->toBase($totals['total_amount'], $sourceInvoice->exchange_rate ?: 1);
        $return->status = 'draft';
        $return->creator_id = Auth::id();
        $return->created_by = creatorId();
        app(AuditTrail::class)->created(function () use ($return, $request, $sourceInvoice) {
            // Locked, so a bill being cancelled at the same moment does not get a return as well.
            if (PurchaseInvoice::whereKey($sourceInvoice->id)->lockForUpdate()->firstOrFail()->cancellation()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['original_invoice_id' => __('This bill is already cancelled.')]);
            }
            $return->save();

            // Create return items
            $this->createReturnItems($return->id, $request->items, $request->original_invoice_id);

            return $return;
        });

        try {
            CreatePurchaseReturn::dispatch($request, $return);
            // Send purchase invoice return mail
            if(company_setting('Purchase Invoice Return') == 'on') {
                $emailData = [
                    'return_number' => $return->return_number ?? null,
                    'return_date' => $request->return_date ?? null,
                    'purchase_vendor_name' => $return->vendor->name ?? null,
                    'warehouse_name' => $return->warehouse->name ?? null,
                    'reason' => $request->reason ?? null,
                    'total_amount' => $totals['total_amount'] ?? null,
                ];
                $message = EmailTemplate::sendEmailTemplate('Purchase Invoice Return', [$return->vendor->email], $emailData);
                if($message['is_success'] == false && !empty($message['error'])) {
                    return back()
                        ->with('success', __('The purchase return has been created successfully.'))
                        ->with('error', $message['error']);
                }
            }
        } catch (\Throwable $th) {
            return back()->with('error', $th->getMessage());
        }
            return redirect()->route('purchase-returns.index')->with('success', __('The purchase return has been created successfully.'));
        }
        else{
            return redirect()->route('purchase-returns.index')->with('error', __('Permission denied'));
        }
    }

    public function show(PurchaseReturn $return)
    {
        if(Auth::user()->can('view-purchase-return-invoices') && $return->created_by == creatorId()){
            if(!$this->checkReturnAccess($return)) {
                return redirect()->route('purchase-returns.index')->with('error', __('Permission denied'));
            }

            $return->load([
                'vendor:id,name,email',
                'vendorDetails',
                'warehouse:id,name',
                'originalInvoice:id,invoice_number,invoice_date,due_date,total_amount,balance_amount,status,currency_code',
                'items.product:id,name,sku,unit',
                'items.taxes',
            ]);

            // The model's debitNote() points at a class that does not exist, so read the notes directly.
            $debitNotes = \Workdo\Account\Models\DebitNote::where('return_id', $return->id)
                ->where('created_by', creatorId())
                ->orderBy('id')
                ->get(['id', 'debit_note_number', 'debit_note_date', 'status', 'total_amount', 'applied_amount', 'balance_amount', 'currency_code']);

            return Inertia::render('PurchaseReturns/View', [
                'return' => $return,
                'debitNotes' => $debitNotes,
                'creatorName' => User::whereKey($return->creator_id)->value('name'),
            ]);
        }
        else{
            return redirect()->route('purchase-returns.index')->with('error', __('Permission denied'));
        }
    }

    public function approve(PurchaseReturn $return)
    {
        if(Auth::user()->can('approve-purchase-returns-invoices')){
            if ($return->status !== 'draft') {
                return redirect()->back()->with('error', __('Only draft returns can be approved.'));
            }

            try {
                // Everything is saved or nothing is. Locked and re-checked, so a second click cannot approve it twice.
                $approved = app(AuditTrail::class)->record($return, 'approved', function () use ($return) {
                    $locked = PurchaseReturn::whereKey($return->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status !== 'draft') {
                        return false;
                    }

                    ApprovePurchaseReturn::dispatch($locked);
                    $locked->update(['status' => 'approved']);

                    return true;
                }, attempts: 3);
            } catch (\Throwable $th) {
                return back()->with('error', $th->getMessage());
            }

            if (!$approved) {
                return redirect()->back()->with('error', __('Only draft returns can be approved.'));
            }

            return redirect()->back()->with('success', __('The purchase return has been approved successfully. Debit note has been created automatically.'));
        }
        else{
            return redirect()->route('purchase-returns.index')->with('error', __('Permission denied'));
        }
    }

    public function complete(PurchaseReturn $return)
    {
        if(Auth::user()->can('complete-purchase-returns-invoices')){
            if ($return->status !== 'approved') {
            return redirect()->back()->with('error', __('Only approved returns can be completed.'));
        }

        // The stock and the status are saved together. Re-checked, so a second click cannot move the stock twice.
        $completed = app(AuditTrail::class)->record($return, 'completed', function () use ($return) {
            CompletePurchaseReturn::dispatch($return);

            return $return->update(['status' => 'completed']);
        }, status: 'approved');
        if ($completed === false) {
            return redirect()->back()->with('error', __('Only approved returns can be completed.'));
        }

            return redirect()->back()->with('success', __('The purchase return has been completed successfully.'));
        }
        else{
            return redirect()->route('purchase-returns.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(PurchaseReturn $return)
    {
        if(Auth::user()->can('delete-purchase-return-invoices')){
            if ($return->status !== 'draft') {
            return redirect()->back()->with('error', __('Only draft returns can be deleted.'));
        }
            $deleted = app(AuditTrail::class)->record($return, 'deleted', function () use ($return) {
                DestroyPurchaseReturn::dispatch($return);

                return $return->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return redirect()->back()->with('error', __('Only draft returns can be deleted.'));
            }

            return redirect()->route('purchase-returns.index')->with('success', __('The purchase return has been deleted.'));
        }
        else{
            return redirect()->route('purchase-returns.index')->with('error', __('Permission denied'));
        }
    }

    private function calculateReturnTotals($items, $originalInvoiceId)
    {
        $originalInvoice = PurchaseInvoice::with(['items.taxes'])->find($originalInvoiceId);

        $subtotal = 0;
        $totalTax = 0;
        $totalDiscount = 0;

        foreach ($items as $item) {
            $originalItem = $originalInvoice->items->where('id', $item['original_invoice_item_id'])->first();

            $lineTotal = $item['return_quantity'] * $item['unit_price'];
            $discountPercentage = $originalItem ? $originalItem->discount_percentage : 0;
            $discountAmount = ($lineTotal * $discountPercentage) / 100;
            $afterDiscount = $lineTotal - $discountAmount;
            $taxPercentage = $originalItem ? $originalItem->tax_percentage : 0;
            $taxAmount = ($afterDiscount * $taxPercentage) / 100;

            $subtotal += $lineTotal;
            $totalDiscount += $discountAmount;
            $totalTax += $taxAmount;
        }

        return [
            'subtotal' => $subtotal,
            'tax_amount' => $totalTax,
            'discount_amount' => $totalDiscount,
            'total_amount' => $subtotal + $totalTax - $totalDiscount
        ];
    }

    private function createReturnItems($returnId, $items, $originalInvoiceId)
    {
        $originalInvoice = PurchaseInvoice::with(['items.taxes'])->find($originalInvoiceId);

        foreach ($items as $itemData) {
            $originalItem = $originalInvoice->items->where('id', $itemData['original_invoice_item_id'])->first();

            // Calculate amounts based on return quantity
            $lineTotal = $itemData['return_quantity'] * $itemData['unit_price'];
            $discountPercentage = $originalItem ? $originalItem->discount_percentage : 0;
            $discountAmount = ($lineTotal * $discountPercentage) / 100;
            $afterDiscount = $lineTotal - $discountAmount;
            $taxPercentage = $originalItem ? $originalItem->tax_percentage : 0;
            $taxAmount = ($afterDiscount * $taxPercentage) / 100;
            $totalAmount = $afterDiscount + $taxAmount;


            $item = new PurchaseReturnItem();
            $item->return_id = $returnId;
            $item->product_id = $itemData['product_id'];
            $item->original_invoice_item_id = $itemData['original_invoice_item_id'];
            $item->original_quantity = $originalItem ? $originalItem->quantity : 0;
            $item->return_quantity = $itemData['return_quantity'];
            $item->unit_price = $itemData['unit_price'];
            $item->discount_percentage = $discountPercentage;
            $item->discount_amount = $discountAmount;
            $item->tax_percentage = $taxPercentage;
            $item->tax_amount = $taxAmount;
            $item->total_amount = $totalAmount;
            $item->reason = $itemData['reason'] ?? null;
            $item->save();

            // Store individual taxes
            if ($originalItem && $originalItem->taxes) {
                foreach ($originalItem->taxes as $tax) {
                    $returnItemTax = new PurchaseReturnItemTax();
                    $returnItemTax->item_id = $item->id;
                    $returnItemTax->tax_name = $tax->tax_name;
                    $returnItemTax->tax_rate = $tax->tax_rate;
                    $returnItemTax->save();
                }
            }
        }
    }
}
