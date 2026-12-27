<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\DoubleEntry\Models\GroupReportingGrant;
use Workdo\DoubleEntry\Services\GroupReporting;

/**
 * Shakir Step 5 stage S10 (PROVISIONAL): switch, company selection and sharing grants of the read-only group
 * report. There is no action that eliminates, consolidates or posts anything.
 */
class GroupReportingController extends Controller
{
    public function __construct(private GroupReporting $group)
    {
    }

    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-group-reporting'), 403);
        if ($change && !GroupReporting::enabled()) {
            throw ValidationException::withMessages(['enabled' => __('Group reporting is switched off. Switch it on first.')]);
        }
    }

    private function authorizeShare(): void
    {
        abort_unless(Auth::user()->can('manage-group-reporting') && Auth::user()->can('share-group-reporting-figures'), 403);
    }

    public function index()
    {
        $this->authorizeManage();
        $home = creatorId();
        $selected = GroupReporting::selection($home);
        $available = $this->group->available($home);
        $grants = GroupReportingGrant::where('created_by', $home)->orderByDesc('id')->get();
        $names = User::whereIn('id', $grants->pluck('grantee_company_id'))->pluck('name', 'id');

        return Inertia::render('DoubleEntry/GroupReporting/Index', [
            'enabled' => GroupReporting::enabled($home),
            'homeCurrency' => GroupReporting::currency($home),
            'companies' => collect($available)->map(fn ($name, $id) => [
                'id' => (int) $id, 'name' => $name, 'currency' => GroupReporting::currency((int) $id), 'own' => (int) $id === $home, 'selected' => in_array((int) $id, $selected, true),
            ])->values(),
            'droppedSelection' => count(array_diff($selected, array_keys($available))),
            'canShare' => Auth::user()->can('share-group-reporting-figures'),
            'grants' => $grants->map(fn ($g) => [
                'id' => $g->id, 'company' => (string) ($names[$g->grantee_company_id] ?? '#'.$g->grantee_company_id), 'notes' => $g->notes,
                'granted_at' => $g->created_at?->format('Y-m-d'), 'revoked_at' => $g->revoked_at?->format('Y-m-d'),
            ]),
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = GroupReporting::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(GroupReporting::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Group reporting', 'changed', [GroupReporting::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('Group reporting is switched on.') : __('Group reporting is switched off.'));
    }

    /** Save the explicitly selected companies. Only this company and companies that share with it can be chosen. */
    public function saveSelection(Request $request)
    {
        $this->authorizeManage(true);
        $home = creatorId();
        $data = $request->validate(['companies' => 'present|array', 'companies.*' => 'integer|distinct']);
        $available = $this->group->available($home);
        $ids = array_values(array_map('intval', $data['companies']));
        if (array_diff($ids, array_map('intval', array_keys($available)))) {
            throw ValidationException::withMessages(['companies' => __('Only this company and companies that share their figures with it can be selected.')]);
        }
        $old = GroupReporting::selection($home);
        if ($old !== $ids) {
            DB::transaction(function () use ($home, $ids) {
                setSetting(GroupReporting::SELECTION, json_encode($ids), $home);
                app(AuditTrail::class)->summary('setting', $home, 0, 'Group reporting companies', 'changed', [GroupReporting::SELECTION => implode(', ', $ids) ?: '-']);
            });
        }

        return back()->with('success', __('Companies saved. Nothing is posted.'));
    }

    /**
     * Allow another company to include this company's figures in its group report. The recipient must match both
     * its log-in email and its company name, so a typing mistake cannot share the figures with the wrong company.
     * Every miss (unknown email, wrong name, this company, a person rather than a company, a disabled company)
     * gives the same message, so the form cannot be used to find out which emails exist. The route is rate limited.
     */
    public function storeGrant(Request $request)
    {
        $this->authorizeShare();
        $this->authorizeManage(true);
        $home = creatorId();
        $data = $request->validate([
            'email' => 'required|email|max:191',
            'company_name' => 'required|string|max:191',
            'notes' => 'nullable|string|max:500',
        ]);
        $grantee = User::where('type', 'company')->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($data['email']))])->first();
        $matches = $grantee
            && (int) $grantee->id !== $home
            && !(int) $grantee->is_disable
            && mb_strtolower(trim((string) $grantee->name)) === mb_strtolower(trim($data['company_name']));
        if (!$matches) {
            throw ValidationException::withMessages(['email' => __('No other active company matches this email and company name.')]);
        }
        if (GroupReportingGrant::active()->where('created_by', $home)->where('grantee_company_id', $grantee->id)->exists()) {
            throw ValidationException::withMessages(['email' => __('This company already has access to our figures.')]);
        }
        app(AuditTrail::class)->created(fn () => GroupReportingGrant::create([
            'grantee_company_id' => $grantee->id, 'notes' => $data['notes'] ?? null, 'creator_id' => Auth::id(), 'created_by' => $home,
        ]));

        return back()->with('success', __('Access granted. :company can now include our figures in its group report.', ['company' => $grantee->name]));
    }

    /** Stop sharing. Allowed while the switch is off too, because it only removes access. */
    public function revokeGrant(GroupReportingGrant $grant)
    {
        $this->authorizeShare();
        abort_unless((int) $grant->created_by === (int) creatorId(), 404);
        if ($grant->revoked_at) {
            return back();
        }
        app(AuditTrail::class)->record($grant, 'changed', fn () => $grant->update(['revoked_at' => now()]));

        return back()->with('success', __('Access revoked. Our figures are no longer in that company\'s group report.'));
    }
}
