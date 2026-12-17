<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Models\SalesInvoiceReturn;
use App\Models\SalesInvoiceReturnItem;
use App\Models\SalesInvoiceReturnItemTax;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Models\Warehouse;
use App\Events\ApproveSalesReturn;
use App\Events\CompleteSalesReturn;
use App\Events\CreateSalesReturn;
use App\Events\DestroySalesReturn;
use Illuminate\Http\Request;
use App\Http\Requests\StoreSalesReturnRequest;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use App\Models\EmailTemplate;

class SalesReturnController extends Controller
{
    private function checkReturnAccess(SalesInvoiceReturn $salesReturn)
    {
        if(Auth::user()->can('manage-any-sales-return-invoices')) {
            return true;
        } elseif(Auth::user()->can('manage-own-sales-return-invoices')) {
            if($salesReturn->creator_id != Auth::id() && $salesReturn->customer_id != Auth::id()) {
                return false;
            }
            if($salesReturn->creator_id != Auth::id() && Auth::user()->type == 'client' && $salesReturn->status == 'draft') {
                return false;
            }
            return true;
        }
        return false;
    }
    public function index(Request $request)
    {
        if(Auth::user()->can('manage-sales-return-invoices')){
            // Same visibility for the list and the summary boxes.
            $scope = function($q) {
                if(Auth::user()->can('manage-any-sales-return-invoices')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-sales-return-invoices')) {
                    $q->where('creator_id', Auth::id())->orWhere('customer_id',Auth::id());
                    if(Auth::user()->type == 'client') {
                        $q->where('status','!=', 'draft');
                    }
                } else {
                    $q->whereRaw('1 = 0');
                }
            };
            $query = SalesInvoiceReturn::with(['customer', 'customerDetails:id,user_id,company_name', 'originalInvoice', 'items.product', 'warehouse'])
                ->where($scope);

        // Apply filters
        if ($request->customer_id) {
            $query->where('customer_id', $request->customer_id);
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
                    ->orWhereHas('originalInvoice', fn ($invoice) => $invoice->where('invoice_number', 'like', "%{$search}%"))
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('customerDetails', function ($customer) use ($search) {
                        $customer->where('company_name', 'like', "%{$search}%")
                            ->orWhere('contact_person_name', 'like', "%{$search}%");
                    });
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
        $sortDirection = $request->get('direction') === 'asc' ? 'asc' : 'desc';

        // Validate sort field to prevent SQL injection
        $allowedSortFields = ['return_number', 'return_date', 'total_amount', 'status', 'created_at'];
        if (!in_array($sortField, $allowedSortFields) || empty($sortField)) {
            $sortField = 'created_at';
        }

        $query->orderBy($sortField, $sortDirection);

        $perPage = $request->get('per_page', 10);
        $returns = $query->paginate($perPage)->withQueryString();

        $summaryQuery = fn () => SalesInvoiceReturn::query()->where($scope);
        $summary = [
            'total' => $summaryQuery()->count(),
            'to_approve' => $summaryQuery()->where('status', 'draft')->count(),
            'to_complete' => $summaryQuery()->where('status', 'approved')->count(),
            'returned_this_month' => round((float) $summaryQuery()->whereIn('status', ['approved', 'completed'])
                ->whereBetween('return_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                ->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(base_amount, total_amount)')), 2),
        ];

        $customers = User::query()->accountingCustomers(creatorId())->get(['id', 'name', 'email']);
        $warehouses = Warehouse::where('is_active', true)->select('id', 'name')->where('created_by', creatorId())->get();

            return Inertia::render('SalesReturns/Index', [
                'returns' => $returns,
                'customers' => $customers,
                'warehouses' => $warehouses,
                'summary' => $summary,
                'filters' => $request->only(['customer_id', 'warehouse_id', 'status', 'search', 'date_range', 'reason'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        if(Auth::user()->can('create-sales-return-invoices')){
            $invoices = SalesInvoice::with(['customer', 'warehouse', 'items.product', 'items.taxes', 'salesReturns.items'])
            ->where('created_by', creatorId())
            ->where('type', 'product')
            ->where('status', '!=', 'draft')
            ->whereDoesntHave('cancellation')
            ->when(Auth::user()->type == 'client', function($q) {
                $q->where('customer_id', Auth::id());
            })
            ->get();

        // Calculate available quantities for each item
        foreach ($invoices as $invoice) {
            foreach ($invoice->items as $item) {
                $totalReturned = $invoice->salesReturns
                    ->where('status', '!=', 'cancelled')
                    ->flatMap->items
                    ->where('original_invoice_item_id', $item->id)
                    ->sum('return_quantity');

                $item->available_quantity = $item->quantity - $totalReturned;
            }
        }

        $warehouses = \App\Models\Warehouse::where('created_by', creatorId())->where('is_active', true)->get();

            return Inertia::render('SalesReturns/Create', [
                'invoices' => $invoices,
                'warehouses' => $warehouses
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreSalesReturnRequest $request)
    {
        if(Auth::user()->can('create-sales-return-invoices')){

        $totals = $this->calculateReturnTotals($request->items, $request->original_invoice_id);
        $sourceInvoice = \App\Models\SalesInvoice::whereKey($request->original_invoice_id)->where('created_by', creatorId())->firstOrFail();
        $return = new SalesInvoiceReturn();
        $return->return_date = $request->return_date;
        $return->customer_id = $request->customer_id;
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
            // Locked, so an invoice being cancelled at the same moment does not get a return as well.
            if (SalesInvoice::whereKey($sourceInvoice->id)->lockForUpdate()->firstOrFail()->cancellation()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['original_invoice_id' => __('This invoice is already cancelled.')]);
            }
            $return->save();

            // Create return items
            $this->createReturnItems($return->id, $request->items, $request->original_invoice_id);

            return $return;
        });
        try {
            CreateSalesReturn::dispatch($request, $return);
             
            // Send sales invoice return mail
            if(company_setting('Sales Invoice Return') == 'on') {
                $emailData = [
                    'return_number' => $return->return_number ?? null,
                    'return_date' => $request->return_date ?? null,
                    'sales_customer_name' => $return->customer->name ?? null,
                    'warehouse_name' => $return->warehouse->name ?? null,
                    'reason' => $request->reason ?? null,
                    'total_amount' => $totals['total_amount'] ?? null,
                ];
                $message = EmailTemplate::sendEmailTemplate('Sales Invoice Return', [$return->customer->email], $emailData);
                if($message['is_success'] == false && !empty($message['error'])) {
                    return back()
                        ->with('success', __('The sales return has been created successfully.'))
                        ->with('error', $message['error']);
                }
            }
            
        } catch (\Throwable $th) {
       
            return back()->with('error', $th->getMessage());
        }
            return redirect()->route('sales-returns.index')->with('success', __('The sales return has been created successfully.'));
        }
        else{
            return redirect()->route('sales-returns.index')->with('error', __('Permission denied'));
        }
    }

    public function show(SalesInvoiceReturn $salesReturn)
    {
        if(Auth::user()->can('view-sales-return-invoices') && $salesReturn->created_by == creatorId()){
            if(!$this->checkReturnAccess($salesReturn)) {
                return redirect()->route('sales-returns.index')->with('error', __('Permission denied'));
            }

            $salesReturn->load(['customer', 'warehouse','customerDetails','originalInvoice', 'items.product']);

            return Inertia::render('SalesReturns/View', [
                'return' => $salesReturn
            ]);
        }
        else{
            return redirect()->route('sales-returns.index')->with('error', __('Permission denied'));
        }
    }

    public function approve(SalesInvoiceReturn $salesReturn)
    {
        if(Auth::user()->can('approve-sales-returns-invoices')){
            if ($salesReturn->status !== 'draft') {
                return redirect()->back()->with('error', __('Only draft returns can be approved.'));
            }

            try {
                // Everything is saved or nothing is. Locked and re-checked, so a second click cannot approve it twice.
                $approved = app(AuditTrail::class)->record($salesReturn, 'approved', function () use ($salesReturn) {
                    $locked = SalesInvoiceReturn::whereKey($salesReturn->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status !== 'draft') {
                        return false;
                    }

                    ApproveSalesReturn::dispatch($locked);
                    $locked->update(['status' => 'approved']);

                    return true;
                }, attempts: 3);
            } catch (\Throwable $th) {
                return back()->with('error', $th->getMessage());
            }

            if (!$approved) {
                return redirect()->back()->with('error', __('Only draft returns can be approved.'));
            }

            return redirect()->route('sales-returns.index')->with('success', __('The sales return has been approved successfully. Credit note has been created automatically.'));
        }
        else{
            return redirect()->route('sales-returns.index')->with('error', __('Permission denied'));
        }
    }

    public function complete(SalesInvoiceReturn $salesReturn)
    {
        if(Auth::user()->can('complete-sales-returns-invoices')){
            if ($salesReturn->status !== 'approved') {
            return redirect()->back()->with('error', __('Only approved returns can be completed.'));
        }

        // The stock and the status are saved together. Re-checked, so a second click cannot move the stock twice.
        $completed = app(AuditTrail::class)->record($salesReturn, 'completed', function () use ($salesReturn) {
            CompleteSalesReturn::dispatch($salesReturn);

            return $salesReturn->update(['status' => 'completed']);
        }, status: 'approved');
        if ($completed === false) {
            return redirect()->back()->with('error', __('Only approved returns can be completed.'));
        }

            return redirect()->route('sales-returns.index')->with('success', __('The sales return has been completed successfully.'));
        }
        else{
            return redirect()->route('sales-returns.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(SalesInvoiceReturn $salesReturn)
    {
        if(Auth::user()->can('delete-sales-return-invoices')){
            if ($salesReturn->status !== 'draft') {
            return redirect()->back()->with('error', __('Only draft returns can be deleted.'));
        }
            $deleted = app(AuditTrail::class)->record($salesReturn, 'deleted', function () use ($salesReturn) {
                DestroySalesReturn::dispatch($salesReturn);

                return $salesReturn->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return redirect()->back()->with('error', __('Only draft returns can be deleted.'));
            }

            return redirect()->route('sales-returns.index')->with('success', __('The sales return has been deleted.'));
        }
        else{
            return redirect()->route('sales-returns.index')->with('error', __('Permission denied'));
        }
    }

    private function calculateReturnTotals($items, $originalInvoiceId)
    {
        $originalInvoice = SalesInvoice::with(['items.taxes'])->find($originalInvoiceId);

        $subtotal = 0;
        $totalTax = 0;
        $totalDiscount = 0;

        foreach ($items as $item) {
            $originalItem = $originalInvoice->items->where('id', $item['original_invoice_item_id'])->first();

            $unitPrice = $originalItem ? $originalItem->unit_price : $item['unit_price'];
            $lineTotal = $item['return_quantity'] * $unitPrice;
            $discountPercentage = $originalItem ? $originalItem->discount_percentage : 0;
            $discountAmount = \App\Services\SalesLineAmounts::returnDiscount($originalItem, $lineTotal);
            $afterDiscount = $lineTotal - $discountAmount;
            $taxPercentage = $originalItem ? $originalItem->tax_percentage : 0;
            $taxAmount = round(($afterDiscount * $taxPercentage) / 100, 2);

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
        $originalInvoice = SalesInvoice::with(['items.taxes'])->find($originalInvoiceId);

        foreach ($items as $itemData) {
            $originalItem = $originalInvoice->items->where('id', $itemData['original_invoice_item_id'])->first();

            // Calculate amounts based on return quantity
            $unitPrice = $originalItem ? $originalItem->unit_price : $itemData['unit_price'];
            $lineTotal = $itemData['return_quantity'] * $unitPrice;
            $discountPercentage = $originalItem ? $originalItem->discount_percentage : 0;
            $discountAmount = \App\Services\SalesLineAmounts::returnDiscount($originalItem, $lineTotal);
            $afterDiscount = $lineTotal - $discountAmount;
            $taxPercentage = $originalItem ? $originalItem->tax_percentage : 0;
            $taxAmount = round(($afterDiscount * $taxPercentage) / 100, 2);
            $totalAmount = $afterDiscount + $taxAmount;


            $item = new SalesInvoiceReturnItem();
            $item->return_id = $returnId;
            $item->product_id = $itemData['product_id'];
            $item->original_invoice_item_id = $itemData['original_invoice_item_id'];
            $item->original_quantity = $originalItem ? $originalItem->quantity : 0;
            $item->return_quantity = $itemData['return_quantity'];
            $item->unit_price = $unitPrice;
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
                    $returnItemTax = new SalesInvoiceReturnItemTax();
                    $returnItemTax->item_id = $item->id;
                    $returnItemTax->tax_name = $tax->tax_name;
                    $returnItemTax->tax_rate = $tax->tax_rate;
                    $returnItemTax->save();
                }
            }
        }
    }
}
