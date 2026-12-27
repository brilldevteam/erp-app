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
use Workdo\DoubleEntry\Models\IfrsAccountMapping;
use Workdo\DoubleEntry\Models\IfrsLine;
use Workdo\DoubleEntry\Models\IfrsMappingRule;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;
use Workdo\DoubleEntry\Services\IfrsMapping;

/** Shakir Step 5 stage S1 (PROVISIONAL): statement lines and the manual account-to-line mapping. */
class IfrsMappingController extends Controller
{
    public function index(LedgerHelper $ledger, IfrsMapping $mapping)
    {
        $this->authorizeManage();
        $company = creatorId();
        $mapped = IfrsAccountMapping::where('created_by', $company)->pluck('ifrs_line_id', 'account_id');
        $resolved = $mapping->resolve($company);
        $categories = ['assets' => 'sfp', 'liabilities' => 'sfp', 'equity' => 'sfp', 'revenue' => 'pl', 'expenses' => 'pl'];

        return Inertia::render('DoubleEntry/IfrsMapping/Index', [
            'enabled' => IfrsMapping::enabled($company),
            'lines' => IfrsLine::where('created_by', $company)->withCount('mappings')->orderBy('statement')->orderBy('sort_order')->orderBy('code')->get(),
            'accounts' => collect($ledger->accounts())->map(fn ($a) => [
                'id' => $a['id'], 'code' => $a['code'], 'name' => $a['name'], 'category' => $a['category'],
                'statement' => $categories[$a['category']] ?? null, 'line_id' => isset($mapped[$a['id']]) ? (int) $mapped[$a['id']] : null,
                'resolved_line_id' => $resolved[$a['id']]['line'] ?? null, 'source' => $resolved[$a['id']]['source'] ?? 'unmapped',
            ])->values(),
            'rules' => IfrsMappingRule::where('created_by', $company)->with('line:id,code,name')->orderBy('priority')->orderBy('id')->get()
                ->map(fn ($r) => ['id' => $r->id, 'category' => $r->category, 'code_prefix' => $r->code_prefix, 'priority' => $r->priority,
                    'line' => $r->line ? $r->line->code.' - '.$r->line->name : null,
                    'accounts' => count(array_filter($resolved, fn ($x) => $x['rule'] === $r->id))]),
            'categories' => collect(IfrsMappingRule::CATEGORIES)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
            'statements' => collect(IfrsLine::STATEMENTS)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
            'presentations' => collect(IfrsLine::PRESENTATIONS)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = IfrsMapping::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(IfrsMapping::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'IFRS mapping', 'changed', ['ifrs_mapping_enabled' => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('IFRS mapping is switched on.') : __('IFRS mapping is switched off.'));
    }

    public function storeLine(Request $request)
    {
        $this->authorizeManage(true);
        $data = $this->validateLine($request);
        app(AuditTrail::class)->created(fn () => IfrsLine::create($data + ['creator_id' => Auth::id(), 'created_by' => creatorId()]));

        return back()->with('success', __('Statement line added.'));
    }

    public function updateLine(Request $request, IfrsLine $line)
    {
        $this->authorizeManage(true);
        $this->own($line);
        $data = $this->validateLine($request, $line);
        if ($data['statement'] !== $line->statement && $line->mappings()->exists()) {
            throw ValidationException::withMessages(['statement' => __('This line has accounts. Remove them before moving the line to the other statement.')]);
        }
        app(AuditTrail::class)->record($line, 'changed', fn () => $line->update($data));

        return back()->with('success', __('Statement line saved.'));
    }

    public function destroyLine(IfrsLine $line)
    {
        $this->authorizeManage(true);
        $this->own($line);
        if ($line->mappings()->exists()) {
            throw ValidationException::withMessages(['line' => __('This line has accounts. Move or remove them first.')]);
        }
        app(AuditTrail::class)->affecting([$line], fn () => $line->delete());

        return back()->with('success', __('Statement line deleted.'));
    }

    public function starter(IfrsMapping $mapping)
    {
        $this->authorizeManage(true);
        $added = $mapping->addStarterLines(creatorId());

        return back()->with('success', __(':count starter lines added. No accounts were mapped.', ['count' => $added]));
    }

    public function map(Request $request, IfrsMapping $mapping)
    {
        $this->authorizeManage(true);
        $data = $request->validate(['account_id' => 'required|integer', 'ifrs_line_id' => 'nullable|integer']);
        $mapping->map(creatorId(), (int) $data['account_id'], isset($data['ifrs_line_id']) ? (int) $data['ifrs_line_id'] : null);

        return back()->with('success', __('Mapping saved.'));
    }

    /** D4d: adds a default mapping rule. */
    public function storeRule(Request $request, IfrsMapping $mapping)
    {
        $this->authorizeManage(true);
        $data = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(IfrsMappingRule::CATEGORIES))],
            'code_prefix' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'ifrs_line_id' => 'required|integer',
            'priority' => 'nullable|integer|min:1|max:100000',
        ]);
        $mapping->storeRule(creatorId(), $data);

        return back()->with('success', __('Rule added. Accounts with a manual mapping are not affected.'));
    }

    public function destroyRule(IfrsMappingRule $rule)
    {
        $this->authorizeManage(true);
        abort_unless((int) $rule->created_by === (int) creatorId(), 404);
        app(AuditTrail::class)->affecting([$rule], fn () => $rule->delete());

        return back()->with('success', __('Rule deleted.'));
    }

    private function validateLine(Request $request, ?IfrsLine $line = null): array
    {
        $data = $request->validate([
            'statement' => ['required', Rule::in(array_keys(IfrsLine::STATEMENTS))],
            'section' => 'required|string|max:100',
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('ifrs_lines', 'code')->where('created_by', creatorId())->ignore($line?->id)],
            'name' => 'required|string|max:191',
            'presentation' => ['required', Rule::in(array_keys(IfrsLine::PRESENTATIONS))],
            'sort_order' => 'nullable|integer|min:0|max:100000',
        ]);
        $data['code'] = strtoupper($data['code']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    private function own(IfrsLine $line): void
    {
        abort_unless((int) $line->created_by === (int) creatorId(), 404);
    }

    /** Changes also need the switch on, so nothing is edited by accident while the feature is off. */
    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-ifrs-mapping'), 403);
        if ($change && !IfrsMapping::enabled()) {
            abort(403, __('IFRS mapping is switched off for this company.'));
        }
    }
}
