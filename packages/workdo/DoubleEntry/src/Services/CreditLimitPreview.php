<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Services\FinanceReports\SourceDocuments;

/**
 * Shakir Step 5 stage S8 (PROVISIONAL): customers over their credit limit, read-only.
 *
 * Exposure of a customer, in the company's base currency, from today's balances:
 *   open sales invoices (posted, partial or overdue; balance x saved rate)
 * - open credit notes not yet applied (approved or partial; balance x saved rate)
 * - customer payments not yet allocated to an invoice (cleared; unallocated amount x saved rate).
 * A document in another currency whose saved rate is missing, 0 or 1 cannot be converted with confidence:
 * the customer's exposure is then Unknown, never counted as if it were 0. A customer with no limit is
 * "No limit set"; a limit of 0 is compared as 0 and flagged, since what 0 means is still to be agreed.
 *
 * Nothing warns, blocks a sale, changes an invoice or posts a journal.
 */
class CreditLimitPreview
{
    public const ENABLED = 'credit_limit_preview_enabled';

    public function __construct(private SourceDocuments $sources) {}

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    /** 'any', 'own' or null: which customers the user may see. */
    public static function customerAccess(): ?string
    {
        $user = Auth::user();
        if (!$user->can('manage-customers')) {
            return null;
        }

        return $user->can('manage-any-customers') ? 'any' : 'own';
    }

    /** Finance report "Customers over Credit Limit (Provisional)". */
    public function preview(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'customer', 'label' => __('Customer'), 'type' => 'text'],
            ['key' => 'document', 'label' => __('Document'), 'type' => 'text'],
            ['key' => 'currency', 'label' => __('Currency'), 'type' => 'text'],
            ['key' => 'balance', 'label' => __('Balance in document currency'), 'type' => 'text'],
            ['key' => 'rate', 'label' => __('Saved rate'), 'type' => 'text'],
            ['key' => 'exposure', 'label' => __('Exposure'), 'type' => 'money'],
            ['key' => 'limit', 'label' => __('Credit Limit'), 'type' => 'money'],
            ['key' => 'headroom', 'label' => __('Headroom'), 'type' => 'money'],
            ['key' => 'status', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('The credit limit preview is switched off for this company. A user with the right to manage it can switch it on on the Credit Limits page.')]];
        }
        $access = Auth::user()->can('manage-credit-limit-preview') ? self::customerAccess() : null;
        if ($access === null) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Customers are not shown: you need the right to manage the credit limit preview and to see customers.')]];
        }
        $base = strtoupper((string) (company_setting('defaultCurrency', $company) ?: 'QAR'));
        $customers = DB::table('customers')->where('created_by', $company)
            ->when($access === 'own', fn ($q) => $q->where('creator_id', Auth::id()))
            ->orderBy('company_name')->orderBy('id')
            ->get(['id', 'user_id', 'customer_code', 'company_name', 'credit_limit'])->keyBy('user_id');
        $ids = $customers->keys()->filter()->all();

        $docs = $this->documentsFor($company, $ids, $base);

        $customerLink = \Illuminate\Support\Facades\Route::has('account.customers.workspace');
        $rows = [];
        $groups = ['over' => [], 'unknown' => [], 'within' => []];
        $count = ['over' => 0, 'unknown_currency' => 0, 'no_limit' => 0, 'zero' => 0, 'within' => 0];
        $totals = ['exposure' => 0.0, 'over_by' => 0.0];
        foreach ($customers as $c) {
            $list = $docs[$c->user_id] ?? [];
            $limit = $c->credit_limit === null ? null : round((float) $c->credit_limit, 2);
            if ($list === [] && $limit === null) {
                continue; // nothing owed and no limit: nothing to show
            }
            $uncertain = collect($list)->contains(fn ($d) => $d['amount'] === null);
            $known = round(collect($list)->sum(fn ($d) => $d['amount'] ?? 0), 2);
            $exposure = $uncertain ? null : $known;
            $problems = [];
            if ($uncertain) {
                $problems[] = __('Unknown: a document in another currency has no confirmed rate');
                $count['unknown_currency']++;
            }
            if ($limit === null) {
                $problems[] = __('No limit set');
                $count['no_limit']++;
            } elseif ($limit == 0.0) {
                $problems[] = __('Limit is 0: what 0 means is still to be agreed');
                $count['zero']++;
            }
            $headroom = $exposure !== null && $limit !== null ? round($limit - $exposure, 2) : null;
            if ($headroom !== null && $headroom < 0) {
                $group = 'over';
                $count['over']++;
                $totals['over_by'] += -$headroom;
                array_unshift($problems, __('Over the limit by :amount', ['amount' => number_format(-$headroom, 2)]));
            } elseif ($exposure === null || $limit === null) {
                $group = 'unknown';
            } else {
                $group = 'within';
                $count['within']++;
            }
            if ($exposure !== null) {
                $totals['exposure'] += $exposure;
            }
            $name = trim(($c->company_name ?: '').($c->customer_code ? ' ('.$c->customer_code.')' : ''));
            $customerRow = [
                'customer' => $name,
                'exposure' => $exposure,
                'limit' => $limit,
                'headroom' => $headroom,
                'status' => implode('; ', $problems),
                '_style' => $group === 'within' ? 'subtotal' : 'warning',
                '_link' => $customerLink ? ['customer' => route('account.customers.workspace', $c->id)] : [],
            ];
            if ($uncertain) {
                $customerRow['document'] = __('Known part: :amount', ['amount' => number_format($known, 2)]);
            }
            $groups[$group][] = $customerRow;
            foreach ($list as $d) {
                $groups[$group][] = [
                    'document' => $d['label'].' '.$d['number'].' ('.$d['date'].')',
                    'currency' => $d['currency'],
                    'balance' => ($d['sign'] < 0 ? '-' : '').number_format($d['balance'], 2),
                    'rate' => $d['rate'],
                    'exposure' => $d['amount'],
                    'status' => $d['problem'],
                    'level' => 1,
                    '_style' => $d['amount'] === null ? 'warning' : null,
                    '_link' => $d['url'] ? ['document' => $d['url']] : [],
                ];
            }
        }
        foreach (['over' => __('Over the limit'), 'unknown' => __('Unknown: no limit set or exposure uncertain'), 'within' => __('Within the limit')] as $key => $title) {
            $rows[] = ['customer' => $title, '_style' => 'section'];
            array_push($rows, ...$groups[$key]);
        }

        $incomplete = $count['unknown_currency'] > 0;

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Customers over the limit'), 'value' => $count['over'], 'type' => 'number', 'warning' => $count['over'] > 0],
                ['label' => __('Amount over the limit'), 'value' => round($totals['over_by'], 2), 'type' => 'money', 'warning' => $count['over'] > 0],
                ['label' => __('Customers within the limit'), 'value' => $count['within'], 'type' => 'number'],
                ['label' => __('Customers with no limit set'), 'value' => $count['no_limit'], 'type' => 'number', 'warning' => $count['no_limit'] > 0],
                ['label' => __('Customers with a limit of 0'), 'value' => $count['zero'], 'type' => 'number', 'warning' => $count['zero'] > 0],
                ['label' => __('Customers with Unknown exposure'), 'value' => $count['unknown_currency'], 'type' => 'number', 'warning' => $incomplete],
                ['label' => $incomplete ? __('Total exposure (known values only)') : __('Total exposure'), 'value' => round($totals['exposure'], 2), 'type' => 'money', 'warning' => $incomplete],
            ],
            'notes' => array_values(array_filter([
                __('Provisional (Shakir Step 5): a read-only preview. Nothing warns, blocks a sale, changes an invoice or posts a journal. The exposure rule and what a limit of 0 means are waiting for validation.'),
                __('Exposure in :base from today\'s balances = open invoices (posted, partial, overdue) - credit notes not yet applied - customer payments not yet allocated. Each document uses the exchange rate saved on it. Draft and quotation amounts, orders and delivery notes are not included.', ['base' => $base]),
                __('A document in another currency whose saved rate is missing, 0 or 1 shows its amount as Unknown, and its customer\'s exposure is Unknown, not 0. "No limit set" means the field is empty; it is not treated as unlimited or as 0.'),
                $access === 'own' ? __('Only the customers you may see are listed.') : null,
            ])),
        ];
    }

    /**
     * The exposure documents per customer user id: open posted invoices (+), credit notes not applied (-) and
     * cleared payments not allocated (-), each converted at its saved rate (amount null = Unknown). Applied
     * credit notes and allocated payments are already inside the invoice balance, so they are not taken off again.
     * Shared by the S8 preview and the D2a credit limit check.
     */
    public function documentsFor(int $company, array $ids, string $base): array
    {
        if ($ids === []) {
            return [];
        }
        $docs = [];
        foreach (DB::table('sales_invoices')->where('created_by', $company)->whereIn('customer_id', $ids)->whereIn('status', ['posted', 'partial', 'overdue'])
            ->where('balance_amount', '>', 0)->orderBy('invoice_date')->orderBy('id')
            ->get(['id', 'customer_id', 'invoice_number as number', 'invoice_date as date', 'currency_code', 'base_currency_code', 'exchange_rate', 'balance_amount as balance']) as $d) {
            $docs[$d->customer_id][] = $this->document('sales_invoice', __('Invoice'), $d, 1, $base);
        }
        foreach (DB::table('credit_notes')->where('created_by', $company)->whereIn('customer_id', $ids)->whereIn('status', ['approved', 'partial'])
            ->where('balance_amount', '>', 0)->orderBy('credit_note_date')->orderBy('id')
            ->get(['id', 'customer_id', 'credit_note_number as number', 'credit_note_date as date', 'currency_code', 'base_currency_code', 'exchange_rate', 'balance_amount as balance']) as $d) {
            $docs[$d->customer_id][] = $this->document('credit_note', __('Credit note not applied'), $d, -1, $base);
        }
        // Allocations are matched through their payment's company, not their own created_by:
        // allocations brought in by the Zoho import have no created_by.
        $allocated = DB::table('customer_payment_allocations as pa')->join('customer_payments as pp', 'pp.id', '=', 'pa.payment_id')
            ->where('pp.created_by', $company)->groupBy('pa.payment_id')->select('pa.payment_id', DB::raw('SUM(pa.allocated_amount) as allocated'));
        foreach (DB::table('customer_payments as p')->leftJoinSub($allocated, 'a', 'a.payment_id', '=', 'p.id')
            ->where('p.created_by', $company)->whereIn('p.customer_id', $ids)->where('p.status', 'cleared')
            ->whereRaw('p.payment_amount - COALESCE(a.allocated, 0) > 0.004')->orderBy('p.payment_date')->orderBy('p.id')
            ->get(['p.id', 'p.customer_id', 'p.payment_number as number', 'p.payment_date as date', 'p.currency_code', 'p.base_currency_code', 'p.exchange_rate',
                DB::raw('ROUND(p.payment_amount - COALESCE(a.allocated, 0), 2) as balance')]) as $d) {
            $docs[$d->customer_id][] = $this->document('customer_payment', __('Payment not allocated'), $d, -1, $base);
        }

        return $docs;
    }

    /** The base-currency amount of one document at its saved rate, or null when the rate is not confirmed. */
    public function documentAmount(string $type, object $d, string $base): ?float
    {
        return $this->document($type, '', $d, 1, $base)['amount'];
    }

    /** One source document of the exposure: sign +1 adds, -1 takes off. Amount null = cannot be converted with confidence. */
    private function document(string $type, string $label, object $d, int $sign, string $base): array
    {
        $currency = strtoupper((string) ($d->currency_code ?: $base));
        $docBase = strtoupper((string) ($d->base_currency_code ?: $base));
        $balance = round((float) $d->balance, 2);
        $rate = $d->exchange_rate === null ? null : (float) $d->exchange_rate;
        $amount = null;
        $problem = '';
        if ($docBase !== $base) {
            $problem = __('Saved in base currency :doc, not :base', ['doc' => $docBase, 'base' => $base]);
        } elseif ($currency === $base) {
            $amount = $sign * $balance;
        } elseif ($rate === null || $rate <= 0 || abs($rate - 1) < 1e-9) {
            $problem = __('Rate not confirmed for :currency', ['currency' => $currency]);
        } else {
            $amount = $sign * round($balance * $rate, 2);
        }

        return [
            'label' => $label, 'number' => (string) $d->number, 'date' => (string) $d->date, 'currency' => $currency, 'sign' => $sign,
            'balance' => $balance, 'rate' => $currency === $base ? '' : ($rate === null ? '' : rtrim(rtrim(number_format($rate, 8, '.', ''), '0'), '.')),
            'amount' => $amount, 'problem' => $problem, 'url' => $this->sources->url($type, (int) $d->id, (string) $d->number),
        ];
    }
}
