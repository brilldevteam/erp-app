<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Models\PeriodSchedule;

/**
 * Shakir Step 5 stage S2 (PROVISIONAL): accrual, prepayment and deferred-revenue schedules.
 *
 * A schedule spreads one source line over calendar months and shows the journal each month would post.
 * Nothing is posted: there is no posting code. The months are computed every time, so they always add up
 * to the schedule amount exactly (largest-remainder rounding to the cent).
 *
 * The journal shapes are a provisional policy for the accounts team to validate:
 * - prepayment (bill line):          Dr expense (P&L account)          Cr prepaid asset (balance account)
 * - deferred revenue (invoice line): Dr deferred revenue (balance)     Cr revenue (P&L account)
 * - accrual (purchase order line):   Dr expense (P&L account)          Cr accrued liability (balance account)
 */
class PeriodSchedules
{
    public const ENABLED = 'period_schedules_enabled';

    /** Type => [category the balance account must have, category the P&L account must have]. */
    public const ACCOUNT_CATEGORIES = [
        'prepayment' => ['assets', 'expenses'],
        'deferred_revenue' => ['liabilities', 'revenue'],
        'accrual' => ['liabilities', 'expenses'],
    ];

    private array $accounts = [];

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    /**
     * Months of a schedule, each with its share. Shares are whole cents that add up to the amount exactly:
     * each month gets the floor of its exact share, and the cents left go to the months with the largest
     * remainders (earliest first on a tie).
     *
     * @return array<int,array{period:string,from:string,to:string,days:int,amount:float}>
     */
    public function periods(float $amount, string $start, string $end, string $method): array
    {
        $start = CarbonImmutable::parse($start)->startOfDay();
        $end = CarbonImmutable::parse($end)->startOfDay();
        if ($end < $start) {
            return [];
        }
        $months = [];
        for ($month = $start->startOfMonth(); $month <= $end; $month = $month->addMonthNoOverflow()) {
            $from = $month < $start ? $start : $month;
            $to = $month->endOfMonth()->startOfDay() > $end ? $end : $month->endOfMonth()->startOfDay();
            $months[] = ['period' => $month->format('Y-m'), 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'days' => (int) $from->diffInDays($to) + 1];
        }
        $weights = array_map(fn ($m) => $method === 'equal_months' ? 1 : $m['days'], $months);
        $totalWeight = array_sum($weights);
        $cents = (int) round($amount * 100);
        $sign = $cents < 0 ? -1 : 1;
        $cents = abs($cents);
        $shares = [];
        $remainders = [];
        foreach ($weights as $i => $weight) {
            $exact = $cents * $weight / $totalWeight;
            $shares[$i] = (int) floor($exact + 1e-9);
            $remainders[$i] = $exact - $shares[$i];
        }
        $left = $cents - array_sum($shares);
        $order = array_keys($remainders);
        usort($order, fn ($a, $b) => $remainders[$b] <=> $remainders[$a] ?: $a <=> $b);
        foreach (array_slice($order, 0, $left) as $i) {
            $shares[$i]++;
        }
        foreach ($months as $i => &$month) {
            $month['amount'] = $sign * $shares[$i] / 100;
        }

        return $months;
    }

    /** @return array<int,array{account_id:?int,debit:float,credit:float}> */
    public function journalLines(string $type, ?int $balanceAccount, ?int $plAccount, float $amount): array
    {
        return $type === 'deferred_revenue'
            ? [['account_id' => $balanceAccount, 'debit' => $amount, 'credit' => 0.0], ['account_id' => $plAccount, 'debit' => 0.0, 'credit' => $amount]]
            : [['account_id' => $plAccount, 'debit' => $amount, 'credit' => 0.0], ['account_id' => $balanceAccount, 'debit' => 0.0, 'credit' => $amount]];
    }

    /**
     * The source line of a type, read from the company's own documents only. Amount = quantity x price less
     * the line discount, in the base currency (x the document's exchange rate), before tax.
     */
    public function sourceLine(int $company, string $sourceType, int $lineId): ?array
    {
        return $this->sourceLines($company, $sourceType, ['line' => $lineId])[0] ?? null;
    }

    /** Lines of one document, found by its number. */
    public function documentLines(int $company, string $sourceType, string $number): array
    {
        return $this->sourceLines($company, $sourceType, ['number' => trim($number)]);
    }

    private function sourceLines(int $company, string $sourceType, array $by): array
    {
        [$items, $docs, $fk, $numberCol, $dateCol, $statusCol, $accountSql] = match ($sourceType) {
            'purchase_order' => ['purchase_order_items', 'purchase_orders', 'purchase_order_id', 'purchase_order_number', 'order_date', 'order_status', 'NULL'],
            'purchase_invoice' => ['purchase_invoice_items', 'purchase_invoices', 'invoice_id', 'invoice_number', 'invoice_date', 'status', 'i.account_id'],
            'sales_invoice' => ['sales_invoice_items', 'sales_invoices', 'invoice_id', 'invoice_number', 'invoice_date', 'status', 'd.revenue_account_id'],
        };
        $query = DB::table("{$items} as i")->join("{$docs} as d", 'd.id', '=', "i.{$fk}")
            ->where('d.created_by', $company)
            ->selectRaw("i.id as line_id, d.id as document_id, d.{$numberCol} as number, d.{$dateCol} as date, d.{$statusCol} as status,
                i.item_name, i.description, i.quantity, i.unit_price, COALESCE(i.discount_amount, 0) as discount_amount,
                COALESCE(NULLIF(d.exchange_rate, 0), 1) as rate, {$accountSql} as account_id");
        if ($sourceType === 'purchase_order') {
            $query->whereNull('d.deleted_at');
        }
        isset($by['line']) ? $query->where('i.id', $by['line']) : $query->where("d.{$numberCol}", $by['number']);
        $rows = $query->orderBy('i.id')->get();
        $cancelled = $sourceType === 'purchase_order' ? [] : DB::table('invoice_status_histories')
            ->where('document_type', $sourceType)->where('action', 'cancelled')
            ->whereIn('document_id', $rows->pluck('document_id')->unique()->all())->pluck('document_id')->flip()->all();

        return $rows->map(fn ($row) => [
            'line_id' => (int) $row->line_id,
            'document_id' => (int) $row->document_id,
            'number' => (string) $row->number,
            'date' => substr((string) $row->date, 0, 10),
            'status' => (string) $row->status,
            'label' => trim(($row->item_name ?: '').($row->description ? ' - '.$row->description : '')) ?: '#'.$row->line_id,
            'amount' => round(((float) $row->quantity * (float) $row->unit_price - (float) $row->discount_amount) * (float) $row->rate, 2),
            'account_id' => $row->account_id ? (int) $row->account_id : null,
            'final' => match ($sourceType) {
                'purchase_order' => in_array($row->status, ['issued', 'closed', 'partially_received', 'received'], true),
                default => $row->status !== 'draft',
            },
            'cancelled' => $sourceType === 'purchase_order' ? $row->status === 'cancelled' : isset($cancelled[$row->document_id]),
        ])->all();
    }

    public function sourceUrl(string $sourceType, int $documentId): ?string
    {
        [$route, $permission] = match ($sourceType) {
            'purchase_order' => ['purchase-orders.show', 'view-purchase-orders'],
            'purchase_invoice' => ['purchase-invoices.show', 'view-purchase-invoices'],
            'sales_invoice' => ['sales-invoices.show', 'view-sales-invoices'],
        };

        return Route::has($route) && Auth::user()?->can($permission) ? route($route, $documentId) : null;
    }

    /** id => [code, name, category, active] for the company's accounts. */
    public function accounts(int $company): array
    {
        return $this->accounts[$company] ??= DB::table('chart_of_accounts as coa')
            ->leftJoin('account_types as t', 't.id', '=', 'coa.account_type_id')
            ->leftJoin('account_categories as c', 'c.id', '=', 't.category_id')
            ->where('coa.created_by', $company)
            ->orderBy('coa.account_code')
            ->get(['coa.id', 'coa.account_code', 'coa.account_name', 'coa.is_active', 'c.type as category'])
            ->mapWithKeys(fn ($a) => [(int) $a->id => ['id' => (int) $a->id, 'code' => (string) $a->account_code, 'name' => (string) $a->account_name, 'category' => (string) $a->category, 'active' => (bool) $a->is_active]])
            ->all();
    }

    public function accountLabel(int $company, ?int $id): string
    {
        $account = $id ? ($this->accounts($company)[$id] ?? null) : null;

        return $account ? $account['code'].' - '.$account['name'] : __('Not set');
    }

    /**
     * Everything that needs a look before the schedule could ever post. Each flag is [code, message].
     *
     * @param array<int,PeriodSchedule> $others the company's other schedules, to find overlaps
     */
    public function flags(PeriodSchedule $schedule, ?array $source, array $periods, iterable $others): array
    {
        $company = (int) $schedule->created_by;
        $flags = [];
        if ($schedule->status === 'cancelled') {
            $flags[] = ['cancelled', __('Schedule cancelled: :reason', ['reason' => (string) $schedule->cancel_reason])];
        }
        [$balanceCategory, $plCategory] = self::ACCOUNT_CATEGORIES[$schedule->type];
        foreach ([[$schedule->balance_account_id, $balanceCategory, __('balance sheet account')], [$schedule->pl_account_id, $plCategory, __('profit or loss account')]] as [$id, $category, $label]) {
            $account = $id ? ($this->accounts($company)[(int) $id] ?? null) : null;
            if (!$account) {
                $flags[] = ['missing_account', __('The :account is missing.', ['account' => $label])];
            } elseif (!$account['active']) {
                $flags[] = ['missing_account', __('The :account :code is inactive.', ['account' => $label, 'code' => $account['code']])];
            } elseif ($account['category'] !== $category) {
                $flags[] = ['missing_account', __('The :account :code is not the right kind of account.', ['account' => $label, 'code' => $account['code']])];
            }
        }
        if (!$source) {
            $flags[] = ['source_missing', __('The source line no longer exists.')];
        } else {
            if ($source['cancelled']) {
                $flags[] = ['source_cancelled', __('Source document :number is cancelled.', ['number' => $source['number']])];
            }
            if (!$source['final']) {
                $flags[] = ['source_not_final', __('Source document :number is not posted or issued (status :status).', ['number' => $source['number'], 'status' => $source['status']])];
            }
            if (abs($source['amount'] - (float) $schedule->source_amount) >= 0.005) {
                $flags[] = ['source_changed', __('The source line changed after the schedule was saved: it was :old, now :new.', ['old' => number_format((float) $schedule->source_amount, 2), 'new' => number_format($source['amount'], 2)])];
            }
            if ((float) $schedule->amount - $source['amount'] >= 0.005) {
                $flags[] = ['source_changed', __('The schedule amount is more than the source line amount.')];
            }
            if ($schedule->type !== 'accrual' && $source['account_id'] && $schedule->balance_account_id && !in_array($source['account_id'], [(int) $schedule->balance_account_id, (int) $schedule->pl_account_id], true)) {
                $flags[] = ['source_account', __('The source line is posted to :account, not to the balance sheet account. Spreading it would count it twice.', ['account' => $this->accountLabel($company, $source['account_id'])])];
            }
        }
        if ($schedule->status === 'active') {
            $sameLine = collect($others)->filter(fn ($o) => $o->id !== $schedule->id && $o->status === 'active'
                && $o->source_type === $schedule->source_type && (int) $o->source_line_id === (int) $schedule->source_line_id);
            $overlapping = $sameLine->filter(fn ($o) => $o->start_date->toDateString() <= $schedule->end_date->toDateString() && $o->end_date->toDateString() >= $schedule->start_date->toDateString());
            if ($overlapping->isNotEmpty()) {
                $flags[] = ['overlap', __('Overlaps schedule :numbers on the same source line.', ['numbers' => $overlapping->pluck('number')->implode(', ')])];
            }
            if ($source && $sameLine->sum(fn ($o) => (float) $o->amount) + (float) $schedule->amount - $source['amount'] >= 0.005) {
                $flags[] = ['overlap', __('The schedules on this source line add up to more than the line.')];
            }
            $lock = app(PeriodLock::class);
            $closed = collect($periods)->filter(fn ($p) => $lock->isClosed($company, $p['to']))->count();
            if ($closed > 0) {
                $flags[] = ['closed_period', __(':count month(s) of this schedule are in closed periods.', ['count' => $closed])];
            }
        }

        return $flags;
    }

    /** One schedule with its months, journal preview and flags. */
    public function detail(PeriodSchedule $schedule): array
    {
        $company = (int) $schedule->created_by;
        $source = $this->sourceLine($company, $schedule->source_type, (int) $schedule->source_line_id);
        $periods = $this->periods((float) $schedule->amount, $schedule->start_date->toDateString(), $schedule->end_date->toDateString(), $schedule->method);
        $lock = app(PeriodLock::class);
        $others = PeriodSchedule::where('created_by', $company)->where('source_type', $schedule->source_type)->where('source_line_id', $schedule->source_line_id)->get();
        $periods = array_map(fn ($p) => $p + [
            'closed' => $lock->isClosed($company, $p['to']),
            'journal' => array_map(fn ($line) => $line + ['account' => $this->accountLabel($company, $line['account_id'])], $this->journalLines($schedule->type, $schedule->balance_account_id, $schedule->pl_account_id, $p['amount'])),
        ], $periods);

        return [
            'source' => $source ? $source + ['url' => $this->sourceUrl($schedule->source_type, $source['document_id'])] : null,
            'periods' => $periods,
            'total' => round(array_sum(array_column($periods, 'amount')), 2),
            'flags' => $this->flags($schedule, $source, $periods, $others),
        ];
    }

    /** Finance report "Accrual and Deferral Schedules (Provisional)": every month of every schedule in the period. */
    public function report(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'number', 'label' => __('Schedule'), 'type' => 'text'],
            ['key' => 'type', 'label' => __('Type'), 'type' => 'text'],
            ['key' => 'source', 'label' => __('Source document'), 'type' => 'text'],
            ['key' => 'period', 'label' => __('Month'), 'type' => 'text'],
            ['key' => 'debit', 'label' => __('Debit account'), 'type' => 'text'],
            ['key' => 'credit', 'label' => __('Credit account'), 'type' => 'text'],
            ['key' => 'amount', 'label' => __('Amount'), 'type' => 'money'],
            ['key' => 'flags', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        $notes = [
            __('Provisional (Shakir Step 5): the schedules and their journal shapes are waiting for approval by the accounts team. This is a preview: nothing is posted, and existing journals and statements do not change.'),
            __('Prepayment: Dr expense, Cr prepaid asset. Deferred revenue: Dr deferred revenue, Cr revenue. Accrued expense: Dr expense, Cr accrued liability.'),
            __('Each schedule\'s months add up exactly to its amount; rounding cents go to the months with the largest remainders.'),
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Accrual and deferral schedules are switched off for this company. A user with the right to manage them can switch them on on the schedules page.')]];
        }
        $from = $filters['from_date'];
        $to = $filters['to_date'];
        $schedules = PeriodSchedule::where('created_by', $company)->orderBy('type')->orderBy('number')->get();
        $lock = app(PeriodLock::class);
        $rows = [];
        $total = 0.0;
        $flagged = 0;
        $closedMonths = 0;
        $cancelled = 0;
        foreach (array_keys(PeriodSchedule::TYPES) as $type) {
            $typeRows = [];
            $typeTotal = 0.0;
            foreach ($schedules->where('type', $type) as $schedule) {
                if ($schedule->status === 'cancelled') {
                    $cancelled++;
                    continue;
                }
                $source = $this->sourceLine($company, $schedule->source_type, (int) $schedule->source_line_id);
                $periods = $this->periods((float) $schedule->amount, $schedule->start_date->toDateString(), $schedule->end_date->toDateString(), $schedule->method);
                $flags = $this->flags($schedule, $source, $periods, $schedules);
                $flagged += $flags ? 1 : 0;
                $flagText = collect($flags)->pluck(1)->unique()->implode(' ');
                foreach ($periods as $period) {
                    if ($period['to'] < $from || $period['from'] > $to) {
                        continue;
                    }
                    $closed = $lock->isClosed($company, $period['to']);
                    $closedMonths += $closed ? 1 : 0;
                    [$debit, $credit] = $this->journalLines($type, $schedule->balance_account_id, $schedule->pl_account_id, $period['amount']);
                    $typeRows[] = [
                        'number' => $schedule->number,
                        'type' => __(PeriodSchedule::TYPES[$type]),
                        'source' => $source ? $source['number'] : __('Source line no longer exists'),
                        'period' => $period['period'].($closed ? ' ('.__('closed').')' : ''),
                        'debit' => $this->accountLabel($company, $debit['account_id']),
                        'credit' => $this->accountLabel($company, $credit['account_id']),
                        'amount' => $period['amount'],
                        'flags' => $flagText,
                        '_style' => $flags ? 'warning' : null,
                        '_link' => array_filter([
                            'number' => Route::has('double-entry.period-schedules.show') ? route('double-entry.period-schedules.show', $schedule->id) : null,
                            'source' => $source ? $this->sourceUrl($schedule->source_type, $source['document_id']) : null,
                        ]),
                    ];
                    $typeTotal += $period['amount'];
                }
            }
            if ($typeRows) {
                $rows[] = ['number' => __(PeriodSchedule::TYPES[$type]), '_style' => 'section'];
                array_push($rows, ...$typeRows);
                $rows[] = ['number' => __('Total :type', ['type' => __(PeriodSchedule::TYPES[$type])]), 'amount' => round($typeTotal, 2), '_style' => 'subtotal'];
                $total += $typeTotal;
            }
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Amount in the period'), 'value' => round($total, 2), 'type' => 'money'],
                ['label' => __('Schedules that need a look'), 'value' => $flagged, 'type' => 'number', 'warning' => $flagged > 0],
                ['label' => __('Months in closed periods'), 'value' => $closedMonths, 'type' => 'number', 'warning' => $closedMonths > 0],
                ['label' => __('Cancelled schedules (not shown)'), 'value' => $cancelled, 'type' => 'number'],
            ],
            'notes' => $notes,
        ];
    }
}
