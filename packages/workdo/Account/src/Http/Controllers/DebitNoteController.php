<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Http\Controllers\Controller;
use App\Models\PurchaseReturn;
use App\Models\User;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\DebitNoteItem;
use Workdo\Account\Models\DebitNoteItemTax;
use Workdo\Account\Models\ChartOfAccount;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Workdo\Account\Events\ApproveDebitNote;
use Workdo\Account\Events\DestroyDebitNote;
use Workdo\Account\Http\Requests\StoreDebitNoteRequest;
use Workdo\Account\Services\JournalService;
use Workdo\ProductService\Models\ProductServiceItem;
use App\Models\EmailTemplate;

class DebitNoteController extends Controller
{
    protected $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    private function checkDebitNoteAccess(DebitNote $debitNote)
    {
        if(Auth::user()->can('manage-any-debit-notes')) {
            return true;
        } elseif(Auth::user()->can('manage-own-debit-notes')) {
            if($debitNote->creator_id != Auth::id() && $debitNote->vendor_id != Auth::id()) {
                return false;
            }
            if($debitNote->creator_id != Auth::id() && Auth::user()->type == 'vendor' && $debitNote->status == 'draft') {
                return false;
            }
            return true;
        }
        return false;
    }

    public function index(Request $request)
    {
        if(Auth::user()->can('manage-debit-notes')){
            // Same visibility for the list and the summary boxes.
            $scope = function($q) {
                    if(Auth::user()->can('manage-any-debit-notes')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-debit-notes')) {
                        $q->where('creator_id', Auth::id())->orWhere('vendor_id', Auth::id());
                        if(Auth::user()->type == 'vendor') {
                            $q->where('status','!=', 'draft');
                        }
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                };
            $query = DebitNote::with(['vendor:id,name,email', 'vendorDetails:id,user_id,company_name,vendor_code', 'purchaseReturn:id,return_number', 'approvedBy:id,name'])
                ->where($scope);

            if ($request->vendor_id) {
                $query->where('vendor_id', $request->vendor_id);
            }

            if ($request->status) {
                $query->where('status', $request->status);
            }

            if ($request->search) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('debit_note_number', 'like', "%{$search}%")
                        ->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('purchaseReturn', fn ($return) => $return->where('return_number', 'like', "%{$search}%"))
                        ->orWhereHas('vendor', fn ($vendor) => $vendor->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('vendorDetails', function ($vendor) use ($search) {
                            $vendor->where('company_name', 'like', "%{$search}%")
                                ->orWhere('contact_person_name', 'like', "%{$search}%");
                        });
                });
            }

            if ($request->purchase_return_id) {
                $query->where('return_id', $request->purchase_return_id);
            }

            if ($request->date_range) {
                $dates = explode(' - ', $request->date_range);
                if (count($dates) === 2) {
                    $query->whereBetween('debit_note_date', [$dates[0], $dates[1]]);
                }
            }

            // Only known columns; anything else falls back to newest first.
            $sortField = in_array($request->get('sort'), ['debit_note_number', 'debit_note_date', 'total_amount', 'balance_amount', 'created_at'], true) ? $request->get('sort') : 'created_at';
            $sortDirection = strtolower((string) $request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
            $query->orderBy($sortField, $sortDirection)->orderBy('id', $sortDirection);

            $debitNotes = $query->paginate($request->per_page ?? 10)->withQueryString();

            $open = fn () => DebitNote::query()->where($scope)->whereIn('status', ['approved', 'partial'])->where('balance_amount', '>', 0);
            $summary = [
                'total' => DebitNote::query()->where($scope)->count(),
                'to_approve' => DebitNote::query()->where($scope)->where('status', 'draft')->count(),
                'open_credit' => round((float) $open()->sum(\Illuminate\Support\Facades\DB::raw('balance_amount * COALESCE(NULLIF(exchange_rate, 0), 1)')), 2),
                'vendors_with_credit' => $open()->distinct()->count('vendor_id'),
            ];

            $vendors = User::where('type', 'vendor')->where('created_by', creatorId())->get(['id', 'name', 'preferred_currency_code']);
            $purchaseReturns = PurchaseReturn::where('created_by', creatorId())->get(['id', 'return_number']);

            return Inertia::render('Account/DebitNotes/Index', [
                'debitNotes' => $debitNotes,
                'vendors' => $vendors,
                'purchaseReturns' => $purchaseReturns,
                'summary' => $summary,
                'filters' => $request->only(['vendor_id', 'status', 'purchase_return_id', 'search', 'date_range'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        if(Auth::user()->can('create-debit-notes')){
            $vendors = User::where('type', 'vendor')->where('created_by', creatorId())->get(['id', 'name']);
            $products = ProductServiceItem::where('created_by', creatorId())
                ->get(['id', 'name', 'sku', 'purchase_price', 'unit', 'type', 'tax_ids'])
                ->map(fn($product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'purchase_price' => $product->purchase_price,
                    'unit' => $product->unit,
                    'type' => $product->type,
                    'taxes' => $product->taxes->map(fn($tax) => [
                        'id' => $tax->id,
                        'tax_name' => $tax->tax_name,
                        'rate' => $tax->rate,
                    ]),
                ]);

            return Inertia::render('Account/DebitNotes/Create', [
                'vendors' => $vendors,
                'products' => $products,
                'accounts' => \Workdo\Account\Models\ChartOfAccount::billAccountOptions(creatorId()),
                'costCentres' => \Workdo\Account\Services\CostCentres::options(),
                'projects' => \Workdo\Account\Services\Projects::options(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreDebitNoteRequest $request)
    {
        if(Auth::user()->can('create-debit-notes')){
            $validated = $request->validated();
            $tenantId = creatorId();

            $productIds = collect($validated['items'])->pluck('product_id')->unique();
            $products = ProductServiceItem::where('created_by', $tenantId)
                ->whereIn('id', $productIds)
                ->get()
                ->keyBy('id');
            $accounts = \Workdo\Account\Models\ChartOfAccount::billAccountOptions($tenantId)->keyBy('id');
            foreach ($validated['items'] as $index => $item) {
                if (!$accounts->has((int) $item['account_id'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "items.$index.account_id" => __('Select an active purchase account for this line.'),
                    ]);
                }
                // Shakir #51 (C1a 8c): a project the user picks must be active, of this company, and on an expense account.
                $validated['items'][$index]['project_id'] = \Workdo\Account\Services\Projects::forEnteredLine(
                    $accounts->get((int) $item['account_id']),
                    \Workdo\Account\Services\Projects::resolve($item['project_id'] ?? null, [], "items.$index.project_id"),
                    "items.$index.project_id"
                );
            }

            $debitNote = app(AuditTrail::class)->created(function () use ($validated, $products, $tenantId) {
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
                        'account_id' => $item['account_id'],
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

                $debitNote = DebitNote::create([
                    'debit_note_date' => $validated['debit_note_date'],
                    'vendor_id' => $validated['vendor_id'],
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
                    $debitNoteItem = DebitNoteItem::create([
                        'debit_note_id' => $debitNote->id,
                        'product_id' => $line['product_id'],
                        'account_id' => $line['account_id'],
                        'project_id' => $line['project_id'],
                        'quantity' => $line['quantity'],
                        'unit_price' => $line['unit_price'],
                        'tax_percentage' => $line['tax_percentage'],
                        'tax_amount' => $line['tax_amount'],
                        'total_amount' => $line['total_amount'],
                        'creator_id' => Auth::id(),
                        'created_by' => $tenantId,
                    ]);

                    foreach ($line['taxes'] as $tax) {
                        DebitNoteItemTax::create([
                            'item_id' => $debitNoteItem->id,
                            'tax_name' => $tax->tax_name,
                            'tax_rate' => $tax->rate,
                        ]);
                    }
                }

                return $debitNote;
            });

            return redirect()->route('account.debit-notes.show', $debitNote->id)
                ->with('success', __('Debit note created successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function show(DebitNote $debitNote)
    {
        if(Auth::user()->can('view-debit-notes') &&
           (Auth::user()->type == 'vendor' ? $debitNote->vendor_id == Auth::id() : $debitNote->created_by == creatorId())){
            if(!$this->checkDebitNoteAccess($debitNote)) {
                return redirect()->route('account.debit-notes.index')->with('error', __('Permission denied'));
            }

            $debitNote->load(['vendor', 'vendorDetails:id,user_id,company_name,contact_person_email', 'items.product', 'items.taxes', 'purchaseReturn', 'invoice:id,invoice_number', 'items.account:id,account_code,account_name', 'costCentre:id,code,name', 'applications.payment']);

            $canSetAccounts = $debitNote->status === 'draft' && Auth::user()->type !== 'vendor'
                && (Auth::user()->can('approve-debit-notes') || Auth::user()->can('create-debit-notes'));

            return Inertia::render('Account/DebitNotes/View', [
                'debitNote' => $debitNote,
                'accountOptions' => $canSetAccounts ? ChartOfAccount::billAccountOptions(creatorId())->values() : [],
            ]);
        }
        else{
            return redirect()->route('account.debit-notes.index')->with('error', __('Permission denied'));
        }
    }

    /**
     * Sets the purchase account of lines on a DRAFT debit note, so a draft saved without one (before accounts were
     * required, or a service line from a purchase return) can be approved. Approved notes and their journals are
     * never changed here. Audited as a change of the debit note.
     */
    public function accounts(Request $request, DebitNote $debitNote)
    {
        $user = Auth::user();
        if (!($user->can('approve-debit-notes') || $user->can('create-debit-notes')) || $user->type === 'vendor'
            || (int) $debitNote->created_by !== (int) creatorId() || !$this->checkDebitNoteAccess($debitNote)) {
            return back()->with('error', __('Permission denied'));
        }
        $allowed = ChartOfAccount::billAccountOptions(creatorId())->pluck('id')->all();
        $data = $request->validate([
            'accounts' => ['required', 'array', 'min:1'],
            'accounts.*' => ['required', 'integer', Rule::in($allowed)],
        ], [], ['accounts.*' => __('purchase account')]);
        $lines = $debitNote->items()->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (array_diff(array_map('intval', array_keys($data['accounts'])), $lines)) {
            return back()->with('error', __('A line is not on this debit note.'));
        }
        // Shakir #51 (C1a 8c): a line with a project cannot move to an account that carries none (such as Inventory 1200),
        // or the project would be dropped silently at approval.
        $projects = $debitNote->items()->whereNotNull('project_id')->pluck('project_id', 'id');
        foreach ($data['accounts'] as $lineId => $accountId) {
            if ($projects->has((int) $lineId) && !\Workdo\Account\Services\CostCentres::carries((int) $accountId)) {
                return back()->with('error', __('This line has a project, so its account must be an income or expense account. Remove the project first.'));
            }
        }

        $saved = app(AuditTrail::class)->record($debitNote, 'changed', function () use ($debitNote, $data) {
            $locked = DebitNote::whereKey($debitNote->id)->lockForUpdate()->first();
            if (!$locked || $locked->status !== 'draft') {
                return false;
            }
            foreach ($data['accounts'] as $lineId => $accountId) {
                DebitNoteItem::where('debit_note_id', $locked->id)->whereKey((int) $lineId)->update(['account_id' => (int) $accountId]);
            }

            return true;
        }, 'draft');

        if (!$saved) {
            return back()->with('error', __('Only the accounts of a draft debit note can be changed.'));
        }

        return back()->with('success', __('Purchase accounts saved.'));
    }

    public function approve(DebitNote $debitNote)
    {
        if(Auth::user()->can('approve-debit-notes')){
            if ($debitNote->status !== 'draft') {
                return back()->with('error', __('Only draft debit notes can be approved.'));
            }
            try {
                // Everything is saved or nothing is. Locked and re-checked, so a second click cannot post it twice.
                $approved = app(AuditTrail::class)->record($debitNote, 'approved', function () use ($debitNote) {
                    $locked = DebitNote::whereKey($debitNote->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status !== 'draft') {
                        return false;
                    }

                    // Create journal entries
                    $this->journalService->createDebitNoteJournal($locked);

                    $locked->update([
                        'status' => 'approved',
                        'approved_by' => Auth::id()
                    ]);

                    return true;
                }, attempts: 3);

                if (!$approved) {
                    return back()->with('error', __('Only draft debit notes can be approved.'));
                }
                $debitNote->refresh();
                ApproveDebitNote::dispatch($debitNote);

                if(company_setting('Debit Note Approval') == 'on') {
                    $debitNote->load('vendor', 'invoice', 'purchaseReturn');
                    $emailData = [
                        'debit_note_number' => $debitNote->debit_note_number ?? null,
                        'debit_note_date'   => $debitNote->debit_note_date ? \Carbon\Carbon::parse($debitNote->debit_note_date)->format('d M Y') : null,
                        'vendor_name'       => $debitNote->vendor->name ?? null,
                        'invoice_number'    => $debitNote->invoice->invoice_number ?? null,
                        'return_number'     => $debitNote->purchaseReturn->return_number ?? null,
                        'reason'            => $debitNote->reason ?? null,
                        'total_amount'      => number_format($debitNote->total_amount, 2),
                    ];
                    $message = EmailTemplate::sendEmailTemplate('Debit Note Approval', [$debitNote->vendor->email ?? null], $emailData);
                    if($message['is_success'] == false && !empty($message['error'])) {
                        return back()
                            ->with('success', __('Debit note approved successfully.'))
                            ->with('error', $message['error']);
                    }
                }
                return back()->with('success', __('Debit note approved successfully.'));
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(DebitNote $debitNote)
    {
        if(Auth::user()->can('delete-debit-notes')){
            if ($debitNote->status !== 'draft') {
                return back()->with('error', __('Only draft debit notes can be deleted.'));
            }

            $deleted = app(AuditTrail::class)->record($debitNote, 'deleted', function () use ($debitNote) {
                DestroyDebitNote::dispatch($debitNote);

                return $debitNote->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return back()->with('error', __('Only draft debit notes can be deleted.'));
            }
            return back()->with('success', __('Debit note deleted successfully.'));
        }
        else {
            return back()->with('error', __('Permission denied'));
        }
    }
}
