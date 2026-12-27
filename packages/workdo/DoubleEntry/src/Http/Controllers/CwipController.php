<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\DoubleEntry\Models\CwipCost;
use Workdo\DoubleEntry\Models\CwipProject;
use Workdo\Account\Exceptions\PeriodClosedException;
use Workdo\DoubleEntry\Services\CwipCapitalisation;
use Workdo\DoubleEntry\Services\CwipPreview;

/**
 * Shakir Step 5 stage S9 (PROVISIONAL): capital work in progress. Data and preview; capitalisation posting (D4a)
 * is in CwipCapitalisation, behind its own switch and permission.
 */
class CwipController extends Controller
{
    public function __construct(private CwipPreview $cwip)
    {
    }

    public function index()
    {
        $this->authorizeManage();
        $company = creatorId();

        return Inertia::render('DoubleEntry/Cwip/Index', [
            'enabled' => CwipPreview::enabled($company),
            'posting' => ['enabled' => ProvisionalFeatures::on(CwipCapitalisation::ENABLED, $company), 'can' => (bool) Auth::user()->can(CwipCapitalisation::PERMISSION)],
            'projects' => CwipProject::where('created_by', $company)->orderByDesc('id')->get()->map(function (CwipProject $p) {
                $d = $this->cwip->detail($p);

                return ['id' => $p->id, 'number' => $p->number, 'name' => $p->name, 'status' => $p->status, 'status_label' => __(CwipProject::STATUSES[$p->status]),
                    'total' => $d['total'], 'lines' => count($d['costs']), 'flags' => collect($d['flags'])->pluck(1)->values()];
            })->values(),
            'options' => $this->options($company),
        ]);
    }

    public function show(Request $request, CwipProject $project)
    {
        $this->authorizeManage();
        $this->own($project);
        $company = creatorId();
        $lookup = null;
        if ($request->filled('lookup_type') && $request->filled('lookup_number') && isset(CwipCost::SOURCES[$request->string('lookup_type')->toString()])) {
            $type = $request->string('lookup_type')->toString();
            $linked = CwipCost::where('created_by', $company)->where('source_type', $type)->pluck('project_id', 'source_line_id');
            $lookup = ['type' => $type, 'number' => $request->string('lookup_number')->toString(),
                'lines' => array_map(fn ($l) => $l + ['linked' => isset($linked[$l['line_id']])], $this->cwip->sourceLines($company, $type, $request->string('lookup_number')->toString()))];
        }

        return Inertia::render('DoubleEntry/Cwip/Show', [
            'enabled' => CwipPreview::enabled($company),
            'project' => $project->toArray() + [
                'status_label' => __(CwipProject::STATUSES[$project->status]),
                'cwip_account' => $this->cwip->accountLabel($company, $project->cwip_account_id),
                'asset_account' => $this->cwip->accountLabel($company, $project->asset_account_id),
                'asset_category' => $project->asset_category_id ? DB::table('assets_categories')->where('created_by', $company)->where('id', $project->asset_category_id)->value('name') : null,
            ],
            'detail' => $this->cwip->detail($project),
            'capitalisation' => $this->capitalisationInfo($project, $company),
            'lookup' => $lookup,
            'options' => $this->options($company),
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = CwipPreview::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(CwipPreview::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Capital work in progress', 'changed', [CwipPreview::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('Capital work in progress is switched on.') : __('Capital work in progress is switched off.'));
    }

    public function store(Request $request)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $values = $this->checked($request->validate($this->rules()), $company);
        $project = DB::transaction(function () use ($values, $company) {
            $year = now()->format('Y');
            $last = CwipProject::where('created_by', $company)->where('number', 'like', "CW-{$year}-%")->lockForUpdate()->pluck('number')
                ->map(fn ($n) => (int) substr($n, 8))->max() ?? 0;

            return app(AuditTrail::class)->created(fn () => CwipProject::create($values + [
                'number' => sprintf('CW-%s-%03d', $year, $last + 1), 'status' => 'under_construction', 'creator_id' => Auth::id(), 'created_by' => $company,
            ]));
        });

        return redirect()->route('double-entry.cwip.show', $project->id)->with('success', __('Project :number saved. Nothing is posted.', ['number' => $project->number]));
    }

    public function update(Request $request, CwipProject $project)
    {
        $this->authorizeManage(true);
        $this->own($project);
        $this->open($project);
        $values = $this->checked($request->validate($this->rules() + ['status' => ['required', Rule::in(['under_construction', 'ready'])]]), (int) $project->created_by);
        app(AuditTrail::class)->record($project, 'changed', fn () => $project->update($values));

        return back()->with('success', __('Project saved. Nothing is posted.'));
    }

    public function cancel(Request $request, CwipProject $project)
    {
        $this->authorizeManage(true);
        $this->own($project);
        $this->open($project);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        app(AuditTrail::class)->record($project, 'cancelled', fn () => $project->update(['status' => 'cancelled', 'cancel_reason' => $data['reason'], 'cancelled_at' => now()]));

        return back()->with('success', __('Project cancelled. It stays in the list for the record.'));
    }

    public function storeCost(Request $request, CwipProject $project)
    {
        $this->authorizeManage(true);
        $this->own($project);
        $this->open($project);
        $company = (int) $project->created_by;
        $data = $request->validate([
            'source_type' => ['required', Rule::in(array_keys(CwipCost::SOURCES))],
            'source_line_id' => 'required|integer',
            'notes' => 'nullable|string|max:500',
        ]);
        $source = $this->cwip->sourceLines($company, $data['source_type'], null, (int) $data['source_line_id'])[0] ?? null;
        if (!$source) {
            throw ValidationException::withMessages(['source_line_id' => __('The selected source line is not available.')]);
        }
        if (!$source['final'] || !empty($source['cancelled'])) {
            throw ValidationException::withMessages(['source_line_id' => __('Only lines of posted documents can be linked (:number is :status).', ['number' => $source['number'], 'status' => $source['status'].(!empty($source['cancelled']) ? ' ('.__('cancelled').')' : '')])]);
        }
        $other = CwipCost::where('created_by', $company)->where('source_type', $data['source_type'])->where('source_line_id', $source['line_id'])->first();
        if ($other) {
            throw ValidationException::withMessages(['source_line_id' => __('This line is already linked to project :number.', ['number' => CwipProject::find($other->project_id)?->number])]);
        }
        DB::transaction(fn () => app(AuditTrail::class)->created(fn () => CwipCost::create([
            'project_id' => $project->id, 'source_type' => $data['source_type'], 'source_id' => $source['document_id'], 'source_line_id' => $source['line_id'],
            'source_amount' => $source['amount'], 'notes' => $data['notes'] ?? null, 'creator_id' => Auth::id(), 'created_by' => $company,
        ])));

        return back()->with('success', __('Cost line linked. Nothing is posted.'));
    }

    public function destroyCost(CwipCost $cost)
    {
        $this->authorizeManage(true);
        abort_unless((int) $cost->created_by === (int) creatorId(), 404);
        $this->open($cost->project);
        app(AuditTrail::class)->record($cost, 'deleted', fn () => $cost->delete());

        return back()->with('success', __('Cost line removed.'));
    }

    /** D4a: switch for capitalisation posting (also needs the CWIP switch). */
    public function capitalisationSwitch(Request $request)
    {
        $this->authorizeManage();
        abort_unless(Auth::user()->can(CwipCapitalisation::PERMISSION), 403);
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = ProvisionalFeatures::on(CwipCapitalisation::ENABLED, $company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(CwipCapitalisation::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'CWIP capitalisation', 'changed', [CwipCapitalisation::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('CWIP capitalisation is switched on.') : __('CWIP capitalisation is switched off.'));
    }

    public function capitalise(Request $request, CwipProject $project, CwipCapitalisation $capitalisation)
    {
        $this->authorizeManage(true);
        $this->own($project);
        $data = $request->validate([
            'in_service_date' => 'required|date_format:Y-m-d',
            'depreciation_method' => ['required', Rule::in(array_keys(CwipCapitalisation::METHODS))],
            'useful_life_years' => 'required|integer|min:1|max:100',
            'salvage_value' => 'nullable|numeric|min:0',
            'cost_centre_id' => 'nullable|integer',
        ]);
        try {
            $project = $capitalisation->capitalise($project, $data, (int) Auth::id());
        } catch (PeriodClosedException $e) {
            return back()->withErrors(['in_service_date' => $e->getMessage()]);
        }
        app(AuditTrail::class)->summary('cwip_project', (int) $project->created_by, (int) $project->id, (string) $project->number, 'capitalised', [
            'in_service_date' => $data['in_service_date'], 'amount' => (string) $project->capitalised_amount, 'asset_id' => $project->asset_id,
            'journal_id' => $project->capitalisation_journal_id, 'depreciation_method' => $data['depreciation_method'], 'useful_life_years' => $data['useful_life_years'],
        ]);

        return back()->with('success', __('Project capitalised: the journal is posted and the asset is created.'));
    }

    public function undoCapitalisation(Request $request, CwipProject $project, CwipCapitalisation $capitalisation)
    {
        $this->authorizeManage(true);
        $this->own($project);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        try {
            $project = $capitalisation->undo($project, $data['reason'], (int) Auth::id());
        } catch (PeriodClosedException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }
        app(AuditTrail::class)->summary('cwip_project', (int) $project->created_by, (int) $project->id, (string) $project->number, 'capitalisation undone', [
            'reason' => $data['reason'], 'undo_journal_id' => $project->undo_journal_id,
        ]);

        return back()->with('success', __('Capitalisation undone: a compensating journal is posted and the asset is removed.'));
    }

    private function capitalisationInfo(CwipProject $project, int $company): array
    {
        $journalNumber = fn ($id) => $id ? DB::table('journal_entries')->where('created_by', $company)->where('id', $id)->value('journal_number') : null;

        return [
            'enabled' => CwipCapitalisation::enabled($company),
            'can' => (bool) Auth::user()->can(CwipCapitalisation::PERMISSION),
            'blockers' => $project->status === 'capitalised' ? [] : app(CwipCapitalisation::class)->blockers($project),
            'methods' => collect(CwipCapitalisation::METHODS)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
            'cost_centres' => DB::table('cost_centres')->where('created_by', $company)->where('is_active', 1)->orderBy('code')->get(['id', 'code', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'label' => trim($c->code.' '.$c->name)])->all(),
            'journal' => $project->capitalisation_journal_id ? ['id' => (int) $project->capitalisation_journal_id, 'number' => $journalNumber($project->capitalisation_journal_id)] : null,
            'undo_journal' => $project->undo_journal_id ? ['id' => (int) $project->undo_journal_id, 'number' => $journalNumber($project->undo_journal_id)] : null,
            'asset' => $project->asset_id ? ['id' => (int) $project->asset_id, 'name' => DB::table('assets')->where('created_by', $company)->where('id', $project->asset_id)->value('name')] : null,
        ];
    }

    private function rules(): array
    {
        return [
            'name' => 'required|string|max:191',
            'cwip_account_id' => 'nullable|integer',
            'asset_account_id' => 'nullable|integer',
            'asset_category_id' => 'nullable|integer',
            'expected_completion_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
        ];
    }

    private function checked(array $data, int $company): array
    {
        $accounts = $this->cwip->accounts($company);
        $errors = [];
        foreach (['cwip_account_id', 'asset_account_id'] as $field) {
            if (empty($data[$field])) {
                $data[$field] = null;
                continue;
            }
            $account = $accounts[(int) $data[$field]] ?? null;
            if (!$account || !$account['active']) {
                $errors[$field] = __('The selected account is not available.');
            } elseif ($account['category'] !== 'assets') {
                $errors[$field] = __('Choose an account of the kind :kind.', ['kind' => __('Assets')]);
            }
        }
        if (!empty($data['asset_category_id']) && !DB::table('assets_categories')->where('created_by', $company)->where('id', $data['asset_category_id'])->exists()) {
            $errors['asset_category_id'] = __('The selected asset category is not available.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $data['asset_category_id'] = !empty($data['asset_category_id']) ? (int) $data['asset_category_id'] : null;
        $data['expected_completion_date'] = $data['expected_completion_date'] ?? null;
        $data['notes'] = $data['notes'] ?? null;

        return $data;
    }

    private function options(int $company): array
    {
        return [
            'accounts' => array_values(array_filter($this->cwip->accounts($company), fn ($a) => $a['active'] && $a['category'] === 'assets')),
            'categories' => DB::table('assets_categories')->where('created_by', $company)->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => (int) $c->id, 'name' => (string) $c->name])->all(),
            'sources' => collect(CwipCost::SOURCES)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
        ];
    }

    private function own(CwipProject $project): void
    {
        abort_unless((int) $project->created_by === (int) creatorId(), 404);
    }

    private function open(CwipProject $project): void
    {
        if ($project->status === 'cancelled') {
            throw ValidationException::withMessages(['project' => __('A cancelled project cannot be changed.')]);
        }
        if ($project->status === 'capitalised') {
            throw ValidationException::withMessages(['project' => __('A capitalised project cannot be changed. Undo the capitalisation first.')]);
        }
    }

    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-cwip'), 403);
        if ($change && !CwipPreview::enabled()) {
            abort(403, __('Capital work in progress is switched off for this company.'));
        }
    }
}
