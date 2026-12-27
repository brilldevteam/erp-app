<?php

namespace Workdo\DoubleEntry\Services;

use App\Models\InvoiceStatusHistory;
use App\Models\SalesInvoice;
use App\Support\ProvisionalFeatures;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Finance phase 2 D2a (PROVISIONAL): the customer credit limit check on sales invoices.
 *
 * Exposure = the S8 exposure (open posted invoices - credit notes not applied - payments not allocated, each at its
 * saved rate) + this invoice. There is no sales order module, so no order value is added; quotations never count.
 * A blank limit means no limit; a limit of 0 means no credit. An amount that cannot be converted makes the
 * exposure Unknown: it warns, and in restrict mode it needs an override like an excess, never passes silently.
 *
 * Warn mode (the default once switched on): posting goes ahead and the excess is kept in the invoice history.
 * Restrict mode: posting is refused unless the user has override-credit-limit and gives a reason. The check runs
 * inside the posting transaction with the customer row locked, so two invoices posted at once cannot both slip
 * under the limit.
 */
class CreditLimitControl
{
    public const ENABLED = 'credit_limit_check_enabled';
    public const RESTRICT = 'credit_limit_restrict';
    public const OVERRIDE_PERMISSION = 'override-credit-limit';

    public function __construct(private CreditLimitPreview $preview) {}

    public static function enabled(int $company): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company);
    }

    public static function restrict(int $company): bool
    {
        return self::enabled($company) && company_setting(self::RESTRICT, $company) === 'on';
    }

    /**
     * The check for a draft invoice, or null when the check is off or the customer has no limit.
     * ['limit', 'current' (null = Unknown), 'invoice' (null = Unknown), 'after' (null = Unknown), 'over', 'unknown', 'excess'].
     */
    public function check(SalesInvoice $invoice, bool $lock = false): ?array
    {
        $company = (int) $invoice->created_by;
        if (!self::enabled($company)) {
            return null;
        }
        $customer = DB::table('customers')->where('created_by', $company)->where('user_id', $invoice->customer_id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first(['id', 'credit_limit']);
        if (!$customer || $customer->credit_limit === null) {
            return null;
        }
        $base = strtoupper((string) (company_setting('defaultCurrency', $company) ?: 'QAR'));
        $docs = $this->preview->documentsFor($company, [(int) $invoice->customer_id], $base)[$invoice->customer_id] ?? [];
        $docs = array_values(array_filter($docs, fn ($d) => !($d['number'] === (string) $invoice->invoice_number && $d['sign'] > 0)));
        $unknownDoc = collect($docs)->contains(fn ($d) => $d['amount'] === null);
        $current = $unknownDoc ? null : round(collect($docs)->sum('amount'), 2);
        $amount = $this->preview->documentAmount('sales_invoice', (object) [
            'id' => $invoice->id, 'number' => $invoice->invoice_number, 'date' => (string) $invoice->invoice_date, 'currency_code' => $invoice->currency_code,
            'base_currency_code' => $invoice->base_currency_code, 'exchange_rate' => $invoice->exchange_rate, 'balance' => $invoice->total_amount,
        ], $base);
        $limit = round((float) $customer->credit_limit, 2);
        $after = $current === null || $amount === null ? null : round($current + $amount, 2);
        $unknown = $after === null;
        $over = !$unknown && $after > $limit + 0.004;

        return ['limit' => $limit, 'current' => $current, 'invoice' => $amount, 'after' => $after, 'over' => $over, 'unknown' => $unknown,
            'excess' => $over ? round($after - $limit, 2) : null, 'base' => $base, 'restrict' => self::restrict($company)];
    }

    /**
     * Run inside the posting transaction, with the invoice row locked. Returns a warning to show, or null.
     * Throws when restrict mode refuses the posting.
     */
    public function assertCanPost(SalesInvoice $invoice, ?string $overrideReason): ?string
    {
        $check = $this->check($invoice, true);
        if ($check === null || (!$check['over'] && !$check['unknown'])) {
            return null;
        }
        $message = $check['unknown']
            ? __('Credit limit :limit: the exposure is Unknown because an amount in another currency has no confirmed rate.', ['limit' => number_format($check['limit'], 2)])
            : __('Credit limit :limit exceeded by :excess: exposure after this invoice is :after.', [
                'limit' => number_format($check['limit'], 2), 'excess' => number_format($check['excess'], 2), 'after' => number_format($check['after'], 2)]);
        $metadata = ['invoice_number' => $invoice->invoice_number] + array_intersect_key($check, array_flip(['limit', 'current', 'invoice', 'after', 'excess', 'unknown', 'base']));

        if ($check['restrict']) {
            $reason = trim((string) $overrideReason);
            if (!Auth::user()?->can(self::OVERRIDE_PERMISSION)) {
                throw new \RuntimeException($message.' '.__('Posting is restricted: ask a user who may override the credit limit.'));
            }
            if ($reason === '') {
                throw new \RuntimeException($message.' '.__('Give a reason to post over the credit limit.'));
            }
            $this->history($invoice, 'credit_limit_override', mb_substr($reason, 0, 500), $metadata);

            return null;
        }
        $this->history($invoice, 'credit_limit_warning', __('Posted over the credit limit'), $metadata);

        return $message;
    }

    private function history(SalesInvoice $invoice, string $action, string $reason, array $metadata): void
    {
        InvoiceStatusHistory::create([
            'document_type' => 'sales_invoice', 'document_id' => $invoice->id, 'from_status' => 'draft', 'to_status' => 'draft',
            'action' => $action, 'reason' => $reason, 'metadata' => $metadata, 'actor_id' => Auth::id(), 'created_by' => $invoice->created_by,
        ]);
    }
}
