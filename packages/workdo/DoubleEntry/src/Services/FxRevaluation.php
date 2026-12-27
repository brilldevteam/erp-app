<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Models\FxRevaluationRate;
use Workdo\DoubleEntry\Models\FxRevaluationReview;
use Workdo\DoubleEntry\Services\FinanceReports\PartyNames;
use Workdo\DoubleEntry\Services\FinanceReports\SourceDocuments;

/**
 * Shakir Step 5 stage S3 (PROVISIONAL): foreign-currency revaluation preview.
 *
 * For each open foreign-currency sales invoice and bill on the revaluation date, the open amount in the
 * document currency is valued at the closing rate an accountant entered, and compared with its value at
 * the document's own rate. The difference is shown as the unrealised gain/loss journal that would be
 * posted on the revaluation date, and its reversal on the next day. Nothing is posted: there is no
 * posting code, and no balance or journal changes.
 *
 * Provisional policy for the accounts team to validate:
 * - receivables (1100): value up = gain (Dr AR, Cr gain); value down = loss (Dr loss, Cr AR)
 * - payables (2000): value up = loss (Dr loss, Cr AP); value down = gain (Dr AP, Cr gain)
 * - each document is rounded to the cent on its own; the journal is the sum of those differences
 * - the open amount on the date = total less payments allocated with a payment date up to that date, less (sales
 *   invoices) bad-debt write-offs dated by then and not cancelled by then, less (bills) the old direct debit-note credit
 * - a document saved without a verified rate (rate 1 or none) or whose payments do not explain its balance is
 *   shown but left out of the proposed journal, unless an accountant recorded a review while the document
 *   still matches the values reviewed. A review never changes the document, its payments or its rate.
 */
class FxRevaluation
{
    public const ENABLED = 'fx_revaluation_enabled';
    public const GAIN_ACCOUNT = 'fx_unrealised_gain_account_id';
    public const LOSS_ACCOUNT = 'fx_unrealised_loss_account_id';

    public function __construct(private SourceDocuments $sources, private PartyNames $parties)
    {
    }

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    /** @return array{gain:?int, loss:?int} the unrealised gain and loss accounts set for the company, if they are its own. */
    public function accounts(int $company): array
    {
        $result = [];
        foreach (['gain' => self::GAIN_ACCOUNT, 'loss' => self::LOSS_ACCOUNT] as $key => $setting) {
            $id = (int) company_setting($setting, $company);
            $result[$key] = $id && DB::table('chart_of_accounts')->where('id', $id)->where('created_by', $company)->where('is_active', 1)->exists() ? $id : null;
        }

        return $result;
    }

    /**
     * Open foreign-currency documents on $date, each with its open amount rebuilt from the payments
     * allocated up to that date. 'check' notes when the payments do not explain today's balance.
     */
    public function openDocuments(int $company, string $date): array
    {
        $default = (string) (company_setting('defaultCurrency', $company) ?: 'QAR');
        $result = [];
        foreach ([
            ['sales_invoice', 'sales_invoices', 'customer_payment_allocations', 'customer_payments', 'customer_id'],
            ['purchase_invoice', 'purchase_invoices', 'vendor_payment_allocations', 'vendor_payments', 'vendor_id'],
        ] as [$type, $table, $allocations, $payments, $party]) {
            $documents = DB::table($table)->where('created_by', $company)
                ->whereNotIn('status', ['draft', 'cancelled'])
                ->whereDate('invoice_date', '<=', $date)
                ->whereRaw('currency_code IS NOT NULL AND currency_code <> COALESCE(NULLIF(base_currency_code, \'\'), ?)', [$default])
                ->orderBy('currency_code')->orderBy('invoice_date')->orderBy('id')
                ->get(array_merge(['id', 'invoice_number', 'invoice_date', 'currency_code', 'base_currency_code', 'exchange_rate', 'total_amount', 'balance_amount', $party.' as party_id'],
                    $type === 'sales_invoice' ? ['written_off_amount as other_now'] : ['debit_note_applied as other_now']));
            if ($documents->isEmpty()) {
                continue;
            }
            $paid = DB::table("{$allocations} as a")->join("{$payments} as p", 'p.id', '=', 'a.payment_id')
                ->where('p.created_by', $company)->whereIn('a.invoice_id', $documents->pluck('id'))
                ->whereNotIn('p.status', ['cancelled', 'void', 'draft'])
                ->groupBy('a.invoice_id')
                ->selectRaw('a.invoice_id, SUM(CASE WHEN p.payment_date <= ? THEN a.allocated_amount ELSE 0 END) as to_date, SUM(a.allocated_amount) as all_time', [$date])
                ->get()->keyBy('invoice_id');
            // Bad-debt write-offs (D2b) dated by the date and not cancelled by then reduce the open amount on that date.
            $writtenOff = $type === 'sales_invoice' && \Illuminate\Support\Facades\Schema::hasTable('invoice_write_offs')
                ? DB::table('invoice_write_offs')->where('company_id', $company)->whereIn('sales_invoice_id', $documents->pluck('id'))
                    ->whereDate('write_off_date', '<=', $date)
                    ->where(fn ($q) => $q->where('status', 'posted')->orWhere(fn ($c) => $c->where('status', 'cancelled')->where('cancelled_at', '>', CarbonImmutable::parse($date)->endOfDay())))
                    ->groupBy('sales_invoice_id')->selectRaw('sales_invoice_id, SUM(amount) as amount')->pluck('amount', 'sales_invoice_id')
                : collect();
            $cancelled = DB::table('invoice_status_histories')->where('document_type', $type)->where('action', 'cancelled')
                ->whereIn('document_id', $documents->pluck('id'))->whereDate('created_at', '<=', $date)->pluck('document_id')->flip();
            $names = $type === 'sales_invoice' ? $this->parties->customers($documents->pluck('party_id')->all()) : $this->parties->vendors($documents->pluck('party_id')->all());
            foreach ($documents as $document) {
                $allocated = $paid->get($document->id);
                $otherNow = (float) ($document->other_now ?? 0);
                $otherToDate = $type === 'sales_invoice' ? (float) ($writtenOff[$document->id] ?? 0) : $otherNow;
                $open = round((float) $document->total_amount - (float) ($allocated->to_date ?? 0) - $otherToDate, 2);
                $explained = round((float) $document->total_amount - (float) ($allocated->all_time ?? 0) - $otherNow, 2);
                if (isset($cancelled[$document->id])) {
                    $open = 0.0;
                    $explained = round((float) $document->balance_amount, 2);
                }
                if ($open <= 0) {
                    continue;
                }
                $result[] = [
                    'type' => $type,
                    'id' => (int) $document->id,
                    'number' => (string) $document->invoice_number,
                    'party' => $names[$document->party_id] ?? '',
                    'currency' => (string) $document->currency_code,
                    'base' => (string) ($document->base_currency_code ?: $default),
                    'rate' => (float) $document->exchange_rate,
                    'open' => $open,
                    'balance_check' => abs($explained - round((float) $document->balance_amount, 2)) >= 0.005,
                    // The values a review covers: if any of them changes, the review stops applying.
                    'snapshot' => [
                        'currency_code' => (string) $document->currency_code,
                        'exchange_rate' => number_format((float) $document->exchange_rate, 8, '.', ''),
                        'total_amount' => number_format((float) $document->total_amount, 2, '.', ''),
                        'balance_amount' => number_format((float) $document->balance_amount, 2, '.', ''),
                        'allocated_amount' => number_format((float) ($allocated->all_time ?? 0), 2, '.', ''),
                    ],
                    'party_id' => (int) $document->party_id,
                    'written_off' => $otherToDate,
                ];
            }
        }

        return $result;
    }

    /** The reasons a document is left out of the proposed journal unless reviewed: rate not verified, payments not explaining the balance. */
    public function flags(array $document): array
    {
        $flags = [];
        if ($document['rate'] <= 0) {
            $flags[] = __('No rate saved on the document');
        } elseif (abs($document['rate'] - 1) < 0.0000001) {
            $flags[] = __('Saved at rate 1 between :currency and :base: the booked value looks wrong. Correct the document first; this difference is not reliable.', ['currency' => $document['currency'], 'base' => $document['base']]);
        }
        if ($document['balance_check']) {
            $flags[] = __('The payments found do not explain the current balance: check the open amount.');
        }

        return $flags;
    }

    public static function fingerprint(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot));
    }

    /** @return array<string, FxRevaluationReview> the company's reviews, keyed "type:id". */
    public function reviews(int $company): array
    {
        return FxRevaluationReview::where('created_by', $company)->get()->keyBy(fn ($r) => $r->document_type.':'.$r->document_id)->all();
    }

    /**
     * Whether a document goes into the proposed journal. A flagged document needs a review whose
     * fingerprint still matches the document.
     *
     * @return array{eligible:bool, flags:array, review:?FxRevaluationReview, current:bool}
     */
    public function eligibility(array $document, array $reviews): array
    {
        $flags = $this->flags($document);
        $review = $reviews[$document['type'].':'.$document['id']] ?? null;
        $current = $review && hash_equals($review->fingerprint, self::fingerprint($document['snapshot']));

        return ['eligible' => !$flags || $current, 'flags' => $flags, 'review' => $review, 'current' => $current];
    }

    /** Debit/credit lines of the revaluation for one document, from its signed difference (revalued less booked). */
    public function lines(string $type, float $difference, ?int $control, array $accounts): array
    {
        if (abs($difference) < 0.005) {
            return [];
        }
        $amount = round(abs($difference), 2);
        // Receivable worth more, or payable worth less: a gain. Otherwise a loss.
        $gain = $type === 'sales_invoice' ? $difference > 0 : $difference < 0;
        $other = $gain ? $accounts['gain'] : $accounts['loss'];
        $controlDebit = $type === 'sales_invoice' ? $difference > 0 : $difference < 0;

        return $controlDebit
            ? [['account_id' => $control, 'debit' => $amount, 'credit' => 0.0], ['account_id' => $other, 'debit' => 0.0, 'credit' => $amount]]
            : [['account_id' => $other, 'debit' => $amount, 'credit' => 0.0], ['account_id' => $control, 'debit' => 0.0, 'credit' => $amount]];
    }

    /** Finance report "FX Revaluation Preview (Provisional)". */
    public function preview(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'type', 'label' => __('Type'), 'type' => 'text'],
            ['key' => 'number', 'label' => __('Number'), 'type' => 'text'],
            ['key' => 'party', 'label' => __('Customer / Vendor / Account'), 'type' => 'text'],
            ['key' => 'currency', 'label' => __('Currency'), 'type' => 'text'],
            ['key' => 'open', 'label' => __('Open in Document Currency'), 'type' => 'number'],
            ['key' => 'saved_rate', 'label' => __('Saved Rate'), 'type' => 'text'],
            ['key' => 'booked', 'label' => __('At Saved Rate'), 'type' => 'money'],
            ['key' => 'closing_rate', 'label' => __('Closing Rate'), 'type' => 'text'],
            ['key' => 'revalued', 'label' => __('At Closing Rate'), 'type' => 'money'],
            ['key' => 'difference', 'label' => __('Difference'), 'type' => 'money'],
            ['key' => 'debit', 'label' => __('Debit'), 'type' => 'money'],
            ['key' => 'credit', 'label' => __('Credit'), 'type' => 'money'],
            ['key' => 'journal', 'label' => __('In Proposed Journal'), 'type' => 'text'],
            ['key' => 'check', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('FX revaluation is switched off for this company. A user with the right to manage FX revaluation can switch it on on the FX revaluation page.')]];
        }
        $date = $filters['as_of_date'];
        $reversal = CarbonImmutable::parse($date)->addDay()->toDateString();
        $rates = FxRevaluationRate::where('created_by', $company)->whereDate('rate_date', $date)->pluck('rate', 'currency_code')->map(fn ($r) => (float) $r);
        $accounts = $this->accounts($company);
        $control = [
            'sales_invoice' => (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', '1100')->value('id') ?: null,
            'purchase_invoice' => (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', '2000')->value('id') ?: null,
        ];
        $labels = DB::table('chart_of_accounts')->where('created_by', $company)->get(['id', 'account_code', 'account_name'])
            ->mapWithKeys(fn ($a) => [(int) $a->id => $a->account_code.' - '.$a->account_name])->all();
        $label = fn (?int $id) => $id ? ($labels[$id] ?? __('Not set')) : __('Not set');
        $reviews = $this->reviews($company);
        $reviewers = DB::table('users')->whereIn('id', collect($reviews)->pluck('creator_id')->filter()->all())->pluck('name', 'id');

        $rows = [];
        $journal = [];
        $gain = $loss = 0.0;
        // Signed net gain (+) or loss (-) of the documents left out, and the number left out.
        $excludedNet = 0.0;
        $excludedCount = 0;
        $rateOne = 0;
        $missingRates = [];
        foreach (['sales_invoice' => __('Sales Invoice'), 'purchase_invoice' => __('Bill')] as $type => $typeLabel) {
            $documents = array_filter($this->openDocuments($company, $date), fn ($d) => $d['type'] === $type);
            if (!$documents) {
                continue;
            }
            $rows[] = ['type' => $typeLabel.' ('.count($documents).')', '_style' => 'section'];
            $sectionIn = $sectionOut = 0.0;
            foreach ($documents as $document) {
                $closing = $rates[$document['currency']] ?? null;
                $booked = round($document['open'] * $document['rate'], 2);
                $status = $this->eligibility($document, $reviews);
                $check = $status['flags'];
                if ($document['rate'] > 0 && abs($document['rate'] - 1) < 0.0000001) {
                    $rateOne++;
                }
                // Review notes only matter while the document is flagged.
                if ($status['flags'] && $status['review'] && $status['current']) {
                    $check[] = __('Included by manual review: source data unchanged. Reviewed by :name on :time: :reason', ['name' => $reviewers[$status['review']->creator_id] ?? '', 'time' => $status['review']->created_at?->format('Y-m-d H:i'), 'reason' => $status['review']->reason]);
                } elseif ($status['flags'] && $status['review']) {
                    $check[] = __('The review of :date no longer applies: the document changed after it.', ['date' => $status['review']->created_at?->toDateString()]);
                }
                if ($closing === null) {
                    $missingRates[$document['currency']] = true;
                    $check[] = __('No closing rate for :currency on :date.', ['currency' => $document['currency'], 'date' => $date]);
                }
                $revalued = $closing !== null ? round($document['open'] * $closing, 2) : null;
                $difference = $revalued !== null ? round($revalued - $booked, 2) : null;
                $isGain = $difference !== null && ($type === 'sales_invoice' ? $difference > 0 : $difference < 0);
                if ($difference !== null && !$status['eligible']) {
                    $sectionOut += $difference;
                    $excludedNet += $isGain ? abs($difference) : -abs($difference);
                    $excludedCount++;
                } elseif ($difference !== null) {
                    $sectionIn += $difference;
                    foreach ($this->lines($type, $difference, $control[$type], $accounts) as $line) {
                        $key = (string) ($line['account_id'] ?? 'none');
                        $journal[$key] ??= ['account_id' => $line['account_id'], 'debit' => 0.0, 'credit' => 0.0];
                        $journal[$key]['debit'] += $line['debit'];
                        $journal[$key]['credit'] += $line['credit'];
                    }
                    if ($isGain) {
                        $gain += abs($difference);
                    } else {
                        $loss += abs($difference);
                    }
                }
                $url = $this->sources->url($type, $document['id'], $document['number']);
                $rows[] = [
                    'type' => $typeLabel,
                    'number' => $document['number'],
                    'party' => $document['party'],
                    'currency' => $document['currency'].' / '.$document['base'],
                    'open' => $document['open'],
                    'saved_rate' => $this->rate($document['rate']),
                    'booked' => $booked,
                    'closing_rate' => $closing !== null ? $this->rate($closing) : '',
                    'revalued' => $revalued,
                    'difference' => $difference,
                    'journal' => $difference === null ? '' : (!$status['eligible'] ? __('Left out') : ($status['flags'] ? __('Included by manual review') : __('In'))),
                    'check' => implode(' ', $check),
                    'level' => 1,
                    '_style' => $status['eligible'] ? null : 'warning',
                    '_link' => $url ? ['number' => $url] : [],
                ];
            }
            $rows[] = ['type' => __('Difference in the proposed journal'), 'difference' => round($sectionIn, 2), '_style' => 'subtotal'];
            $rows[] = ['type' => __('Difference left out'), 'difference' => round($sectionOut, 2), '_style' => $sectionOut != 0.0 ? 'warning' : 'subtotal'];
            $rows[] = ['type' => __('Total potential difference'), 'difference' => round($sectionIn + $sectionOut, 2), '_style' => 'subtotal'];
        }

        $journalLines = array_values(array_filter($journal, fn ($l) => abs($l['debit'] - $l['credit']) >= 0.005));
        $lock = app(PeriodLock::class);
        $closedNotes = [];
        foreach ([[$date, __('Proposed revaluation journal on :date', ['date' => $date]), false], [$reversal, __('Proposed reversal on :date', ['date' => $reversal]), true]] as [$journalDate, $title, $reverse]) {
            $rows[] = ['type' => $title, '_style' => 'section'];
            if ($lock->isClosed($company, $journalDate)) {
                $closedNotes[] = $journalDate;
                $rows[] = ['type' => __('Closed period'), 'check' => __(':date is in a closed period: this journal could not be posted unless the month is opened.', ['date' => $journalDate]), '_style' => 'warning', 'level' => 1];
            }
            $debits = $credits = 0.0;
            foreach ($journalLines as $line) {
                // Net each account to one side.
                $net = round($line['debit'] - $line['credit'], 2) * ($reverse ? -1 : 1);
                $rows[] = ['type' => $net > 0 ? __('Dr') : __('Cr'), 'party' => $label($line['account_id']), 'debit' => $net > 0 ? $net : null, 'credit' => $net < 0 ? -$net : null,
                    'check' => $line['account_id'] ? '' : __('Account not set'), '_style' => $line['account_id'] ? null : 'warning', 'level' => 1];
                if ($net > 0) {
                    $debits += $net;
                } else {
                    $credits -= $net;
                }
            }
            if (!$journalLines) {
                $rows[] = ['type' => __('No difference to post'), 'level' => 1];
            }
            $rows[] = ['type' => __('Total'), 'debit' => round($debits, 2), 'credit' => round($credits, 2), '_style' => 'subtotal'];
        }

        $notes = [
            __('Provisional (Shakir Step 5): the revaluation policy and accounts are waiting for approval by the accounts team. This is a preview: nothing is posted, and no balance or journal changes.'),
            __('Receivables worth more and payables worth less are gains; the opposite are losses. Each document is rounded to the cent; the journal adds them up and is reversed the next day.'),
            __('The open amount on the date is the document total less payments allocated with a payment date up to that date.'),
            __('Documents with a rate that is not verified (rate 1 or none) or with payments that do not explain their balance are shown but left out of the proposed journal and its reversal. A review on the FX revaluation page lets one in while the document stays as reviewed; nothing in the document is changed.'),
        ];
        if (!$accounts['gain'] || !$accounts['loss']) {
            $notes[] = __('Set the unrealised gain and loss accounts on the FX revaluation page.');
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Unrealised gain in the proposed journal'), 'value' => round($gain, 2), 'type' => 'money'],
                ['label' => __('Unrealised loss in the proposed journal'), 'value' => round($loss, 2), 'type' => 'money'],
                ['label' => __('Net gain (loss) in the proposed journal'), 'value' => round($gain - $loss, 2), 'type' => 'money'],
                ['label' => __('Net gain (loss) left out'), 'value' => round($excludedNet, 2), 'type' => 'money', 'warning' => $excludedCount > 0],
                ['label' => __('Total potential net gain (loss)'), 'value' => round($gain - $loss + $excludedNet, 2), 'type' => 'money'],
                ['label' => __('Documents left out of the journal'), 'value' => $excludedCount, 'type' => 'number', 'warning' => $excludedCount > 0],
                ['label' => __('Documents saved at rate 1'), 'value' => $rateOne, 'type' => 'number', 'warning' => $rateOne > 0],
                ['label' => __('Currencies without a closing rate'), 'value' => count($missingRates), 'type' => 'number', 'warning' => $missingRates !== []],
                ['label' => __('Journal dates in closed periods'), 'value' => count($closedNotes), 'type' => 'number', 'warning' => $closedNotes !== []],
            ],
            'notes' => $notes,
        ];
    }

    /** Open foreign-currency documents flagged today, with their review state, for the FX revaluation page. */
    public function flaggedDocuments(int $company): array
    {
        $reviews = $this->reviews($company);
        $reviewers = DB::table('users')->whereIn('id', collect($reviews)->pluck('creator_id')->filter()->all())->pluck('name', 'id');
        $result = [];
        foreach ($this->openDocuments($company, now()->toDateString()) as $document) {
            $status = $this->eligibility($document, $reviews);
            if (!$status['flags']) {
                continue;
            }
            $review = $status['review'];
            $result[] = [
                'type' => $document['type'],
                'type_label' => $document['type'] === 'sales_invoice' ? __('Sales Invoice') : __('Bill'),
                'id' => $document['id'],
                'number' => $document['number'],
                'party' => $document['party'],
                'currency' => $document['currency'].' / '.$document['base'],
                'rate' => $document['rate'],
                'open' => $document['open'],
                'reasons' => $status['flags'],
                'url' => $this->sources->url($document['type'], $document['id'], $document['number']),
                'review' => $review ? ['id' => $review->id, 'reason' => $review->reason, 'reviewer' => $reviewers[$review->creator_id] ?? '', 'date' => $review->created_at?->format('Y-m-d H:i'), 'current' => $status['current']] : null,
            ];
        }

        return $result;
    }

    private function rate(float $rate): string
    {
        return $rate > 0 ? rtrim(rtrim(number_format($rate, 8, '.', ''), '0'), '.') : '';
    }
}
