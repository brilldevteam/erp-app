<?php

namespace Workdo\DoubleEntry\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Services\FinanceReports\DrillDown;

/**
 * Finance phase 2 E2c-3 (PROVISIONAL): consolidated statements, read-only.
 *
 * Columns: the home company (own books, already in the group currency), each member translated and mapped by E2b,
 * posted group adjustments (E2c ledger, never in any company's books) and the total. Nothing is posted.
 * A member whose translation is Partial is left out of the total and the statement is Partial.
 */
class GroupStatements
{
    private const PROFIT_EARLIER = 'profit_earlier';
    private const PROFIT_PERIOD = 'profit_period';
    private const CTA = 'cta';
    private const OTHER = 'other';

    public function __construct(private GroupTranslation $translation, private GroupConsolidation $consolidation)
    {
    }

    /**
     * Figures of one period: [columns => [key => meta], cells => [rowKey => [colKey => signed debit+ amount]], reasons, notes, title, status].
     * $kind is 'position' (balances as of $to) or 'income' (movement $from..$to).
     */
    public function build(int $home, string $kind, string $from, string $to): array
    {
        $homeAccounts = $this->translation->accounts($home);
        $cells = [];
        $reasons = [];
        $notes = [];
        $columns = ['home' => ['label' => (string) (DB::table('users')->where('id', $home)->value('name') ?? __('Home company')), 'type' => 'home', 'included' => true]];
        $put = function (string|int $row, string $col, float $amount) use (&$cells) {
            if (abs($amount) >= 0.000001) {
                $cells[$row][$col] = ($cells[$row][$col] ?? 0) + $amount;
            }
        };
        $isPl = fn (?string $cat) => in_array($cat, ['revenue', 'expenses'], true);

        // Home company: posted journals only.
        $period = $this->translation->balances($home, $to, $from, true);
        if ($kind === 'income') {
            foreach ($period as $id => $net) {
                if ($isPl($homeAccounts[$id]['category'] ?? null)) {
                    $put($id, 'home', $net);
                }
            }
        } else {
            $closing = $this->translation->balances($home, $to);
            $plPeriod = 0.0;
            $plAll = 0.0;
            foreach ($closing as $id => $net) {
                $cat = $homeAccounts[$id]['category'] ?? null;
                if ($isPl($cat)) {
                    $plAll += $net;
                    $plPeriod += $period[$id] ?? 0;
                } elseif (isset($homeAccounts[$id]) && $cat !== null) {
                    $put($id, 'home', $net);
                } else {
                    $put(self::OTHER, 'home', $net);
                }
            }
            $put(self::PROFIT_PERIOD, 'home', $plPeriod);
            $put(self::PROFIT_EARLIER, 'home', $plAll - $plPeriod);
            if (abs($cells[self::OTHER]['home'] ?? 0) >= 0.005) {
                $reasons[] = __('The home company has journal lines on accounts outside its chart or without a category.');
            }
        }
        $chartOpening = round(array_sum(array_column($homeAccounts, 'chart_opening')), 2);
        if (abs($chartOpening) >= 0.01) {
            $reasons[] = __('The home company has chart of accounts opening balances of :amount that are not in journals and are not included.', ['amount' => $chartOpening]);
        }

        // Members, translated and mapped.
        $ctaAccount = (int) company_setting(GroupTranslation::CTA_ACCOUNT, $home) ?: null;
        $included = [];
        $closed = 0;
        foreach ($this->translation->members($home) as $member => $name) {
            $member = (int) $member;
            $col = 'm'.$member;
            $t = $this->translation->translate($home, $member, $from, $to);
            $columns[$col] = ['label' => $name, 'type' => 'member', 'member' => $member, 'included' => $t['complete']];
            if (!$t['complete']) {
                $reasons[] = __(':company is left out: its translation is Partial (:why)', ['company' => $name, 'why' => implode(' ', $t['reasons'])]);
                continue;
            }
            $included[] = $member;
            $close = DB::table('group_translation_closes')->where('created_by', $home)->where('member_company_id', $member)->where('period_to', $to)->where('active', true)->first();
            if ($close && ($stale = $this->translation->staleReasons($home, $close))) {
                $reasons[] = __('Restated: the approved close of :company for :date no longer matches its books (:why)', ['company' => $name, 'date' => $to, 'why' => implode(' ', $stale)]);
            } elseif ($close) {
                $closed++;
            }
            foreach ($t['rows'] as $r) {
                $g = $r['group'];
                if ($g === null) {
                    continue;
                }
                if ($isPl($r['category'])) {
                    // Income statement: on the income account. Balance sheet: on the profit line of equity.
                    $put($kind === 'income' ? $r['group_account_id'] : self::PROFIT_PERIOD, $col, $g);
                    continue;
                }
                if ($kind === 'income') {
                    continue;
                }
                if ($r['account_id'] === GroupTranslation::UNCLOSED || $r['category'] === 'bridge') {
                    $put(self::PROFIT_EARLIER, $col, $g);
                } else {
                    $put($r['group_account_id'], $col, $g);
                }
            }
            if ($kind === 'position') {
                $cta = round((float) $t['closing_cta'] + (float) $t['rounding'], 2);
                $put($ctaAccount ?? self::CTA, $col, $cta);
                if (!$ctaAccount && abs($cta) >= 0.005) {
                    $reasons[] = __('No translation adjustment (CTA) account is set, so the CTA of :company is on a line of its own.', ['company' => $name]);
                }
            }
        }

        // Posted group adjustments; any adjustment naming a member that is not included is left out whole, so the column stays balanced.
        $columns['adj'] = ['label' => __('Group adjustments'), 'type' => 'adjustments', 'included' => true];
        $lines = $this->consolidation->effectiveLines($home, $from, $to);
        $blocked = [];
        foreach ($lines as $l) {
            if ($l['member_company_id'] !== null && !in_array($l['member_company_id'], $included, true)) {
                $blocked[$l['adjustment_id']] = true;
            }
        }
        foreach ($lines as $l) {
            if (isset($blocked[$l['adjustment_id']])) {
                continue;
            }
            if ($kind === 'income') {
                if (!$l['earlier_pl'] && $isPl($l['category'])) {
                    $put($l['group_account_id'], 'adj', $l['net']);
                }
                continue;
            }
            if ($l['earlier_pl']) {
                $put(self::PROFIT_EARLIER, 'adj', $l['net']);
            } elseif ($isPl($l['category'])) {
                $put(self::PROFIT_PERIOD, 'adj', $l['net']);
            } else {
                $put($l['group_account_id'], 'adj', $l['net']);
            }
        }
        if ($blocked) {
            $reasons[] = trans_choice(':count group adjustment is left out because it names a company that is not included.|:count group adjustments are left out because they name a company that is not included.', count($blocked), ['count' => count($blocked)]);
        }
        $drafts = DB::table('group_adjustments')->where('created_by', $home)->where('status', 'draft')->where('period_to', '<=', $to)->where('period_to', '>=', $from)->count();
        if ($drafts > 0) {
            $notes[] = trans_choice(':count draft adjustment is waiting for approval and is not included.|:count draft adjustments are waiting for approval and are not included.', $drafts, ['count' => $drafts]);
        }

        $reasons = array_merge($reasons, $this->eliminationReasons($home, $included, $from, $to));

        // Title: "Consolidated" only when every included member has a confirmed 100% ownership effective by the period start.
        $owned = $included !== [] && collect($included)->every(fn ($m) => ($o = $this->consolidation->ownershipOn($home, $m, $from)) && (float) $o->percent === GroupConsolidation::SUPPORTED_PERCENT)
            && count($included) === count($this->translation->members($home));
        $title = $owned ? __('Consolidated') : __('Pro-forma combined statement');
        if (!$owned) {
            $notes[] = __('Not every company has a confirmed 100% ownership from :date, so this is a pro-forma combined statement, not a consolidated one.', ['date' => $from]);
        }
        $status = $included !== [] && $closed === count($included) ? __('Closed') : __('Draft: not closed');

        return ['columns' => $columns, 'cells' => $cells, 'reasons' => array_values(array_unique($reasons)), 'notes' => $notes, 'title' => $title,
            'status' => $status, 'home_accounts' => $homeAccounts, 'cta_account' => $ctaAccount];
    }

    /** Intercompany items not fully eliminated for the period. */
    private function eliminationReasons(int $home, array $included, string $from, string $to): array
    {
        $reasons = [];
        $groupCurrency = GroupReporting::currency($home);
        foreach ($included as $member) {
            $name = $this->translation->members($home)[$member] ?? '#'.$member;
            $links = DB::table('intercompany_document_links')->where('created_by', $home)->where('member_company_id', $member)->where('status', 'confirmed')->where('active', true)->exists();
            if (!$links) {
                continue;
            }
            if (GroupReporting::currency($member) !== $groupCurrency) {
                $reasons[] = __('Intercompany items with :company are not eliminated: it is not in the group currency.', ['company' => $name]);
                continue;
            }
            foreach (['elimination_balance' => __('balances'), 'elimination_trade' => __('trade')] as $kindKey => $label) {
                $p = $this->consolidation->buildProposal($home, $member, $kindKey, $from, $to);
                $posted = DB::table('group_adjustments')->where('created_by', $home)->where('member_company_id', $member)->where('kind', $kindKey)
                    ->where('period_to', $to)->where('status', 'posted')->exists();
                if ($p['eliminated'] >= 0.005 && !$posted) {
                    $reasons[] = __('Intercompany :what with :company of :amount are not eliminated yet.', ['what' => $label, 'company' => $name, 'amount' => number_format($p['eliminated'], 2)]);
                }
                if (abs((float) $p['difference']) >= 0.005) {
                    $reasons[] = __('Intercompany :what with :company differ by :amount; the difference is not eliminated.', ['what' => $label, 'company' => $name, 'amount' => number_format((float) $p['difference'], 2)]);
                }
                if (!empty($p['flags']['unrealised_stock_profit'])) {
                    $reasons[] = __(':company bought stock from the group; any profit still in that stock is not removed.', ['company' => $name]);
                }
            }
            $stale = DB::table('group_adjustments')->where('created_by', $home)->where('member_company_id', $member)->where('status', 'draft')->where('active', true)->get()
                ->filter(fn ($row) => !$this->consolidation->checkProposal($home, $row))->count();
            if ($stale > 0) {
                $reasons[] = __('An elimination draft for :company is stale: its source documents changed.', ['company' => $name]);
            }
        }

        return $reasons;
    }

    /** Finance report: Consolidated Statement of Financial Position (Provisional). */
    public function position(array $filters): array
    {
        return $this->report('position', $filters);
    }

    /** Finance report: Consolidated Income Statement (Provisional). */
    public function income(array $filters): array
    {
        return $this->report('income', $filters);
    }

    private function report(string $kind, array $filters): array
    {
        $home = (int) creatorId();
        $from = (string) $filters['from_date'];
        $to = (string) $filters['to_date'];
        $base = [
            __('Provisional (Shakir #8): read-only. Nothing is posted and no company\'s books change.'),
            __('100% ownership is assumed: no non-controlling interest, no goodwill and no equity method.'),
            __('Only documents linked between the home company and a member are eliminated. Trade between two members is not detected.'),
        ];
        if (!GroupConsolidation::ready() || !GroupConsolidation::on($home)) {
            return ['columns' => [['key' => 'account', 'label' => __('Account'), 'type' => 'text']], 'rows' => [], 'summary' => [], 'notes' => [__('Group consolidation is switched off for this company.')]];
        }
        if (!Auth::user()?->can('manage-group-reporting')) {
            return ['columns' => [['key' => 'account', 'label' => __('Account'), 'type' => 'text']], 'rows' => [], 'summary' => [], 'notes' => [__('You do not have the right to see the group report.')]];
        }

        $now = $this->build($home, $kind, $from, $to);
        [$priorFrom, $priorTo] = $this->priorPeriod($from, $to);
        $prior = $this->build($home, $kind, $priorFrom, $priorTo);

        $columns = [['key' => 'account', 'label' => __('Account'), 'type' => 'text']];
        foreach ($now['columns'] as $key => $c) {
            $columns[] = ['key' => $key, 'label' => $c['label'].($c['included'] ? '' : ' ('.__('left out').')'), 'type' => 'money'];
        }
        $columns[] = ['key' => 'total', 'label' => __('Total'), 'type' => 'money'];
        $columns[] = ['key' => 'prior', 'label' => __('Prior period total (:from to :to)', ['from' => $priorFrom, 'to' => $priorTo]), 'type' => 'money'];

        $sections = $kind === 'position'
            ? [['assets', __('Assets'), 1], ['liabilities', __('Liabilities'), -1], ['equity', __('Equity'), -1]]
            : [['revenue', __('Income'), -1], ['expenses', __('Expenses'), 1]];
        $rows = [];
        $totals = [];
        foreach ($sections as [$cat, $label, $sign]) {
            $rows[] = ['account' => $label, '_style' => 'section'];
            $keys = array_keys(array_filter($now['home_accounts'], fn ($a) => $a['category'] === $cat));
            $keys = array_values(array_unique(array_merge($keys, array_filter(array_keys($now['cells'] + $prior['cells']), fn ($k) => is_int($k) && ($now['home_accounts'][$k]['category'] ?? null) === $cat))));
            if ($cat === 'equity') {
                $keys = array_merge($keys, [self::PROFIT_EARLIER, self::PROFIT_PERIOD, self::CTA]);
            }
            $sub = [];
            foreach ($keys as $key) {
                $row = $this->line($key, $now, $prior, $sign, $from, $to, $kind);
                if ($row === null) {
                    continue;
                }
                $rows[] = $row;
                foreach ($row as $col => $v) {
                    if (is_float($v) || is_int($v)) {
                        $sub[$col] = ($sub[$col] ?? 0) + $v;
                    }
                }
            }
            $rows[] = ['account' => __('Total :section', ['section' => mb_strtolower($label)])] + $this->rounded($sub) + ['_style' => 'subtotal'];
            $totals[$cat] = $sub;
        }

        if (abs($now['cells'][self::OTHER]['home'] ?? 0) >= 0.005) {
            $rows[] = $this->line(self::OTHER, $now, $prior, 1, $from, $to, $kind) + ['_style' => 'warning'];
        }

        $cols = array_merge(array_keys($now['columns']), ['total', 'prior']);
        if ($kind === 'position') {
            $le = [];
            foreach ($cols as $c) {
                $le[$c] = ($totals['liabilities'][$c] ?? 0) + ($totals['equity'][$c] ?? 0);
            }
            $rows[] = ['account' => __('Total liabilities and equity')] + $this->rounded($le) + ['_style' => 'total'];
            $gap = [];
            foreach ($cols as $c) {
                $gap[$c] = ($totals['assets'][$c] ?? 0) - $le[$c];
            }
            $rows[] = ['account' => __('Check: assets minus liabilities and equity (0 when it balances)')] + $this->rounded($gap) + ['_style' => 'total'];
        } else {
            $profit = [];
            foreach ($cols as $c) {
                $profit[$c] = ($totals['revenue'][$c] ?? 0) - ($totals['expenses'][$c] ?? 0);
            }
            $rows[] = ['account' => __('Profit for the period')] + $this->rounded($profit) + ['_style' => 'total'];
            $equityProfit = $this->build($home, 'position', $from, $to)['cells'][self::PROFIT_PERIOD] ?? [];
            $inEquity = -array_sum(array_map(fn ($c) => ($now['columns'][$c]['included'] ?? false) ? ($equityProfit[$c] ?? 0) : 0, array_keys($equityProfit)));
            $rows[] = ['account' => __('Check: profit for the period minus profit in equity (0 when it agrees)'), 'total' => round(($profit['total'] ?? 0) - $inEquity, 2), '_style' => 'total'];
        }

        foreach ($now['reasons'] as $why) {
            $rows[] = ['account' => __('Partial: :why', ['why' => $why]), '_style' => 'warning'];
        }
        foreach ($prior['reasons'] as $why) {
            $rows[] = ['account' => __('Prior period Partial: :why', ['why' => $why]), '_style' => 'warning'];
        }
        $partial = $now['reasons'] !== [];

        return [
            'columns' => $columns, 'rows' => $rows,
            'notes' => array_merge([$now['title'].' - '.$now['status'].($partial ? ' - '.__('Partial') : '')], $now['notes'], $base),
            'summary' => [
                ['label' => __('Statement'), 'value' => $now['title'], 'type' => 'text'],
                ['label' => __('Close status'), 'value' => $now['status'], 'type' => 'text', 'warning' => $now['status'] !== __('Closed')],
                ['label' => __('Reasons it is Partial'), 'value' => count($now['reasons']), 'type' => 'number', 'warning' => $partial],
            ],
        ];
    }

    /** One statement line, or null when it is zero in every column. Amounts are shown with the section's sign. */
    private function line(string|int $key, array $now, array $prior, int $sign, string $from, string $to, string $kind): ?array
    {
        $cells = $now['cells'][$key] ?? [];
        $priorTotal = 0.0;
        foreach ($prior['cells'][$key] ?? [] as $col => $v) {
            if ($prior['columns'][$col]['included'] ?? false) {
                $priorTotal += $v;
            }
        }
        if (array_sum(array_map('abs', $cells)) < 0.005 && abs($priorTotal) < 0.005) {
            return null;
        }
        $a = is_int($key) ? ($now['home_accounts'][$key] ?? null) : null;
        $label = match (true) {
            $key === self::PROFIT_EARLIER => __('Profit of earlier periods not yet moved to retained earnings'),
            $key === self::PROFIT_PERIOD => __('Profit for the period'),
            $key === self::CTA => __('Translation adjustment (CTA), no account set'),
            $key === self::OTHER => __('Lines on accounts outside the chart or without a category'),
            $a !== null => trim($a['code'].' '.$a['name']),
            default => __('Account #:id', ['id' => $key]),
        };
        $row = ['account' => $label];
        $total = 0.0;
        $links = [];
        $drill = [];
        foreach ($now['columns'] as $col => $c) {
            if (!$c['included']) {
                $row[$col] = null;
                continue;
            }
            $v = isset($cells[$col]) ? round($sign * $cells[$col], 2) : 0.0;
            $row[$col] = $v;
            $total += $v;
            if (abs($v) < 0.005) {
                continue;
            }
            if ($c['type'] === 'home' && is_int($key)) {
                $drill[$col] = DrillDown::ledger([$key], $kind === 'income' ? $from : null, $to, $sign);
            } elseif ($c['type'] === 'member') {
                $links[$col] = route('double-entry.group-reporting.translation.setup', ['member' => $c['member'], 'from' => $from, 'to' => $to]);
            } elseif ($c['type'] === 'adjustments') {
                $links[$col] = route('double-entry.group-reporting.consolidation');
            }
        }
        $row['total'] = round($total, 2);
        $row['prior'] = round($sign * $priorTotal, 2);
        if ($key === self::CTA || $key === self::OTHER) {
            $row['_style'] = 'warning';
        }
        if ($links) {
            $row['_link'] = $links;
        }
        if ($drill) {
            $row['_drill'] = $drill;
        }

        return $row;
    }

    private function rounded(array $values): array
    {
        return array_map(fn ($v) => round($v, 2), $values);
    }

    /** The period just before: same length, ending the day before $from. */
    public function priorPeriod(string $from, string $to): array
    {
        $f = Carbon::parse($from);
        $t = Carbon::parse($to);
        if ($f->isSameDay($f->copy()->startOfMonth()) && $t->isSameDay($t->copy()->endOfMonth())) {
            $months = $f->diffInMonths($t->copy()->addDay());
            $pf = $f->copy()->subMonthsNoOverflow((int) round($months));

            return [$pf->toDateString(), $f->copy()->subDay()->toDateString()];
        }
        $days = (int) $f->diffInDays($t) + 1;

        return [$f->copy()->subDays($days)->toDateString(), $f->copy()->subDay()->toDateString()];
    }
}
