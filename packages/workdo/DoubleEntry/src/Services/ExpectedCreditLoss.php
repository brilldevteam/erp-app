<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Workdo\Account\Services\ReportService;
use Workdo\DoubleEntry\Services\FinanceReports\SourceDocuments;

/**
 * Shakir Step 5 stage S4 (PROVISIONAL): expected credit loss provision preview on receivables.
 *
 * The open sales invoices of the Invoice Aging page (same balances, in company currency, same overdue
 * buckets) are multiplied by a loss rate per bucket that the company sets. A bucket without a rate is
 * "Unknown": its balance is shown, and it is not counted as 0. Nothing is posted: there is no journal,
 * and no balance changes.
 *
 * Provisional policy for the accounts team to validate: the buckets, the rates, the provision per
 * invoice rounded to the cent and added up, and that only open sales invoices are in scope.
 */
class ExpectedCreditLoss
{
    public const ENABLED = 'ecl_preview_enabled';
    public const RATE_PREFIX = 'ecl_rate_';
    public const BUCKETS = ['current', '1_30_days', '31_60_days', '61_90_days', 'over_90_days'];

    public function __construct(private ReportService $aging, private SourceDocuments $sources)
    {
    }

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    public static function bucketLabels(): array
    {
        return [
            'current' => __('Not yet due'),
            '1_30_days' => __('1-30 days overdue'),
            '31_60_days' => __('31-60 days overdue'),
            '61_90_days' => __('61-90 days overdue'),
            'over_90_days' => __('Over 90 days overdue'),
        ];
    }

    /** @return array<string, ?float> the loss rate in percent per bucket, null when not set. */
    public static function rates(?int $company = null): array
    {
        $company ??= creatorId();
        $rates = [];
        foreach (self::BUCKETS as $bucket) {
            $value = company_setting(self::RATE_PREFIX.$bucket, $company);
            $rates[$bucket] = $value === null || $value === '' ? null : (float) $value;
        }

        return $rates;
    }

    private static function percent(?float $rate): string
    {
        return $rate === null ? __('Not set') : rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.').'%';
    }

    /** Finance report "Expected Credit Loss Preview (Provisional)". */
    /**
     * Finance phase 2 D2b: the provision total as of a date, on the same basis as the preview (open balance of each
     * invoice x its bucket's rate, rounded per invoice). unknown_balance > 0 means a bucket with a balance has no rate.
     */
    public function provisionTotal(string $date, int $company): array
    {
        $rates = self::rates($company);
        $data = $this->aging->getInvoiceAging(['as_of_date' => $date]);
        $total = $unknown = 0.0;
        foreach ($data['customers'] as $customer) {
            foreach ($customer['invoices'] as $invoice) {
                $key = collect(self::BUCKETS)->first(fn ($b) => abs((float) $invoice[$b]) >= 0.005) ?? 'current';
                $balance = round((float) $invoice['total'], 2);
                if ($rates[$key] === null) {
                    $unknown += $balance;
                } else {
                    $total += round($balance * $rates[$key] / 100, 2);
                }
            }
        }

        return ['total' => round($total, 2), 'unknown_balance' => round($unknown, 2)];
    }

    public function preview(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'label', 'label' => __('Bucket / Customer / Invoice'), 'type' => 'text'],
            ['key' => 'due_date', 'label' => __('Due Date'), 'type' => 'text'],
            ['key' => 'days', 'label' => __('Days Overdue'), 'type' => 'number'],
            ['key' => 'balance', 'label' => __('Open Balance'), 'type' => 'money'],
            ['key' => 'rate', 'label' => __('Loss Rate'), 'type' => 'text'],
            ['key' => 'provision', 'label' => __('Expected Credit Loss'), 'type' => 'money'],
            ['key' => 'status', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('The expected credit loss preview is switched off for this company. A user with the right to manage it can switch it on on the Expected Credit Loss page.')]];
        }

        $date = $filters['as_of_date'];
        $rates = self::rates($company);
        $labels = self::bucketLabels();
        $unknown = __('Unknown: no loss rate for this bucket');
        $data = $this->aging->getInvoiceAging(['as_of_date' => $date]);

        // Provision per invoice, rounded to the cent; buckets and customers add those up.
        $bucket = array_fill_keys(self::BUCKETS, ['balance' => 0.0, 'provision' => 0.0, 'count' => 0]);
        $detail = [];
        foreach ($data['customers'] as $customer) {
            $lines = [];
            $customerBalance = $customerProvision = 0.0;
            $customerUnknown = false;
            $customerKnown = false;
            foreach ($customer['invoices'] as $invoice) {
                $key = collect(self::BUCKETS)->first(fn ($b) => abs((float) $invoice[$b]) >= 0.005) ?? 'current';
                $balance = round((float) $invoice['total'], 2);
                $rate = $rates[$key];
                $provision = $rate === null ? null : round($balance * $rate / 100, 2);
                $bucket[$key]['balance'] += $balance;
                $bucket[$key]['count']++;
                $customerBalance += $balance;
                if ($provision === null) {
                    $customerUnknown = true;
                } else {
                    $bucket[$key]['provision'] += $provision;
                    $customerProvision += $provision;
                    $customerKnown = true;
                }
                $days = max(0, (int) round((strtotime($date) - strtotime((string) $invoice['due_date'])) / 86400));
                $url = $this->sources->url('sales_invoice', (int) $invoice['id'], (string) $invoice['invoice_number']);
                $lines[] = [
                    'label' => $invoice['invoice_number'], 'due_date' => $invoice['due_date'] ? substr((string) $invoice['due_date'], 0, 10) : '',
                    'days' => $days, 'balance' => $balance, 'rate' => self::percent($rate).' ('.$labels[$key].')',
                    'provision' => $provision, 'status' => $provision === null ? $unknown : '', 'level' => 1,
                    '_style' => $provision === null ? 'warning' : null, '_link' => $url ? ['label' => $url] : [],
                ];
            }
            $detail[] = ['label' => $customer['customer_name'] ?: __('No customer'), 'balance' => round($customerBalance, 2),
                // No invoice with a rate: Unknown (blank), not 0.
                'provision' => $customerKnown ? round($customerProvision, 2) : null,
                'status' => !$customerKnown ? __('Unknown: no loss rate for this bucket') : ($customerUnknown ? __('Known values only') : ''), '_style' => 'subtotal'];
            array_push($detail, ...$lines);
        }

        $rows = [['label' => __('Provision matrix'), '_style' => 'section']];
        $known = $unknownBalance = $total = 0.0;
        $missing = 0;
        foreach (self::BUCKETS as $key) {
            $b = $bucket[$key];
            $total += $b['balance'];
            $isUnknown = $rates[$key] === null && $b['balance'] != 0.0;
            if ($rates[$key] === null) {
                $unknownBalance += $b['balance'];
                $missing += $b['balance'] != 0.0 ? 1 : 0;
            } else {
                $known += $b['provision'];
            }
            $rows[] = ['label' => $labels[$key].' ('.$b['count'].')', 'balance' => round($b['balance'], 2), 'rate' => self::percent($rates[$key]),
                'provision' => $rates[$key] === null ? null : round($b['provision'], 2), 'status' => $isUnknown ? $unknown : '',
                'level' => 1, '_style' => $isUnknown ? 'warning' : null];
        }
        $incomplete = $unknownBalance != 0.0;
        $rows[] = ['label' => $incomplete ? __('Total (known values only)') : __('Total'), 'balance' => round($total, 2), 'provision' => round($known, 2), '_style' => 'subtotal'];
        $rows[] = ['label' => __('By customer and invoice'), '_style' => 'section'];
        array_push($rows, ...$detail);

        $notes = [
            __('Provisional (Shakir Step 5): the loss rates and method are waiting for approval by the accounts team. This is a preview: nothing is posted, and no balance or journal changes.'),
            __('Open balances and overdue buckets are the same as the Invoice Aging page, in company currency. Each invoice\'s expected credit loss is its open balance times its bucket\'s loss rate, rounded to the cent.'),
            __('Credit notes and unallocated customer payments are not deducted, as on the Invoice Aging page.'),
        ];
        if ($incomplete) {
            $notes[] = __('Some buckets with open invoices have no loss rate: their expected credit loss is Unknown and is not counted as 0. Totals marked "known values only" leave them out.');
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Open receivables'), 'value' => round($total, 2), 'type' => 'money'],
                ['label' => $incomplete ? __('Expected credit loss (known values only)') : __('Expected credit loss'), 'value' => round($known, 2), 'type' => 'money', 'warning' => $incomplete],
                ['label' => __('Open balance without a loss rate'), 'value' => round($unknownBalance, 2), 'type' => 'money', 'warning' => $incomplete],
                ['label' => __('Buckets without a loss rate'), 'value' => $missing, 'type' => 'number', 'warning' => $missing > 0],
            ],
            'notes' => $notes,
        ];
    }
}
