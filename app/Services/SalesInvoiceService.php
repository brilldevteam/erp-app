<?php

namespace App\Services;

use App\Services\Audit\AuditTrail;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesInvoiceItemTax;
use App\Models\DocumentTemplate;
use App\Services\DocumentTemplates\DocumentTemplateService;
use Illuminate\Validation\ValidationException;
use Workdo\Quotation\Models\SalesQuotation;
use Workdo\Account\Services\CurrencyConversionService;

class SalesInvoiceService
{
    public function __construct(
        private readonly DocumentTemplateService $templates,
        private readonly CurrencyConversionService $currencies,
    )
    {
    }

    public function create(array $data, int $userId, int $creatorId): SalesInvoice
    {
        return app(AuditTrail::class)->created(function () use ($data, $userId, $creatorId) {
            $quotation = $this->lockQuotation($data['quotation_id'] ?? null, $creatorId);
            $template = $this->templates->resolveForDocument(
                DocumentTemplate::TYPE_INVOICE,
                $creatorId,
                $data['document_template_id'] ?? null
            );
            $lineAmountsAreBase = filter_var($data['line_amounts_are_base_currency'] ?? false, FILTER_VALIDATE_BOOL);
            $items = $lineAmountsAreBase
                ? $this->currencies->lineItemsFromBase($data['items'], $data['currency_code'], $data['exchange_rate'], $creatorId)
                : $data['items'];
            $totals = $this->calculateTotals($items);
            $currency = $lineAmountsAreBase
                ? $this->currencies->transactionValuesFromBase($data, $totals['total_amount'], $this->calculateTotals($data['items'])['total_amount'], $creatorId)
                : $this->currencies->transactionValues([...$data, 'total_amount' => $totals['total_amount']], 'total_amount', $creatorId);

            $invoice = new SalesInvoice();
            $invoice->quotation_id = $quotation?->id;
            $invoice->document_template_id = $template->id;
            $invoice->invoice_date = $data['invoice_date'];
            $invoice->sales_order_reference = $data['sales_order_reference'] ?? null;
            $invoice->due_date = $data['due_date'];
            $invoice->customer_id = $data['customer_id'];
            $invoice->salesperson_id = ($data['salesperson_id'] ?? null) ?: $quotation?->salesperson_id;
            $invoice->warehouse_id = $data['type'] === 'product'
                ? ($data['warehouse_id'] ?? null)
                : null;
            $invoice->type = $data['type'];
            $invoice->revenue_account_id = $data['revenue_account_id'] ?? null;
            $invoice->cost_centre_id = \Workdo\Account\Services\CostCentres::resolve($data['cost_centre_id'] ?? null);
            $invoice->payment_terms = $data['payment_terms'] ?? null;
            $invoice->subject = $data['subject'] ?? null;
            $invoice->notes = $data['notes'] ?? null;
            $invoice->currency_code = $currency['currency_code'];
            $invoice->base_currency_code = $currency['base_currency_code'];
            $invoice->exchange_rate = $currency['exchange_rate'];
            $invoice->base_amount = $currency['base_amount'];
            $invoice->subtotal = $totals['subtotal'];
            $invoice->tax_amount = $totals['tax_amount'];
            $invoice->discount_amount = $totals['discount_amount'];
            $invoice->total_amount = $totals['total_amount'];
            $invoice->balance_amount = $totals['total_amount'];
            $invoice->creator_id = $userId;
            $invoice->created_by = $creatorId;
            $invoice->save();

            $this->createItems($invoice->id, $items, $creatorId);

            if ($quotation) {
                app(AuditTrail::class)->record($quotation, 'converted_to_invoice', fn () => $quotation->update([
                    'converted_to_invoice' => true,
                    'invoice_id' => $invoice->id,
                ]));
            }

            return $invoice->load([
                'customer',
                'warehouse',
                'items.taxes',
                'quotation',
            ]);
        });
    }

    private function lockQuotation(?int $quotationId, int $creatorId): ?SalesQuotation
    {
        if (!$quotationId) {
            return null;
        }

        $quotation = SalesQuotation::query()
            ->whereKey($quotationId)
            ->where('created_by', $creatorId)
            ->lockForUpdate()
            ->first();

        if (!$quotation) {
            throw ValidationException::withMessages([
                'quotation_id' => __('The selected quotation is invalid.'),
            ]);
        }

        if ($quotation->converted_to_invoice || $quotation->invoice_id) {
            throw ValidationException::withMessages([
                'quotation_id' => __('This quotation has already been converted to invoice.'),
            ]);
        }

        if (!$quotation->canConvertToInvoice()) {
            throw ValidationException::withMessages([
                'quotation_id' => __('This quotation cannot be converted to invoice.'),
            ]);
        }

        return $quotation;
    }

    private function calculateTotals(array $items): array
    {
        return \App\Services\SalesLineAmounts::totals($items);
    }

    private function createItems(int $invoiceId, array $items, int $creatorId): void
    {
        foreach (array_values($items) as $index => $itemData) {
            $item = new SalesInvoiceItem();
            $item->invoice_id = $invoiceId;
            $item->product_id = $itemData['product_id'] ?? null;
            $item->item_name = $itemData['item_name'] ?? null;
            $item->description = $itemData['description'] ?? '';
            $item->discount_type = $itemData['discount_type'] ?? 'percentage';
            $item->discount_value = $itemData['discount_value'] ?? 0;
            $item->quantity = $itemData['quantity'];
            $item->unit_price = $itemData['unit_price'];
            $item->discount_percentage = $itemData['discount_percentage'] ?? 0;
            $item->tax_percentage = $itemData['tax_percentage'] ?? 0;
            // Shakir #51 (C1a 8b): a new line takes only an active project of this company.
            $item->project_id = \Workdo\Account\Services\Projects::resolve($itemData['project_id'] ?? null, [], "items.$index.project_id");
            $item->save();

            if (!empty($itemData['product_id']) && array_key_exists('description', $itemData)) {
                SalesLineAmounts::syncProductDescription(
                    (int) $itemData['product_id'],
                    $itemData['description'],
                    $creatorId
                );
            }

            foreach ($itemData['taxes'] ?? [] as $tax) {
                $itemTax = new SalesInvoiceItemTax();
                $itemTax->item_id = $item->id;
                $itemTax->tax_name = $tax['tax_name'];
                $itemTax->tax_rate = $tax['tax_rate'] ?? $tax['rate'] ?? 0;
                $itemTax->save();
            }
        }
    }
}
