<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;
use Workdo\DoubleEntry\Services\FinanceReports\PartyNames;
use Workdo\DoubleEntry\Services\FinanceReports\SourceDocuments;

/**
 * Shakir Step 5 stage S12 (PROVISIONAL): cash-flow forecast from the due dates of open receivables and payables.
 * Read-only: no document, journal or balance changes. It is not a cash balance: bank balances, unbilled costs,
 * payroll, taxes and drafts are not in it. Items without a due date or with an uncertain company-currency value
 * are listed apart and are never added as zero.
 *
 * Finance phase 2 D3c adds, as separate estimates (plan section 9.1, rule 6):
 * - the starting cash: GL balance of the cash and bank accounts at the end of the day before the as-of date, so
 *   activity on the first forecast day is not counted twice;
 * - recurring invoices and bills (RecurringInvoiceBill, when switched on for the company): drafts already generated
 *   and still draft, and cycles not yet generated, each by its due date, for 12 months. A posted copy is an open
 *   item and is not counted again;
 * - manual assumptions entered on the Cash Forecast page, labelled as estimates.
 * The projected cash adds only known, dated, not-overdue amounts; it is an estimate, never a guarantee.
 */
class CashFlowForecast
{
    public const ENABLED = 'cash_forecast_enabled';

    /** Time buckets after the as-of date. Overdue, no due date and unknown value are kept apart. */
    public const BUCKETS = ['overdue', 'd7', 'd30', 'd60', 'd90', 'later', 'no_date', 'unknown'];

    public function __construct(private SourceDocuments $sources, private PartyNames $parties, private LedgerHelper $ledger)
    {
    }

    /** GL balance of the cash and bank accounts at the end of the day before $asOf. */
    public function startingCash(string $asOf): float
    {
        $day = CarbonImmutable::parse($asOf)->subDay()->toDateString();
        $balances = $this->ledger->balancesAsOf($day);
        $total = 0.0;
        foreach ($this->ledger->accounts() as $id => $account) {
            if ($account['is_cash']) {
                $total += (float) ($balances[$id] ?? 0);
            }
        }

        return round($total, 2);
    }

    /**
     * Recurring documents (generated drafts and cycles not yet generated, 12 months ahead) and manual assumptions,
     * as estimates. Each: kind, label, due, direction in/out, value (null when the company-currency value is unknown), flags.
     */
    public function estimates(int $company, string $asOf): array
    {
        $home = (string) (company_setting('defaultCurrency', $company) ?: 'QAR');
        $until = CarbonImmutable::parse($asOf)->addYear()->toDateString();
        $result = [];
        $value = function (object $doc) use ($home): array {
            $currency = (string) ($doc->currency_code ?: ($doc->base_currency_code ?: $home));
            $rate = (float) $doc->exchange_rate;
            if ($currency === $home) {
                return [round((float) $doc->total_amount, 2), []];
            }
            if ($rate <= 0 || abs($rate - 1) < 0.0000001) {
                return [null, [__('Saved at rate :rate between :currency and :home: the company-currency value is not reliable.', ['rate' => rtrim(rtrim(number_format($rate, 6, '.', ''), '0'), '.'), 'currency' => $currency, 'home' => $home])]];
            }

            return [round((float) $doc->total_amount * $rate, 2), []];
        };

        if (\Illuminate\Support\Facades\Schema::hasTable('recurring_sales_purchase_invoices') && company_setting('recurring_sales_purchase_invoices', $company) === 'on') {
            $schedules = DB::table('recurring_sales_purchase_invoices')->where('created_by', $company)->get();
            foreach ($schedules as $schedule) {
                $sales = $schedule->invoice_type === 'sales';
                $table = $sales ? 'sales_invoices' : 'purchase_invoices';
                $original = DB::table($table)->where('created_by', $company)->where('id', $schedule->invoice_id)->whereNotIn('status', ['cancelled'])
                    ->first(['id', 'invoice_number', 'invoice_date', 'due_date', 'currency_code', 'base_currency_code', 'exchange_rate', 'total_amount']);
                if (!$original) {
                    continue;
                }
                $direction = $sales ? 'in' : 'out';
                $typeLabel = $sales ? __('Recurring invoice') : __('Recurring bill');
                // Copies already generated and still draft: by their own due date.
                $ids = array_filter(explode(',', (string) $schedule->duplicate_invoices));
                if ($ids) {
                    foreach (DB::table($table)->where('created_by', $company)->whereIn('id', $ids)->where('status', 'draft')
                        ->get(['id', 'invoice_number', 'due_date', 'currency_code', 'base_currency_code', 'exchange_rate', 'total_amount']) as $draft) {
                        [$amount, $flags] = $value($draft);
                        $due = $draft->due_date ? substr((string) $draft->due_date, 0, 10) : null;
                        if ($due !== null && $due > $until) {
                            continue;
                        }
                        $result[] = ['kind' => 'recurring', 'label' => $typeLabel.' '.$draft->invoice_number.' ('.__('draft').')', 'due' => $due, 'direction' => $direction,
                            'value' => $amount, 'flags' => $flags, 'link' => $this->sources->url($sales ? 'sales_invoice' : 'purchase_invoice', (int) $draft->id, (string) $draft->invoice_number)];
                    }
                }
                // Cycles not generated yet, from the next scheduled date.
                if (!$schedule->modify_due_date || (int) $schedule->pending_cycle < 1) {
                    continue;
                }
                [$amount, $flags] = $value($original);
                $left = (int) $schedule->cycles >= 9999 ? PHP_INT_MAX : (int) $schedule->pending_cycle;
                $dueDay = (int) CarbonImmutable::parse($original->due_date ?: $original->invoice_date)->day;
                $due = CarbonImmutable::parse($schedule->modify_due_date);
                for ($i = 0; $i < $left && $due->toDateString() <= $until && $i < 400; $i++) {
                    $result[] = ['kind' => 'recurring', 'label' => $typeLabel.' '.__('from :number', ['number' => $original->invoice_number]), 'due' => $due->toDateString(),
                        'direction' => $direction, 'value' => $amount, 'flags' => $flags, 'link' => $this->sources->url($sales ? 'sales_invoice' : 'purchase_invoice', (int) $original->id, (string) $original->invoice_number)];
                    $due = $this->step($due, $dueDay, (int) $schedule->count, $schedule->day_type);
                }
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('cash_forecast_assumptions')) {
            foreach (DB::table('cash_forecast_assumptions')->where('company_id', $company)->whereBetween('expected_date', [$asOf, $until])->orderBy('expected_date')->get() as $a) {
                $result[] = ['kind' => 'assumption', 'label' => __('Assumption').': '.$a->label, 'due' => substr((string) $a->expected_date, 0, 10), 'direction' => $a->direction === 'in' ? 'in' : 'out',
                    'value' => round((float) $a->amount, 2), 'flags' => [], 'link' => null];
            }
        }
        usort($result, fn ($a, $b) => [$a['due'] ?? '9999-12-31', $a['label']] <=> [$b['due'] ?? '9999-12-31', $b['label']]);

        return $result;
    }

    /** The next recurring date, as RecurringScheduleService steps it: day and week as is, months keep the original day. */
    private function step(CarbonImmutable $date, int $day, int $count, ?string $dayType): CarbonImmutable
    {
        $count = max(1, $count);
        $next = match ($dayType) {
            'day' => $date->addDays($count),
            'week' => $date->addWeeks($count),
            'year' => $date->addYearsNoOverflow($count),
            default => $date->addMonthsNoOverflow($count),
        };

        return in_array($dayType, ['day', 'week'], true) ? $next : $next->setDay(min($day, $next->daysInMonth));
    }

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    public static function bucketLabels(): array
    {
        return [
            'overdue' => __('Overdue (due date passed)'),
            'd7' => __('Due in the next 7 days'),
            'd30' => __('Due in 8 to 30 days'),
            'd60' => __('Due in 31 to 60 days'),
            'd90' => __('Due in 61 to 90 days'),
            'later' => __('Due after 90 days'),
            'no_date' => __('No due date'),
            'unknown' => __('Company-currency value unknown'),
        ];
    }

    /** Open items: unpaid balances of posted sales invoices and bills, and unapplied credit and debit notes. */
    public function items(int $company, string $asOf): array
    {
        $home = (string) (company_setting('defaultCurrency', $company) ?: 'QAR');
        $items = [];
        $sets = [
            ['sales_invoice', 'sales_invoices', 'invoice_number', 'invoice_date', 'due_date', 'customer_id', 'in', 'paid_amount'],
            ['purchase_invoice', 'purchase_invoices', 'invoice_number', 'invoice_date', 'due_date', 'vendor_id', 'out', 'paid_amount'],
            ['credit_note', 'credit_notes', 'credit_note_number', 'credit_note_date', null, 'customer_id', 'in_reduction', 'applied_amount'],
            ['debit_note', 'debit_notes', 'debit_note_number', 'debit_note_date', null, 'vendor_id', 'out_reduction', 'applied_amount'],
        ];
        foreach ($sets as [$type, $table, $number, $dateColumn, $dueColumn, $party, $direction, $settled]) {
            $columns = ['id', "$number as number", "$dateColumn as doc_date", "$party as party_id", 'currency_code', 'base_currency_code', 'exchange_rate', 'total_amount', 'balance_amount', "$settled as settled"];
            if ($dueColumn) {
                $columns[] = "$dueColumn as due_date";
            }
            if ($type === 'purchase_invoice') {
                $columns[] = 'debit_note_applied';
            }
            $rows = DB::table($table)->where('created_by', $company)
                ->whereNotIn('status', ['draft', 'cancelled', 'rejected', 'void'])
                ->whereDate($dateColumn, '<=', $asOf)->where('balance_amount', '>', 0.004)
                ->orderBy($dueColumn ?? $dateColumn)->orderBy('id')->get($columns);
            if (in_array($type, ['sales_invoice', 'purchase_invoice'], true)) {
                // A cancelled invoice is settled by its credit or debit note; any left with a balance is still left out.
                $cancelled = DB::table('invoice_status_histories')->where('document_type', $type)->where('action', 'cancelled')
                    ->whereIn('document_id', $rows->pluck('id'))->pluck('document_id')->flip();
                $rows = $rows->reject(fn ($row) => isset($cancelled[$row->id]))->values();
            }
            if ($rows->isEmpty()) {
                continue;
            }
            $names = in_array($type, ['sales_invoice', 'credit_note'], true) ? $this->parties->customers($rows->pluck('party_id')->all()) : $this->parties->vendors($rows->pluck('party_id')->all());
            foreach ($rows as $row) {
                $flags = [];
                $currency = (string) ($row->currency_code ?: ($row->base_currency_code ?: $home));
                $open = round((float) $row->balance_amount, 2);
                $rate = (float) $row->exchange_rate;
                $value = $open;
                if ($currency !== $home) {
                    if ($rate <= 0 || abs($rate - 1) < 0.0000001) {
                        $value = null;
                        $flags[] = __('Saved at rate :rate between :currency and :home: the company-currency value is not reliable.', ['rate' => rtrim(rtrim(number_format($rate, 6, '.', ''), '0'), '.'), 'currency' => $currency, 'home' => $home]);
                    } else {
                        $value = round($open * $rate, 2);
                    }
                }
                $explained = round((float) $row->total_amount - (float) $row->settled - (float) ($row->debit_note_applied ?? 0), 2);
                if (abs($explained - $open) >= 0.005) {
                    $flags[] = __('The payments and credits recorded do not explain the open balance: check it.');
                }
                $due = $dueColumn && $row->due_date && !str_starts_with((string) $row->due_date, '0000') ? substr((string) $row->due_date, 0, 10) : null;
                if ($dueColumn && $due === null) {
                    $flags[] = __('No due date: not placed in a period.');
                }
                $items[] = [
                    'type' => $type, 'id' => (int) $row->id, 'number' => (string) $row->number, 'party' => $names[$row->party_id] ?? '',
                    'date' => substr((string) $row->doc_date, 0, 10), 'due' => $due, 'direction' => $direction,
                    'currency' => $currency, 'open' => $open, 'rate' => $currency === $home ? null : $rate, 'value' => $value,
                    'flags' => $flags, 'bucket' => $this->bucket($type, $due, $value, $asOf),
                    'days' => $due === null ? null : (int) CarbonImmutable::parse($asOf)->diffInDays(CarbonImmutable::parse($due), false),
                ];
            }
        }

        return $items;
    }

    private function bucket(string $type, ?string $due, ?float $value, string $asOf): string
    {
        if ($value === null) {
            return 'unknown';
        }
        if ($type === 'credit_note' || $type === 'debit_note' || $due === null) {
            return 'no_date';
        }
        $days = (int) CarbonImmutable::parse($asOf)->diffInDays(CarbonImmutable::parse($due), false);

        return match (true) {
            $days < 0 => 'overdue',
            $days <= 7 => 'd7',
            $days <= 30 => 'd30',
            $days <= 60 => 'd60',
            $days <= 90 => 'd90',
            default => 'later',
        };
    }

    public function report(array $filters): array
    {
        $company = creatorId();
        $asOf = (string) ($filters['as_of_date'] ?? now()->toDateString());
        $home = (string) (company_setting('defaultCurrency', $company) ?: 'QAR');
        $columns = [
            ['key' => 'label', 'label' => __('Period or document'), 'type' => 'text'],
            ['key' => 'party', 'label' => __('Customer or vendor'), 'type' => 'text'],
            ['key' => 'due', 'label' => __('Due Date'), 'type' => 'text'],
            ['key' => 'days', 'label' => __('Days from the as-of date'), 'type' => 'text'],
            ['key' => 'open', 'label' => __('Open (document currency)'), 'type' => 'text'],
            ['key' => 'in', 'label' => __('Expected in (:currency)', ['currency' => $home]), 'type' => 'money'],
            ['key' => 'out', 'label' => __('Expected out (:currency)', ['currency' => $home]), 'type' => 'money'],
            ['key' => 'net', 'label' => __('Net (:currency)', ['currency' => $home]), 'type' => 'money'],
            ['key' => 'flags', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        $notes = [
            __('Provisional (Shakir Step 5): the forecast method is waiting for approval by the accounts team. This is NOT a cash balance and NOT a guarantee: it lists open invoices and bills by due date only.'),
            __('Not included: bank and cash balances, draft documents, expenses and costs not yet billed, payroll, taxes, loans, and sales or purchase orders. Customers may pay late or not at all.'),
            __('Each item is its open balance today in its own currency, converted at the rate saved on the document. A foreign-currency item saved at rate 1 or without a rate is shown under "Company-currency value unknown" and is not added.'),
            __('Overdue items, items without a due date, and unapplied credit and debit notes are shown apart and are not in the dated totals.'),
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('The cash-flow forecast is switched off for this company. A user with the right to manage it can switch it on on the Cash Forecast and Report Emails page.')]];
        }
        $labels = self::bucketLabels();
        $totals = array_fill_keys(self::BUCKETS, ['in' => 0.0, 'out' => 0.0, 'count' => 0]);
        $groups = array_fill_keys(self::BUCKETS, []);
        foreach ($this->items($company, $asOf) as $item) {
            $groups[$item['bucket']][] = $item;
        }
        $rows = [];
        foreach (self::BUCKETS as $bucket) {
            if (!$groups[$bucket]) {
                continue;
            }
            $detail = [];
            foreach ($groups[$bucket] as $item) {
                $sign = in_array($item['direction'], ['in', 'out_reduction'], true) ? 'in' : 'out';
                $amount = $item['value'];
                if ($amount !== null) {
                    // An unapplied credit note lowers what customers will pay; an unapplied debit note lowers what we will pay.
                    $signed = in_array($item['direction'], ['in_reduction', 'out_reduction'], true) ? -$amount : $amount;
                    $key = $item['direction'] === 'in' || $item['direction'] === 'in_reduction' ? 'in' : 'out';
                    $totals[$bucket][$key] += $signed;
                }
                $totals[$bucket]['count']++;
                $isIn = $item['direction'] === 'in' || $item['direction'] === 'in_reduction';
                $value = $amount === null ? null : (in_array($item['direction'], ['in_reduction', 'out_reduction'], true) ? -$amount : $amount);
                $detail[] = [
                    'label' => match ($item['type']) {
                        'sales_invoice' => __('Sales Invoice'), 'purchase_invoice' => __('Bill'), 'credit_note' => __('Credit note not applied'), default => __('Debit note not applied'),
                    }.' '.$item['number'],
                    'party' => $item['party'], 'due' => $item['due'] ?? '', 'days' => $item['days'] === null ? '' : (string) $item['days'],
                    'open' => number_format($item['open'], 2).' '.$item['currency'].($item['rate'] !== null ? ' @ '.rtrim(rtrim(number_format($item['rate'], 6, '.', ''), '0'), '.') : ''),
                    'in' => $isIn ? $value : null, 'out' => $isIn ? null : $value,
                    'net' => $value === null ? null : ($isIn ? $value : -$value),
                    'flags' => $value === null ? trim(__('Unknown value, not added.').' '.implode(' ', $item['flags'])) : implode(' ', $item['flags']),
                    'level' => 1, '_style' => $item['flags'] ? 'warning' : null,
                    '_link' => array_filter(['label' => $this->sources->url($item['type'], $item['id'], $item['number'])]),
                ];
            }
            $t = $totals[$bucket];
            $rows[] = [
                'label' => $labels[$bucket].' ('.$t['count'].')',
                'in' => $bucket === 'unknown' ? null : round($t['in'], 2), 'out' => $bucket === 'unknown' ? null : round($t['out'], 2),
                'net' => $bucket === 'unknown' ? null : round($t['in'] - $t['out'], 2),
                'flags' => $bucket === 'unknown' ? __('Unknown: not added to any total.') : ($bucket === 'overdue' ? __('Date passed: not in the dated totals.') : ($bucket === 'no_date' ? __('Not dated: not in the dated totals.') : '')),
                '_style' => in_array($bucket, ['overdue', 'no_date', 'unknown'], true) ? 'warning' : 'subtotal',
            ];
            array_push($rows, ...$detail);
        }
        $dated = ['in' => 0.0, 'out' => 0.0];
        foreach (['d7', 'd30', 'd60', 'd90', 'later'] as $bucket) {
            $dated['in'] += $totals[$bucket]['in'];
            $dated['out'] += $totals[$bucket]['out'];
        }
        $unknown = $totals['unknown']['count'];

        // D3c: recurring documents and manual assumptions, shown apart as estimates.
        $estimates = $this->estimates($company, $asOf);
        $est = ['in' => 0.0, 'out' => 0.0, 'unknown' => 0, 'late' => 0];
        if ($estimates) {
            $rows[] = ['label' => __('Recurring documents and assumptions (estimates)').' ('.count($estimates).')', '_style' => 'section'];
            foreach ($estimates as $e) {
                $late = $e['due'] !== null && $e['due'] < $asOf;
                $flags = $e['flags'];
                if ($e['value'] === null) {
                    $est['unknown']++;
                    $flags[] = __('Unknown value, not added.');
                } elseif ($late || $e['due'] === null) {
                    $est['late']++;
                    $flags[] = $late ? __('Date passed: not in the dated totals.') : __('Not dated: not in the dated totals.');
                } else {
                    $est[$e['direction']] += $e['value'];
                }
                $rows[] = [
                    'label' => $e['label'], 'due' => $e['due'] ?? '', 'days' => $e['due'] === null ? '' : (string) (int) CarbonImmutable::parse($asOf)->diffInDays(CarbonImmutable::parse($e['due']), false),
                    'in' => $e['direction'] === 'in' ? $e['value'] : null, 'out' => $e['direction'] === 'out' ? $e['value'] : null,
                    'net' => $e['value'] === null ? null : ($e['direction'] === 'in' ? $e['value'] : -$e['value']),
                    'flags' => trim(__('Estimate.').' '.implode(' ', $flags)), 'level' => 1, '_style' => $flags ? 'warning' : null,
                    '_link' => array_filter(['label' => $e['link']]),
                ];
            }
            $rows[] = ['label' => __('Estimates, dated and known'), 'in' => round($est['in'], 2), 'out' => round($est['out'], 2), 'net' => round($est['in'] - $est['out'], 2), '_style' => 'subtotal'];
        }
        $start = $this->startingCash($asOf);
        $notes[] = __('Starting cash is the GL balance of the cash and bank accounts at the end of the day before the as-of date. Recurring documents not yet posted and manual assumptions are estimates; the projected cash adds only known, dated, not overdue amounts and is not a guarantee.');

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Dated receipts expected (not yet due)'), 'value' => round($dated['in'], 2), 'type' => 'money'],
                ['label' => __('Dated payments expected (not yet due)'), 'value' => round($dated['out'], 2), 'type' => 'money'],
                ['label' => __('Net of dated items (not a cash balance)'), 'value' => round($dated['in'] - $dated['out'], 2), 'type' => 'money'],
                ['label' => __('Overdue receivables'), 'value' => round($totals['overdue']['in'], 2), 'type' => 'money', 'warning' => $totals['overdue']['in'] > 0],
                ['label' => __('Overdue payables'), 'value' => round($totals['overdue']['out'], 2), 'type' => 'money', 'warning' => $totals['overdue']['out'] > 0],
                ['label' => __('Not dated (no due date, unapplied credit and debit notes), net'), 'value' => round($totals['no_date']['in'] - $totals['no_date']['out'], 2), 'type' => 'money', 'warning' => $totals['no_date']['count'] > 0],
                ['label' => __('Items with unknown company-currency value (not added)'), 'value' => $unknown, 'type' => 'number', 'warning' => $unknown > 0],
                ['label' => __('Starting cash and bank (GL, end of :date)', ['date' => CarbonImmutable::parse($asOf)->subDay()->toDateString()]), 'value' => $start, 'type' => 'money'],
                ['label' => __('Recurring documents and assumptions, net (estimate)'), 'value' => round($est['in'] - $est['out'], 2), 'type' => 'money'],
                ['label' => __('Estimates left out (unknown value, date passed or no date)'), 'value' => $est['unknown'] + $est['late'], 'type' => 'number', 'warning' => $est['unknown'] + $est['late'] > 0],
                ['label' => __('Projected cash after dated items (estimate, not a guarantee)'), 'value' => round($start + $dated['in'] - $dated['out'] + $est['in'] - $est['out'], 2), 'type' => 'money'],
            ],
            'notes' => $notes,
        ];
    }
}
