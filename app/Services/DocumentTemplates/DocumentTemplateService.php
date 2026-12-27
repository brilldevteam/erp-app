<?php

namespace App\Services\DocumentTemplates;

use App\Models\DocumentTemplate;
use App\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Quotation\Models\SalesQuotation;

class DocumentTemplateService
{
    public const TYPES = [
        DocumentTemplate::TYPE_QUOTATION,
        DocumentTemplate::TYPE_INVOICE,
        DocumentTemplate::TYPE_PAYMENT,
        DocumentTemplate::TYPE_STATEMENT,
    ];

    public const DEFAULT_CONFIG = [
        'header' => [
            'showLogo' => true,
            'showCompanyName' => true,
            'showCompanyAddress' => true,
            'showContactDetails' => true,
            'alignment' => 'left',
        ],
        'customerBlock' => [
            'showBillingAddress' => true,
            'showShippingAddress' => true,
            'showContactPerson' => true,
        ],
        'documentDetails' => [
            'showDocumentNumber' => true,
            'showDocumentDate' => true,
            'showDueDate' => true,
        ],
        'itemsTable' => [
            'columns' => ['item', 'description', 'quantity', 'rate', 'tax', 'total'],
        ],
        'totals' => [
            'showSubtotal' => true,
            'showDiscount' => true,
            'showTax' => true,
            'showGrandTotal' => true,
        ],
        'footer' => [
            'showTerms' => true,
            'showNotes' => true,
            'showBankDetails' => true,
            'showSignature' => true,
            'contactPhone' => '',
            'contactAddress' => '',
            'contactEmail' => '',
            'contactWebsite' => '',
            'footerText' => 'Thank you for your business.',
        ],
    ];

    public function normalizeConfig(?array $config): array
    {
        $config = $config ?: [];

        return array_replace_recursive(self::DEFAULT_CONFIG, $config);
    }

    public function create(int $companyId, int $userId, array $data): DocumentTemplate
    {
        return DB::transaction(function () use ($companyId, $userId, $data) {
            $template = new DocumentTemplate($this->attributes($data));
            $template->company_id = $companyId;
            $template->created_by = $userId;
            $template->updated_by = $userId;
            $template->config_json = $this->normalizeConfig($data['config_json'] ?? []);

            $this->validateDefaultStatus($template);

            if ($template->is_default) {
                $this->clearDefault($companyId, $template->type);
            } elseif (!$this->hasDefault($companyId, $template->type)) {
                $template->is_default = true;
            }

            $template->save();

            return $template;
        });
    }

    public function update(DocumentTemplate $template, int $userId, array $data): DocumentTemplate
    {
        return DB::transaction(function () use ($template, $userId, $data) {
            $originalType = $template->type;
            $wasDefault = (bool) $template->is_default;
            $template->fill($this->attributes($data));
            $template->updated_by = $userId;
            $template->config_json = $this->normalizeConfig($data['config_json'] ?? $template->config_json);

            $this->validateDefaultStatus($template);

            if ($template->is_default) {
                $this->clearDefault($template->company_id, $template->type, $template->id);
            }

            $template->save();

            if ($originalType !== $template->type && !$this->hasDefault($template->company_id, $originalType)) {
                $this->firstActive($template->company_id, $originalType)?->update(['is_default' => true]);
            }

            if (!$this->hasDefault($template->company_id, $template->type)) {
                $replacement = $wasDefault && !$template->is_default
                    ? $this->firstActive($template->company_id, $template->type, $template->id)
                    : null;

                if ($replacement) {
                    $replacement->update(['is_default' => true]);
                } elseif ($template->status === DocumentTemplate::STATUS_ACTIVE) {
                    $template->forceFill(['is_default' => true])->save();
                }
            }

            return $template->refresh();
        });
    }

    public function duplicate(DocumentTemplate $template, int $userId): DocumentTemplate
    {
        return DB::transaction(function () use ($template, $userId) {
            $copy = $template->replicate();
            $copy->name = $this->copyName($template);
            $copy->is_default = false;
            $copy->status = DocumentTemplate::STATUS_INACTIVE;
            $copy->created_by = $userId;
            $copy->updated_by = $userId;
            $copy->save();

            return $copy;
        });
    }

    public function delete(DocumentTemplate $template): void
    {
        DB::transaction(function () use ($template) {
            $wasDefault = $template->is_default;
            $companyId = $template->company_id;
            $type = $template->type;
            $template->delete();

            if ($wasDefault) {
                $this->firstActive($companyId, $type)?->update(['is_default' => true]);
            }
        });
    }

    public function setDefault(DocumentTemplate $template): DocumentTemplate
    {
        if ($template->status !== DocumentTemplate::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'status' => __('Only active templates can be used as default.'),
            ]);
        }

        return DB::transaction(function () use ($template) {
            $this->clearDefault($template->company_id, $template->type, $template->id);
            $template->forceFill(['is_default' => true])->save();

            return $template->refresh();
        });
    }

    public function resolveForDocument(string $type, int $companyId, ?int $templateId): DocumentTemplate
    {
        if ($templateId) {
            $template = DocumentTemplate::query()
                ->forCompany($companyId)
                ->forType($type)
                ->active()
                ->find($templateId);

            if ($template) {
                return $template;
            }

            throw ValidationException::withMessages([
                'document_template_id' => __('The selected template is not available for this document type.'),
            ]);
        }

        $template = DocumentTemplate::query()
            ->forCompany($companyId)
            ->forType($type)
            ->active()
            ->where('is_default', true)
            ->first();

        return $template ?: $this->ensureDefault($companyId, $type);
    }

    public function ensureDefault(int $companyId, string $type): DocumentTemplate
    {
        $template = DocumentTemplate::query()
            ->forCompany($companyId)
            ->forType($type)
            ->active()
            ->where('is_default', true)
            ->first();

        if ($template) {
            return $template;
        }

        $template = DocumentTemplate::query()
            ->forCompany($companyId)
            ->forType($type)
            ->active()
            ->first();

        if ($template) {
            $this->setDefault($template);
            return $template->refresh();
        }

        return DocumentTemplate::create([
            'company_id' => $companyId,
            'name' => match ($type) {
                DocumentTemplate::TYPE_INVOICE => __('Standard Invoice'),
                DocumentTemplate::TYPE_PAYMENT => __('Standard Payment'),
                DocumentTemplate::TYPE_STATEMENT => __('Standard Customer Statement'),
                default => __('Standard Quotation'),
            },
            'type' => $type,
            'status' => DocumentTemplate::STATUS_ACTIVE,
            'is_default' => true,
            'primary_color' => company_setting('theme_color', $companyId) ?: '#10b981',
            'logo_url' => company_setting('logo_dark', $companyId) ?: company_setting('logo_light', $companyId),
            'watermark_url' => null,
            'config_json' => $type === DocumentTemplate::TYPE_STATEMENT
                ? array_replace_recursive(self::DEFAULT_CONFIG, ['itemsTable' => ['columns' => ['date', 'transaction', 'debit', 'credit', 'balance']]])
                : self::DEFAULT_CONFIG,
            'terms' => '',
            'notes' => '',
            'bank_details' => '',
            'signature_url' => '',
            'signature_text' => __('Authorized Signature'),
            'created_by' => auth()->id() ?: $companyId,
            'updated_by' => auth()->id() ?: $companyId,
        ]);
    }

    public function sampleDocument(string $type, ?DocumentTemplate $template = null): array
    {
        $template = $template ?: new DocumentTemplate([
            'name' => __('Sample Template'),
            'type' => $type,
            'primary_color' => '#10b981',
            'config_json' => self::DEFAULT_CONFIG,
            'terms' => __('Payment is due according to the agreed terms.'),
            'notes' => __('This is a sample preview.'),
            'bank_details' => __('Bank: Sample Bank') . "\n" . __('Account: 000-123456'),
            'signature_url' => '',
            'signature_text' => __('Authorized Signature'),
        ]);

        return [
            'type' => $type,
            'template' => $template->toArray(),
            'company' => [
                'name' => company_setting('company_name', creatorId()) ?: __('Your Company'),
                'address' => company_setting('company_address', creatorId()) ?: '120 Business Avenue',
                'city' => company_setting('company_city', creatorId()) ?: 'Colombo',
                'state' => company_setting('company_state', creatorId()) ?: '',
                'postal_code' => company_setting('company_zipcode', creatorId()) ?: '',
                'country' => company_setting('company_country', creatorId()) ?: 'Sri Lanka',
                'phone' => company_setting('company_telephone', creatorId()) ?: '+94 11 234 5678',
                'email' => company_setting('company_email', creatorId()) ?: 'accounts@example.com',
                'registration_number' => company_setting('registration_number', creatorId()) ?: 'PV 12345',
                'logo' => $template->logo_url,
            ],
            'customer' => [
                'name' => 'Northstar Trading',
                'contact_person' => 'Sample Customer',
                'email' => 'customer@example.com',
                'billing_address' => ['48 Lake Road', 'Colombo 05', 'Sri Lanka'],
                'shipping_address' => ['22 Warehouse Lane', 'Colombo 03', 'Sri Lanka'],
            ],
            'number' => match ($type) {
                DocumentTemplate::TYPE_INVOICE => 'SI-2026-06-001',
                DocumentTemplate::TYPE_PAYMENT => 'Payment#491',
                DocumentTemplate::TYPE_STATEMENT => __('Statement'),
                default => 'QT-2026-06-001',
            },
            'date' => now()->format('Y-m-d'),
            'due_date' => now()->addDays(14)->format('Y-m-d'),
            'payment_terms' => __('Net 14 Days'),
            'reference_number' => '-',
            'payment_mode' => __('Bank Transfer'),
            'bank_account' => '0152752070013',
            'subject' => $type === DocumentTemplate::TYPE_INVOICE ? __('Professional services') : __('Service proposal'),
            'notes' => __('Validity Period: This document is valid for 30 days from the date issued.'),
            'balance_due' => 1782.50,
            'items' => [
                ['item' => 'Consulting services', 'description' => 'Implementation and configuration', 'quantity' => 8, 'rate' => 125, 'tax' => 142.50, 'total' => 1092.50],
                ['item' => 'Annual support', 'description' => 'Priority support subscription', 'quantity' => 1, 'rate' => 600, 'tax' => 90, 'total' => 690],
            ],
            'totals' => ['subtotal' => 1600, 'discount' => 50, 'tax' => 232.50, 'grand_total' => 1782.50],
            'statement' => [
                'period_start' => now()->startOfMonth()->format('Y-m-d'),
                'period_end' => now()->format('Y-m-d'),
                'opening_balance' => 1250,
                'closing_balance' => 4750,
                'rows' => [
                    ['date' => now()->startOfMonth()->format('Y-m-d'), 'type' => 'invoice', 'number' => 'INV-000404', 'debit' => 9500, 'credit' => 0, 'running_balance' => 10750],
                    ['date' => now()->subDays(5)->format('Y-m-d'), 'type' => 'payment', 'number' => '344', 'debit' => 0, 'credit' => 6000, 'running_balance' => 4750],
                ],
            ],
        ];
    }

    public function customerStatementDocument(array $customer, array $statement, DocumentTemplate $template, int $companyId, ?string $startDate, ?string $endDate): array
    {
        return [
            'type' => DocumentTemplate::TYPE_STATEMENT,
            'template' => $template->toArray(),
            'company' => [
                'name' => company_setting('company_name', $companyId) ?: auth()->user()?->name ?: '',
                'address' => company_setting('company_address', $companyId),
                'city' => company_setting('company_city', $companyId),
                'state' => company_setting('company_state', $companyId),
                'postal_code' => company_setting('company_zipcode', $companyId),
                'country' => company_setting('company_country', $companyId),
                'phone' => company_setting('company_telephone', $companyId),
                'email' => company_setting('company_email', $companyId),
                'registration_number' => company_setting('registration_number', $companyId),
                'logo' => $template->logo_url ?: company_setting('logo_dark', $companyId) ?: company_setting('logo_light', $companyId),
            ],
            'customer' => [
                'name' => $customer['company_name'] ?: $customer['contact_person_name'] ?: __('Customer'),
                'contact_person' => $customer['contact_person_name'] ?? null,
                'email' => $customer['contact_person_email'] ?? null,
                'billing_address' => $this->addressLines($customer['billing_address'] ?? []),
                'shipping_address' => [],
            ],
            'number' => $customer['customer_code'] ?? __('Statement'),
            'date' => now()->format('Y-m-d'),
            'due_date' => '',
            'currency_code' => $statement['base_currency'] ?? null,
            'items' => [],
            'totals' => ['subtotal' => 0, 'discount' => 0, 'tax' => 0, 'grand_total' => (float) ($statement['closing_balance'] ?? 0)],
            'statement' => [
                'period_start' => $startDate,
                'period_end' => $endDate,
                'opening_balance' => (float) ($statement['opening_balance'] ?? 0),
                'closing_balance' => (float) ($statement['closing_balance'] ?? 0),
                'rows' => collect($statement['data'] ?? [])->map(fn ($row) => [
                    'date' => $row['date'] ?? null,
                    'type' => $row['type'] ?? '',
                    'number' => $row['number'] ?? '',
                    'debit' => (float) ($row['debit'] ?? 0),
                    'credit' => (float) ($row['credit'] ?? 0),
                    'running_balance' => (float) ($row['running_balance'] ?? 0),
                ])->values()->all(),
            ],
        ];
    }

    /**
     * Supplier statement in the statement template. The template's party block
     * is keyed "customer"; for this document it holds the supplier.
     */
    public function vendorStatementDocument(array $statement, DocumentTemplate $template, int $companyId, ?string $startDate, ?string $endDate): array
    {
        $vendor = (array) ($statement['vendor'] ?? []);
        $details = (array) ($statement['details'] ?? []);
        $document = $this->customerStatementDocument([
            'company_name' => $details['company_name'] ?? null,
            'contact_person_name' => $details['contact_person_name'] ?? ($vendor['name'] ?? null),
            'contact_person_email' => $details['contact_person_email'] ?? ($vendor['email'] ?? null),
            'billing_address' => $details['billing_address'] ?? [],
            'customer_code' => $details['vendor_code'] ?? null,
        ], $statement, $template, $companyId, $startDate, $endDate);
        $document['customer']['name'] = ($details['company_name'] ?? null) ?: ($vendor['name'] ?? __('Supplier'));
        $document['number'] = ($details['vendor_code'] ?? null) ?: __('Statement');
        $document['title'] = __('Supplier Statement');

        return $document;
    }

    public function documentFromModel(string $type, Model $document, DocumentTemplate $template): array
    {
        $companyId = (int) creatorId();
        $customerDetails = $document->customerDetails;
        $billing = $this->addressLines($customerDetails?->billing_address);
        $shipping = $this->addressLines($customerDetails?->shipping_address);

        return [
            'type' => $type,
            'template' => $template->toArray(),
            'company' => [
                'name' => company_setting('company_name', $companyId) ?: auth()->user()?->name ?: '',
                'address' => company_setting('company_address', $companyId),
                'city' => company_setting('company_city', $companyId),
                'state' => company_setting('company_state', $companyId),
                'postal_code' => company_setting('company_zipcode', $companyId),
                'country' => company_setting('company_country', $companyId),
                'phone' => company_setting('company_telephone', $companyId),
                'email' => company_setting('company_email', $companyId),
                'registration_number' => company_setting('registration_number', $companyId),
                'logo' => $template->logo_url
                    ?: company_setting('logo_dark', $companyId)
                    ?: company_setting('logo_light', $companyId),
            ],
            'customer' => [
                'name' => $customerDetails?->company_name ?: $document->customer?->name,
                'contact_person' => $customerDetails?->contact_person_name ?: $document->customer?->name,
                'email' => $customerDetails?->contact_person_email,
                'billing_address' => $billing,
                'shipping_address' => $shipping,
            ],
            'number' => $type === DocumentTemplate::TYPE_INVOICE
                ? ($document instanceof SalesInvoice ? $document->invoice_number : '')
                : ($document instanceof SalesQuotation ? $document->quotation_number : ''),
            'date' => $type === DocumentTemplate::TYPE_INVOICE
                ? optional($document->invoice_date)->format('Y-m-d')
                : optional($document->quotation_date)->format('Y-m-d'),
            'due_date' => optional($document->due_date)->format('Y-m-d'),
            'payment_terms' => $document->payment_terms,
            'subject' => $document->subject,
            'notes' => $document->notes,
            'terms' => $document instanceof SalesQuotation ? $document->terms : null,
            // Amounts are in the document currency; a foreign-currency document is printed in that currency.
            'currency_code' => $document->currency_code && $document->base_currency_code && strtoupper($document->currency_code) !== strtoupper($document->base_currency_code)
                ? strtoupper($document->currency_code)
                : null,
            'balance_due' => $type === DocumentTemplate::TYPE_INVOICE
                ? (float) ($document->balance_amount ?? $document->total_amount)
                : (float) $document->total_amount,
            'items' => $document->items->map(fn ($item) => [
                'item' => $item->product?->name ?: ($item->item_name ?: __('Item')),
                'description' => $item->description ?? '',
                'discount_type' => $item->discount_type ?? 'percentage',
                'discount_percentage' => (float) $item->discount_percentage,
                'discount' => (float) $item->discount_amount,
                'quantity' => (float) $item->quantity,
                'rate' => (float) $item->unit_price,
                'tax' => (float) $item->tax_amount,
                'has_tax' => $item->taxes->isNotEmpty() || (float) $item->tax_percentage > 0,
                'total' => (float) $item->total_amount,
            ])->values()->all(),
            'totals' => [
                'subtotal' => (float) $document->subtotal,
                'discount' => (float) $document->discount_amount,
                'tax' => (float) $document->tax_amount,
                'grand_total' => (float) $document->total_amount,
            ],
        ];
    }

    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'type' => $data['type'],
            'status' => $data['status'],
            'is_default' => (bool) ($data['is_default'] ?? false),
            'primary_color' => $data['primary_color'] ?? '#10b981',
            'logo_url' => $data['logo_url'] ?? null,
            'watermark_url' => $data['watermark_url'] ?? null,
            'terms' => $data['terms'] ?? null,
            'notes' => $data['notes'] ?? null,
            'bank_details' => $data['bank_details'] ?? null,
            'signature_url' => $data['signature_url'] ?? null,
            'signature_text' => $data['signature_text'] ?? null,
        ];
    }

    private function clearDefault(int $companyId, string $type, ?int $exceptId = null): void
    {
        DocumentTemplate::query()
            ->forCompany($companyId)
            ->forType($type)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->update(['is_default' => false]);
    }

    private function validateDefaultStatus(DocumentTemplate $template): void
    {
        if ($template->is_default && $template->status !== DocumentTemplate::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'is_default' => __('Only active templates can be set as default.'),
            ]);
        }
    }

    private function hasDefault(int $companyId, string $type): bool
    {
        return DocumentTemplate::query()
            ->forCompany($companyId)
            ->forType($type)
            ->where('is_default', true)
            ->exists();
    }

    private function firstActive(int $companyId, string $type, ?int $exceptId = null): ?DocumentTemplate
    {
        return DocumentTemplate::query()
            ->forCompany($companyId)
            ->forType($type)
            ->active()
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->oldest()
            ->first();
    }

    private function copyName(DocumentTemplate $template): string
    {
        $base = $template->name . ' Copy';
        $name = $base;
        $count = 2;

        while (DocumentTemplate::where('company_id', $template->company_id)->where('name', $name)->exists()) {
            $name = "{$base} {$count}";
            $count++;
        }

        return $name;
    }

    private function addressLines(mixed $address): array
    {
        if (is_string($address)) {
            $address = json_decode($address, true) ?: [];
        }

        if (!is_array($address)) {
            return [];
        }

        $countryCode = strtoupper((string) ($address['country_code'] ?? ''));
        if ($countryCode === '' && strtolower((string) ($address['country'] ?? '')) === 'qatar') $countryCode = 'QA';
        if ($countryCode === '' && in_array(strtolower((string) ($address['country'] ?? '')), ['saudi arabia', 'kingdom of saudi arabia'], true)) $countryCode = 'SA';

        $lines = [$address['name'] ?? null];
        if ($countryCode === 'QA' && !empty(array_filter([$address['zone_number'] ?? null, $address['street_number'] ?? null, $address['building_number'] ?? null]))) {
            $lines[] = !empty($address['qid_number']) ? __('QID No.').': '.$address['qid_number'] : null;
            $lines[] = !empty($address['zone_number']) ? __('Zone Number').': '.$address['zone_number'] : null;
            $lines[] = !empty($address['street_number']) ? __('Street Number').': '.$address['street_number'] : null;
            $lines[] = !empty($address['building_number']) ? __('Building Number').': '.$address['building_number'] : null;
        } elseif ($countryCode === 'SA' && !empty(array_filter([$address['building_number'] ?? null, $address['street_name'] ?? null, $address['district'] ?? null, $address['secondary_number'] ?? null]))) {
            $lines[] = !empty($address['saudi_identity_number']) ? __('National ID / Iqama No.').': '.$address['saudi_identity_number'] : null;
            $lines[] = trim(implode(' ', array_filter([$address['building_number'] ?? null, $address['street_name'] ?? null]))) ?: null;
            $lines[] = $address['district'] ?? null;
            $lines[] = $address['city'] ?? null;
            $lines[] = !empty($address['zip_code']) ? __('Postal Code').': '.$address['zip_code'] : null;
            $lines[] = !empty($address['secondary_number']) ? __('Secondary Number').': '.$address['secondary_number'] : null;
        } else {
            $lines[] = $address['address_line_1'] ?? null;
            $lines[] = $address['address_line_2'] ?? null;
            $lines[] = trim(implode(', ', array_filter([$address['city'] ?? null, $address['state'] ?? null]))) ?: null;
            $lines[] = $address['zip_code'] ?? null;
        }
        $lines[] = $address['country'] ?? null;

        return array_values(array_filter($lines));
    }
}
