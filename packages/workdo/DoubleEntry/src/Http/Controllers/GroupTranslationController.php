<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\GroupReporting;
use Workdo\DoubleEntry\Services\GroupTranslation;

/**
 * Finance phase 2 E2b (PROVISIONAL, Shakir #8 part 1): the translation switch and CTA account, account maps,
 * and (later stages) rates, openings and closes. Entering needs manage-group-reporting; approving needs
 * approve-group-translation. Every action rechecks the server lock, the switches and member access.
 */
class GroupTranslationController extends Controller
{
    public function __construct(private GroupTranslation $translation)
    {
    }

    /** Permission and table checks; with $needOn the translation must be switched on (lock, group reporting, key). */
    private function authorize(string $permission = 'manage-group-reporting', bool $needOn = true): int
    {
        abort_unless(Auth::user()->can($permission), 403);
        abort_unless(GroupTranslation::ready(), 404);
        $home = (int) creatorId();
        if (!GroupReporting::enabled($home)) {
            throw ValidationException::withMessages(['enabled' => __('Group reporting is switched off. Switch it on first.')]);
        }
        if ($needOn && !GroupTranslation::on($home)) {
            throw ValidationException::withMessages(['enabled' => __('Group translation is switched off. Switch it on first.')]);
        }

        return $home;
    }

    /** Switch translation on or off and choose the CTA (cumulative translation adjustment) account. */
    public function settings(Request $request)
    {
        $home = $this->authorize(needOn: false);
        $data = $request->validate(['enabled' => 'required|boolean', 'cta_account_id' => 'nullable|integer']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $cta = null;
        if (!empty($data['cta_account_id'])) {
            $account = $this->translation->accounts($home)[(int) $data['cta_account_id']] ?? null;
            if (!$account || $account['category'] !== 'equity' || $account['parent']) {
                throw ValidationException::withMessages(['cta_account_id' => __('The translation adjustment account must be an equity account of this company (not a parent account).')]);
            }
            $cta = (string) $account['id'];
        }
        DB::transaction(function () use ($home, $data, $cta) {
            $old = [company_setting(GroupTranslation::KEY, $home), company_setting(GroupTranslation::CTA_ACCOUNT, $home)];
            setSetting(GroupTranslation::KEY, $data['enabled'] ? 'on' : 'off', $home);
            setSetting(GroupTranslation::CTA_ACCOUNT, $cta ?? '', $home);
            \Illuminate\Support\Facades\Cache::forget('company_settings_'.$home);
            if ($old !== [$data['enabled'] ? 'on' : 'off', $cta ?? '']) {
                app(AuditTrail::class)->summary('setting', $home, 0, 'Group translation', 'changed',
                    [GroupTranslation::KEY => $data['enabled'] ? 'on' : 'off', GroupTranslation::CTA_ACCOUNT => $cta]);
            }
        });

        return back()->with('success', __('Group translation settings saved.'));
    }

    public function maps(Request $request, int $member)
    {
        $home = $this->authorize();
        $name = $this->translation->member($home, $member);
        $asOf = $request->validate(['as_of' => 'nullable|date'])['as_of'] ?? now()->toDateString();

        return Inertia::render('DoubleEntry/GroupReporting/Maps', [
            'member' => ['id' => $member, 'name' => $name, 'currency' => GroupReporting::currency($member)],
            'homeCurrency' => GroupReporting::currency($home),
            'asOf' => $asOf,
            'mapping' => $this->translation->mapping($home, $member, $asOf),
        ]);
    }

    public function saveMap(Request $request, int $member)
    {
        $home = $this->authorize();
        $data = $request->validate(['member_account_id' => 'required|integer', 'group_account_id' => 'nullable|integer']);
        $this->translation->setMap($home, $member, (int) $data['member_account_id'], isset($data['group_account_id']) ? (int) $data['group_account_id'] : null);

        return back()->with('success', __('Account map saved. Nothing is posted.'));
    }

    /** Rates and opening translation of one member. */
    public function setup(Request $request, int $member)
    {
        $home = $this->authorize();
        $name = $this->translation->member($home, $member);
        $q = $request->validate(['start' => 'nullable|date', 'from' => 'nullable|date|required_with:to', 'to' => 'nullable|date|required_with:from|after_or_equal:from']);
        $start = $q['start'] ?? null;

        return Inertia::render('DoubleEntry/GroupReporting/Translation', [
            'member' => ['id' => $member, 'name' => $name, 'currency' => GroupReporting::currency($member)],
            'homeCurrency' => GroupReporting::currency($home),
            'canApprove' => Auth::user()->can('approve-group-translation'),
            'userId' => Auth::id(),
        ] + $this->translation->setup($home, $member, $start, $q['from'] ?? null, $q['to'] ?? null));
    }

    public function storeRate(Request $request, int $member)
    {
        $home = $this->authorize();
        $data = $request->validate([
            'rate_type' => 'required|in:'.implode(',', GroupTranslation::RATE_TYPES), 'date_from' => 'required|date', 'date_to' => 'nullable|date',
            'rate' => 'required|numeric|gt:0|max:9999999999', 'source' => 'required|string|min:3|max:255',
        ]);
        $this->translation->enterRate($home, $member, $data['rate_type'], $data['date_from'], $data['date_to'] ?? null, (float) $data['rate'], $data['source']);

        return back()->with('success', __('Rate saved as a draft. Another user must approve it.'));
    }

    public function approveRate(int $member, int $rate)
    {
        $home = $this->authorize('approve-group-translation');
        $this->translation->approveRate($home, $member, $rate);

        return back()->with('success', __('Rate approved.'));
    }

    public function discardRate(int $member, int $rate)
    {
        $home = $this->authorize();
        $this->translation->discardRate($home, $member, $rate);

        return back()->with('success', __('Draft rate discarded.'));
    }

    public function storeOpening(Request $request, int $member)
    {
        $home = $this->authorize();
        $data = $request->validate([
            'start_date' => 'required|date', 'opening_cta' => 'required|numeric|min:-9999999999|max:9999999999', 'source' => 'required|string|min:3|max:500',
            'lines' => 'present|array', 'lines.*' => 'required|numeric|min:-9999999999|max:9999999999',
        ]);
        $this->translation->enterOpening($home, $member, $data['start_date'], $data['lines'], (float) $data['opening_cta'], $data['source']);

        return back()->with('success', __('Opening saved as a draft. Another user must approve it.'));
    }

    public function prepareClose(Request $request, int $member)
    {
        $home = $this->authorize();
        $data = $request->validate(['period_from' => 'required|date', 'period_to' => 'required|date|after_or_equal:period_from']);
        $this->translation->prepareClose($home, $member, $data['period_from'], $data['period_to']);

        return back()->with('success', __('Close prepared as a draft. Another user must approve it. Nothing is posted.'));
    }

    public function approveClose(int $member, int $close)
    {
        $home = $this->authorize('approve-group-translation');
        $this->translation->approveClose($home, $member, $close);

        return back()->with('success', __('Close approved.'));
    }

    public function approveOpening(int $member, int $opening)
    {
        $home = $this->authorize('approve-group-translation');
        $this->translation->approveOpening($home, $member, $opening);

        return back()->with('success', __('Opening approved.'));
    }
}
