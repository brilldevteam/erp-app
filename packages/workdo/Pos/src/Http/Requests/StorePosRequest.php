<?php

namespace Workdo\Pos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\User;
use App\Models\Warehouse;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\Pos\Models\PosBillingCounter;

class StorePosRequest extends FormRequest
{
    /**
     * The sale is paid into the bank or cash account of the chosen billing counter.
     * The server reads it from the counter, so the browser cannot pick another account.
     */
    protected function prepareForValidation(): void
    {
        if (!$this->filled('billing_counter_id')) {
            return;
        }

        $counter = PosBillingCounter::where('created_by', creatorId())
            ->whereKey($this->input('billing_counter_id'))
            ->first();

        // The sale always uses the counter's own bank or cash account, never one sent by the browser.
        if ($counter) {
            $this->merge(['bank_account_id' => $counter->bank_account_id]);
        }
    }

    public function authorize(): bool
    {
        $tenantId = creatorId();
        $productIds = collect($this->input('items', []))
            ->pluck('id')
            ->filter(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) !== false)
            ->map(fn ($id) => (int) $id)
            ->unique();

        if ($productIds->isNotEmpty()
            && ProductServiceItem::where('created_by', $tenantId)->whereIn('id', $productIds)->count() !== $productIds->count()) {
            return false;
        }

        if ($this->filled('warehouse_id')
            && !Warehouse::where('created_by', $tenantId)->whereKey($this->input('warehouse_id'))->exists()) {
            return false;
        }

        return !$this->filled('customer_id')
            || User::query()->accountingCustomers($tenantId)->whereKey($this->input('customer_id'))->exists();
    }

    public function rules(): array
    {
        return [
            'customer_id' => 'nullable|exists:users,id',
            'warehouse_id' => 'required|exists:warehouses,id',
            'billing_counter_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('pos_billing_counters', 'id')->where(fn ($query) => $query->where('created_by', creatorId())->where('status', true))],
            'pos_date' => 'nullable|date',
            'kitchen_order_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('pos_kitchen_orders', 'id')->where(fn ($q) => $q->where('created_by', creatorId())->where('status', 'open'))],
            'kitchen_order_key' => ['required_with:kitchen_order_id', 'nullable', 'string', 'max:64'],
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:product_service_items,id',
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.price' => 'required|numeric|min:0',
            // Item discounts are worked out again on the server from the POS discount rules.
            'items.*.item_discount_value' => ['nullable', 'numeric', 'min:0'],
            'items.*.item_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => 'nullable|numeric|min:0',
            // Manual discount for the whole line, in money. Only staff with apply-pos-manual-discount may send one.
            'items.*.manual_discount' => ['nullable', 'numeric', 'min:0', function ($attribute, $value, $fail) {
                if ((float) $value > 0 && !$this->user()?->can('apply-pos-manual-discount')) {
                    $fail(__('You do not have permission to give a manual discount.'));
                }
            }],
            'items.*.tax_amount' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            // The sale is posted to this bank or cash account, so it is needed whenever accounting is on.
            'bank_account_id' => Module_is_active('Account')
                ? ['required', 'integer', \Illuminate\Validation\Rule::exists('bank_accounts', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))]
                : ['nullable'],
        ];
    }

    public function messages(): array
    {
        return [
            'billing_counter_id.required' => __('Please select a billing counter before creating POS.'),
            'billing_counter_id.integer' => __('Please select a billing counter before creating POS.'),
            'billing_counter_id.exists' => __('Please select one of your active billing counters.'),
            'bank_account_id.required' => __('This billing counter has no bank or cash account. Set one on the billing counter first.'),
            'bank_account_id.integer' => __('Choose the bank or cash account for this sale.'),
            'bank_account_id.exists' => __('Choose one of your bank or cash accounts for this sale.'),
        ];
    }
}
