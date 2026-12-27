<?php

namespace Workdo\Taskly\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\Taskly\Models\Project;
use Workdo\Taskly\Models\ProjectBoqItem;
use Workdo\Taskly\Models\ProjectBoqTerm;
use Workdo\Taskly\Models\ProjectClaim;
use Workdo\Taskly\Models\ProjectClaimItem;
use Workdo\Taskly\Models\ProjectRetentionRelease;
use Workdo\Taskly\Models\ProjectVariation;
use Workdo\Taskly\Services\BoqClaimCalculator;

/**
 * Construction: bill of quantities, progress claims and retention of a project. Tracking only (no journals).
 * Every record belongs to a project of the signed-in company; ids from the browser are always looked up inside it,
 * and the amounts are calculated on the server (BoqClaimCalculator), never taken from the browser.
 */
class ProjectBoqController extends Controller
{
    private function allow(string $permission, Project $project): void
    {
        abort_unless(\App\Services\Industry\Industry::allowsBoq(Auth::user()), 404);
        abort_unless(Auth::user()->can($permission) && $project->created_by == creatorId(), 403);
    }

    private function item(Project $project, ProjectBoqItem $item): ProjectBoqItem
    {
        abort_unless($item->project_id === $project->id && $item->created_by == creatorId(), 404);

        return $item;
    }

    private function claim(Project $project, ProjectClaim $claim): ProjectClaim
    {
        abort_unless($claim->project_id === $project->id && $claim->created_by == creatorId(), 404);

        return $claim;
    }

    private function retentionPercent(Project $project): float
    {
        return (float) (ProjectBoqTerm::where('project_id', $project->id)->where('created_by', creatorId())->value('retention_percent') ?? 10);
    }

    /** The BOQ is fixed once a claim was certified (variation orders are a later step), so past claims stay true. */
    private function locked(Project $project): bool
    {
        return ProjectClaim::where('project_id', $project->id)->where('created_by', creatorId())->where('status', 'certified')->exists();
    }

    /** A draft claim copied its amounts and retention rate from the BOQ when it was opened, so the BOQ waits until it is decided. */
    private function noDraftClaim(Project $project): void
    {
        abort_if(ProjectClaim::where('project_id', $project->id)->where('created_by', creatorId())->where('status', 'draft')->exists(), 422, __('Delete or certify the draft claim first.'));
    }

    private function retentionHeld(Project $project): float
    {
        $held = (float) ProjectClaim::where('project_id', $project->id)->where('created_by', creatorId())->where('status', 'certified')->sum('retention_this_claim');
        $released = (float) ProjectRetentionRelease::where('project_id', $project->id)->where('created_by', creatorId())->sum('amount');

        return round($held - $released, 2);
    }

    public function index(Project $project)
    {
        $this->allow('manage-project-boq', $project);
        $items = ProjectBoqItem::where('project_id', $project->id)->where('created_by', creatorId())->orderBy('sort_order')->orderBy('id')->get();
        $claims = ProjectClaim::where('project_id', $project->id)->where('created_by', creatorId())->orderBy('claim_no')->get();
        $releases = ProjectRetentionRelease::where('project_id', $project->id)->where('created_by', creatorId())->orderBy('release_date')->get(['id', 'release_date', 'amount', 'notes']);
        $variations = ProjectVariation::where('project_id', $project->id)->where('created_by', creatorId())->orderBy('vo_no')->get(['id', 'vo_no', 'title', 'status', 'total_amount']);
        $voNo = $variations->pluck('vo_no', 'id');
        $variationTotal = round((float) $variations->where('status', 'approved')->sum('total_amount'), 2);
        $contractSum = round($items->where('kind', 'item')->sum(fn ($i) => BoqClaimCalculator::amount((float) $i->quantity, (float) $i->rate)), 2);
        $certified = $claims->where('status', 'certified');

        return Inertia::render('Taskly/ProjectBoq/Index', [
            'project' => ['id' => $project->id, 'name' => $project->name],
            'items' => $items->map(fn ($i) => [
                'id' => $i->id, 'vo' => $i->variation_id ? ($voNo[$i->variation_id] ?? null) : null, 'kind' => $i->kind, 'code' => $i->code, 'description' => $i->description, 'unit' => $i->unit,
                'quantity' => (float) $i->quantity, 'rate' => (float) $i->rate,
                'amount' => $i->kind === 'item' ? BoqClaimCalculator::amount((float) $i->quantity, (float) $i->rate) : null,
            ])->values(),
            'claims' => $claims->map(fn ($c) => [
                'id' => $c->id, 'claim_no' => $c->claim_no, 'claim_date' => $c->claim_date?->toDateString(), 'status' => $c->status,
                'gross_this_claim' => (float) $c->gross_this_claim, 'retention_this_claim' => (float) $c->retention_this_claim, 'net_due' => (float) $c->net_due,
            ])->values(),
            'releases' => $releases,
            'variations' => $variations->map(fn ($v) => ['id' => $v->id, 'vo_no' => $v->vo_no, 'title' => $v->title, 'status' => $v->status, 'total_amount' => (float) $v->total_amount])->values(),
            'summary' => [
                'contract_sum' => $contractSum,
                'variations_total' => $variationTotal,
                'original_sum' => round($contractSum - $variationTotal, 2),
                'certified_gross' => round((float) $certified->sum('gross_this_claim'), 2),
                'retention_percent' => $this->retentionPercent($project),
                'retention_withheld' => round((float) $certified->sum('retention_this_claim'), 2),
                'retention_released' => round((float) $releases->sum('amount'), 2),
                'retention_held' => $this->retentionHeld($project),
                'net_certified' => round((float) $certified->sum('net_due'), 2),
            ],
            'locked' => $this->locked($project),
            'has_draft' => $claims->where('status', 'draft')->isNotEmpty(),
            'can' => [
                'edit' => Auth::user()->can('edit-project-boq'),
                'claim' => Auth::user()->can('create-project-claims'),
                'release' => Auth::user()->can('release-project-retention'),
                'variation' => Auth::user()->can('edit-project-boq'),
            ],
        ]);
    }

    private function itemRules(): array
    {
        return [
            'kind' => ['required', 'in:section,item'],
            'code' => ['nullable', 'string', 'max:30'],
            'description' => ['required', 'string', 'max:500'],
            'unit' => ['nullable', 'string', 'max:20'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ];
    }

    /** The CSV header and one example line per kind, for the import. */
    public function importTemplate(Project $project)
    {
        $this->allow('edit-project-boq', $project);
        $csv = "type,code,description,unit,quantity,rate\nsection,1,Substructure,,,\nitem,1.1,Excavation,m3,120,18.50\nitem,1.2,Concrete C30,m3,45,310\n";

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="boq-template.csv"']);
    }

    /**
     * Appends the lines of a CSV file to the BOQ. All or nothing: the whole file is checked first and any bad row stops the import
     * with its row number. Columns (by header name, any order): type (section|item), code, description, unit, quantity, rate.
     * Without a type column a row with no quantity and no rate is a section. Comma or semicolon separated, UTF-8.
     */
    public function importCsv(Request $request, Project $project)
    {
        $this->allow('edit-project-boq', $project);
        abort_if($this->locked($project), 422, __('The BOQ is fixed after the first certified claim.'));
        $this->noDraftClaim($project);
        $request->validate(['file' => ['required', 'file', 'max:1024', 'mimes:csv,txt']]);

        $text = (string) file_get_contents($request->file('file')->getRealPath());
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        abort_unless(mb_check_encoding($text, 'UTF-8'), 422, __('Save the file as CSV UTF-8.'));
        $firstLine = strtok($text, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $header = fgetcsv($stream, 0, $delimiter);
        $aliases = ['type' => ['type', 'kind'], 'code' => ['code', 'no', 'item no', 'item code', 'ref'], 'description' => ['description', 'desc', 'item', 'name'],
            'unit' => ['unit', 'uom'], 'quantity' => ['quantity', 'qty'], 'rate' => ['rate', 'unit rate', 'price', 'unit price']];
        $col = [];
        foreach ($header ?: [] as $i => $h) {
            $h = strtolower(trim((string) $h));
            foreach ($aliases as $key => $names) {
                if (in_array($h, $names, true) && !isset($col[$key])) {
                    $col[$key] = $i;
                }
            }
        }
        if (!isset($col['description'])) {
            fclose($stream);

            return back()->withErrors(['import' => __('The first row must be a header with at least a "description" column.')]);
        }

        $number = function (string $v) use ($delimiter): ?float {
            $v = str_replace([' ', "\xC2\xA0"], '', trim($v));
            if ($v === '') {
                return null;
            }
            $v = $delimiter === ';' ? str_replace(',', '.', str_replace('.', '', $v)) : str_replace(',', '', $v);

            return is_numeric($v) ? (float) $v : NAN;
        };
        $rows = [];
        $errors = [];
        $line = 1;
        while (($r = fgetcsv($stream, 0, $delimiter)) !== false) {
            $line++;
            if (count($r) === 1 && trim((string) $r[0]) === '') {
                continue;
            }
            $get = fn (string $k) => isset($col[$k]) ? trim((string) ($r[$col[$k]] ?? '')) : '';
            $qty = $number($get('quantity'));
            $rate = $number($get('rate'));
            $type = strtolower($get('type'));
            $kind = in_array($type, ['section', 'item'], true) ? $type : ($type === '' && $qty === null && $rate === null ? 'section' : 'item');
            $desc = $get('description');
            $bad = [];
            if ($desc === '') {
                $bad[] = __('description is empty');
            } elseif (mb_strlen($desc) > 500) {
                $bad[] = __('description is longer than 500 characters');
            }
            if ($type !== '' && !in_array($type, ['section', 'item'], true)) {
                $bad[] = __('type must be section or item');
            }
            if (mb_strlen($get('code')) > 30) {
                $bad[] = __('code is longer than 30 characters');
            }
            if (mb_strlen($get('unit')) > 20) {
                $bad[] = __('unit is longer than 20 characters');
            }
            if ($kind === 'item') {
                foreach (['quantity' => $qty, 'rate' => $rate] as $name => $v) {
                    if ($v === null) {
                        $bad[] = __(':f is missing', ['f' => $name]);
                    } elseif (is_nan($v) || $v < 0 || $v > 999999999) {
                        $bad[] = __(':f is not a valid number', ['f' => $name]);
                    }
                }
            }
            if ($bad) {
                if (count($errors) < 30) {
                    $errors[] = __('Row :n: :e', ['n' => $line, 'e' => implode(', ', $bad)]);
                }
                $rows[] = null;
            } else {
                $rows[] = ['kind' => $kind, 'code' => $get('code') ?: null, 'description' => $desc, 'unit' => $kind === 'item' ? ($get('unit') ?: null) : null,
                    'quantity' => $kind === 'item' ? $qty : 0, 'rate' => $kind === 'item' ? $rate : 0];
            }
            if (count($rows) > 2000) {
                $errors[] = __('The file has more than 2000 rows. Split it.');
                break;
            }
        }
        fclose($stream);
        if ($errors) {
            return back()->withErrors(['import' => implode("\n", $errors)]);
        }
        if (!$rows) {
            return back()->withErrors(['import' => __('The file has no lines.')]);
        }

        DB::transaction(function () use ($rows, $project) {
            $order = (int) ProjectBoqItem::where('project_id', $project->id)->where('created_by', creatorId())->lockForUpdate()->max('sort_order');
            foreach ($rows as $row) {
                ProjectBoqItem::create($row + ['project_id' => $project->id, 'sort_order' => ++$order, 'creator_id' => Auth::id(), 'created_by' => creatorId()]);
            }
        });

        return back()->with('success', __(':n lines imported.', ['n' => count($rows)]));
    }

    public function storeItem(Request $request, Project $project)
    {
        $this->allow('edit-project-boq', $project);
        abort_if($this->locked($project), 422, __('The BOQ is fixed after the first certified claim.'));
        $this->noDraftClaim($project);
        $data = $request->validate($this->itemRules());
        if ($data['kind'] === 'section') {
            $data['quantity'] = 0;
            $data['rate'] = 0;
            $data['unit'] = null;
        }
        $next = (int) ProjectBoqItem::where('project_id', $project->id)->where('created_by', creatorId())->max('sort_order') + 1;
        ProjectBoqItem::create($data + ['project_id' => $project->id, 'sort_order' => $next, 'creator_id' => Auth::id(), 'created_by' => creatorId()]);

        return back()->with('success', __('BOQ line added.'));
    }

    public function updateItem(Request $request, Project $project, ProjectBoqItem $item)
    {
        $this->allow('edit-project-boq', $project);
        $this->item($project, $item);
        abort_if($item->variation_id, 422, __('This line came from a variation. Change it with another variation.'));
        abort_if($this->locked($project), 422, __('The BOQ is fixed after the first certified claim.'));
        $this->noDraftClaim($project);
        $data = $request->validate($this->itemRules());
        if ($item->kind === 'section') {
            $data = ['code' => $data['code'] ?? null, 'description' => $data['description']];
        } else {
            unset($data['kind']);
        }
        $item->update($data);

        return back()->with('success', __('BOQ line updated.'));
    }

    public function destroyItem(Project $project, ProjectBoqItem $item)
    {
        $this->allow('edit-project-boq', $project);
        $this->item($project, $item);
        abort_if($item->variation_id, 422, __('This line came from a variation. Change it with another variation.'));
        abort_if($this->locked($project), 422, __('The BOQ is fixed after the first certified claim.'));
        $this->noDraftClaim($project);
        $item->delete();

        return back()->with('success', __('BOQ line deleted.'));
    }

    public function updateTerms(Request $request, Project $project)
    {
        $this->allow('edit-project-boq', $project);
        abort_if($this->locked($project), 422, __('The retention rate is fixed after the first certified claim.'));
        $this->noDraftClaim($project);
        $data = $request->validate(['retention_percent' => ['required', 'numeric', 'min:0', 'max:100']]);
        ProjectBoqTerm::updateOrCreate(
            ['project_id' => $project->id, 'created_by' => creatorId()],
            ['retention_percent' => $data['retention_percent'], 'creator_id' => Auth::id()]
        );

        return back()->with('success', __('Retention rate saved.'));
    }

    /** Opens the next claim: every BOQ line starts at the percent of the last certified claim. */
    public function storeClaim(Project $project)
    {
        $this->allow('create-project-claims', $project);
        abort_if(ProjectClaim::where('project_id', $project->id)->where('created_by', creatorId())->where('status', 'draft')->exists(), 422, __('Finish the draft claim first.'));
        $items = ProjectBoqItem::where('project_id', $project->id)->where('created_by', creatorId())->where('kind', 'item')->get();
        abort_if($items->isEmpty(), 422, __('Add BOQ lines before the first claim.'));

        $claim = DB::transaction(function () use ($project, $items) {
            $no = (int) ProjectClaim::where('project_id', $project->id)->where('created_by', creatorId())->lockForUpdate()->max('claim_no') + 1;
            $claim = ProjectClaim::create([
                'project_id' => $project->id, 'claim_no' => $no, 'claim_date' => now()->toDateString(), 'status' => 'draft',
                'retention_percent' => $this->retentionPercent($project), 'creator_id' => Auth::id(), 'created_by' => creatorId(),
            ]);
            $prev = $this->previousAmounts($project, $claim->id);
            foreach ($items as $i) {
                $contract = BoqClaimCalculator::amount((float) $i->quantity, (float) $i->rate);
                $previous = $prev[$i->id] ?? 0.0;
                ProjectClaimItem::create([
                    'claim_id' => $claim->id, 'boq_item_id' => $i->id, 'contract_amount' => $contract, 'previous_amount' => $previous,
                    'cumulative_amount' => $previous, 'cumulative_percent' => BoqClaimCalculator::percentOf($previous, $contract),
                    'this_amount' => 0, 'created_by' => creatorId(),
                ]);
            }
            $this->recalculate($claim);

            return $claim;
        });

        return redirect()->route('project.claims.show', [$project->id, $claim->id]);
    }

    /** What earlier CERTIFIED claims already paid per BOQ line. */
    private function previousAmounts(Project $project, int $exceptClaimId): array
    {
        return ProjectClaimItem::query()
            ->join('project_claims', 'project_claims.id', '=', 'project_claim_items.claim_id')
            ->where('project_claims.project_id', $project->id)->where('project_claims.created_by', creatorId())
            ->where('project_claims.status', 'certified')->where('project_claims.id', '!=', $exceptClaimId)
            ->groupBy('project_claim_items.boq_item_id')
            ->selectRaw('project_claim_items.boq_item_id as id, MAX(project_claim_items.cumulative_amount) as amount')
            ->pluck('amount', 'id')->map(fn ($v) => (float) $v)->all();
    }

    /** Works out all amounts of a draft claim from its percents (server side) and stores them. */
    private function recalculate(ProjectClaim $claim): array
    {
        $rows = ProjectClaimItem::where('claim_id', $claim->id)->get()->keyBy('boq_item_id');
        $result = BoqClaimCalculator::calculate(
            $rows->map(fn ($r) => ['contract_amount' => (float) $r->contract_amount, 'previous_amount' => (float) $r->previous_amount, 'cumulative_percent' => (float) $r->cumulative_percent])->all(),
            (float) $claim->retention_percent
        );
        foreach ($result['lines'] as $itemId => $line) {
            $rows[$itemId]->update(['cumulative_percent' => $line['cumulative_percent'], 'cumulative_amount' => $line['cumulative_amount'], 'this_amount' => $line['this_amount']]);
        }
        $claim->update(collect($result)->except('lines')->all());

        return $result;
    }

    public function showClaim(Project $project, ProjectClaim $claim)
    {
        $this->allow('manage-project-boq', $project);
        $this->claim($project, $claim);
        $boq = ProjectBoqItem::where('project_id', $project->id)->where('created_by', creatorId())->orderBy('sort_order')->orderBy('id')->get()->keyBy('id');
        $lines = ProjectClaimItem::where('claim_id', $claim->id)->get()->keyBy('boq_item_id');
        $invoice = $claim->sales_invoice_id
            ? \App\Models\SalesInvoice::where('created_by', creatorId())->find($claim->sales_invoice_id, ['id', 'invoice_number', 'status', 'total_amount', 'balance_amount'])
            : null;
        $canInvoice = $claim->status === 'certified' && !$invoice && Auth::user()->canAny(['certify-project-claims']) && Auth::user()->can('create-sales-invoices');
        $customers = $canInvoice ? \App\Models\User::accountingCustomers(creatorId())->orderBy('name')->get(['id', 'name']) : collect();
        $projectClient = $canInvoice ? $project->clients()->whereIn('users.id', $customers->pluck('id'))->value('users.id') : null;

        return Inertia::render('Taskly/ProjectBoq/Claim', [
            'project' => ['id' => $project->id, 'name' => $project->name],
            'claim' => $claim->only(['id', 'claim_no', 'status', 'retention_percent', 'gross_cumulative', 'previous_cumulative', 'gross_this_claim', 'retention_this_claim', 'net_due', 'notes'])
                + ['claim_date' => $claim->claim_date?->toDateString(), 'certified_at' => $claim->certified_at?->toDateTimeString()],
            // Sections in BOQ order, with their lines (a line removed from the BOQ after the claim is simply not shown).
            'rows' => $boq->map(fn ($b) => $b->kind === 'section'
                ? ['id' => $b->id, 'kind' => 'section', 'code' => $b->code, 'description' => $b->description]
                : ($lines->has($b->id) ? ['id' => $b->id, 'kind' => 'item', 'code' => $b->code, 'description' => $b->description, 'unit' => $b->unit,
                    'quantity' => (float) $b->quantity, 'rate' => (float) $b->rate] + collect($lines[$b->id]->only(['contract_amount', 'cumulative_percent', 'cumulative_amount', 'previous_amount', 'this_amount']))->map(fn ($v) => (float) $v)->all() : null))
                ->filter()->values(),
            'can' => ['claim' => Auth::user()->can('create-project-claims'), 'certify' => Auth::user()->can('certify-project-claims'), 'invoice' => $canInvoice],
            'invoice' => $invoice?->only(['id', 'invoice_number', 'status', 'total_amount', 'balance_amount']),
            'customers' => $customers->values(),
            'default_customer_id' => $projectClient,
        ]);
    }

    /**
     * Turns a certified claim into ONE draft sales invoice for its net due (gross less retention), in the company's base currency.
     * Draft only: nothing is posted, so the accountant reviews, adds tax if needed and posts it in Sales. The retention stays in
     * the project's retention ledger; no retention journal is made here.
     */
    public function invoiceClaim(Request $request, Project $project, ProjectClaim $claim, \App\Services\SalesInvoiceService $invoices)
    {
        $this->allow('certify-project-claims', $project);
        $this->claim($project, $claim);
        abort_unless(Auth::user()->can('create-sales-invoices'), 403);
        $data = $request->validate([
            'customer_id' => ['required', 'integer', new \App\Rules\TenantAccountingCustomer(creatorId())],
            'invoice_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
        ]);
        abort_unless(\App\Support\SalesItemTypes::allows(Auth::user(), 'service'), 403);

        $invoice = DB::transaction(function () use ($project, $claim, $data, $invoices) {
            $locked = ProjectClaim::whereKey($claim->id)->lockForUpdate()->first();
            abort_unless($locked->status === 'certified', 422, __('Only a certified claim can be invoiced.'));
            // A link to an invoice that was deleted since is treated as no link.
            $existing = $locked->sales_invoice_id ? \App\Models\SalesInvoice::where('created_by', creatorId())->whereKey($locked->sales_invoice_id)->exists() : false;
            abort_if($existing, 422, __('This claim already has an invoice.'));
            abort_if((float) $locked->net_due <= 0, 422, __('The net due is zero, so there is nothing to invoice.'));

            $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(creatorId());
            $date = $data['invoice_date'] ?? now()->toDateString();
            $title = __('Progress claim :no', ['no' => $locked->claim_no]).' - '.$project->name;
            $invoice = $invoices->create([
                'customer_id' => $data['customer_id'],
                'type' => 'service',
                'invoice_date' => $date,
                'due_date' => $data['due_date'] ?? \Illuminate\Support\Carbon::parse($date)->addDays(30)->toDateString(),
                'currency_code' => $currency,
                'exchange_rate' => 1,
                'subject' => $title,
                'notes' => __('Gross :gross, less retention :pct% (:ret). Net due :net.', ['gross' => number_format((float) $locked->gross_this_claim, 2), 'pct' => rtrim(rtrim(number_format((float) $locked->retention_percent, 2), '0'), '.'), 'ret' => number_format((float) $locked->retention_this_claim, 2), 'net' => number_format((float) $locked->net_due, 2)]),
                'items' => [[
                    'item_name' => $title,
                    'description' => __('Work certified this period, net of retention.'),
                    'quantity' => 1,
                    'unit_price' => (float) $locked->net_due,
                    'tax_percentage' => 0,
                ]],
            ], Auth::id(), creatorId());
            $locked->update(['sales_invoice_id' => $invoice->id]);

            return $invoice;
        });

        return redirect()->route('sales-invoices.show', $invoice->id)->with('success', __('Draft invoice :n created from the claim. Review it, add tax if needed and post it.', ['n' => $invoice->invoice_number]));
    }

    public function saveClaim(Request $request, Project $project, ProjectClaim $claim)
    {
        $this->allow('create-project-claims', $project);
        $this->claim($project, $claim);
        abort_unless($claim->status === 'draft', 422, __('A certified claim cannot be changed.'));
        $data = $request->validate([
            'claim_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array'],
            'lines.*.boq_item_id' => ['required', 'integer'],
            'lines.*.cumulative_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
        DB::transaction(function () use ($claim, $data) {
            $rows = ProjectClaimItem::where('claim_id', $claim->id)->lockForUpdate()->get()->keyBy('boq_item_id');
            foreach ($data['lines'] as $line) {
                $row = $rows[$line['boq_item_id']] ?? null;
                abort_unless($row, 422, __('Unknown BOQ line.'));
                $minPercent = BoqClaimCalculator::percentOf((float) $row->previous_amount, (float) $row->contract_amount);
                if ((float) $line['cumulative_percent'] + 0.005 < $minPercent) {
                    abort(422, __('A line cannot be below what earlier claims already paid.'));
                }
                $row->update(['cumulative_percent' => $line['cumulative_percent']]);
            }
            $claim->update(['claim_date' => $data['claim_date'], 'notes' => $data['notes'] ?? null]);
            $this->recalculate($claim);
        });

        return back()->with('success', __('Claim saved.'));
    }

    public function certifyClaim(Project $project, ProjectClaim $claim)
    {
        $this->allow('certify-project-claims', $project);
        $this->claim($project, $claim);
        DB::transaction(function () use ($claim) {
            $locked = ProjectClaim::whereKey($claim->id)->lockForUpdate()->first();
            abort_unless($locked->status === 'draft', 422, __('This claim is already certified.'));
            $this->recalculate($locked);
            $locked->refresh();
            abort_if((float) $locked->gross_this_claim <= 0, 422, __('Nothing new is claimed. Raise the percent of at least one line.'));
            $locked->update(['status' => 'certified', 'certified_at' => now(), 'certified_by' => Auth::id()]);
        });

        return back()->with('success', __('Claim certified.'));
    }

    public function destroyClaim(Project $project, ProjectClaim $claim)
    {
        $this->allow('create-project-claims', $project);
        $this->claim($project, $claim);
        abort_unless($claim->status === 'draft', 422, __('A certified claim cannot be deleted.'));
        DB::transaction(function () use ($claim) {
            ProjectClaimItem::where('claim_id', $claim->id)->delete();
            $claim->delete();
        });

        return redirect()->route('project.boq', $project->id)->with('success', __('Draft claim deleted.'));
    }

    public function release(Request $request, Project $project)
    {
        $this->allow('release-project-retention', $project);
        $data = $request->validate([
            'release_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        DB::transaction(function () use ($project, $data) {
            // Serialise releases of this project so two clicks cannot release more than is held.
            ProjectClaim::where('project_id', $project->id)->where('created_by', creatorId())->lockForUpdate()->get();
            abort_if(round((float) $data['amount'], 2) > $this->retentionHeld($project) + 0.001, 422, __('You cannot release more than the retention held.'));
            ProjectRetentionRelease::create($data + ['project_id' => $project->id, 'creator_id' => Auth::id(), 'created_by' => creatorId()]);
        });

        return back()->with('success', __('Retention released.'));
    }
}
