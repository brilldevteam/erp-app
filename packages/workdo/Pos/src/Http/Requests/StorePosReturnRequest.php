<?php

namespace Workdo\Pos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePosReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The sale must belong to this company and still be a completed (not voided) sale.
        $sale = \Workdo\Pos\Models\Pos::where('created_by', creatorId())
            ->whereKey($this->input('original_pos_id'))
            ->first();

        if (!$sale || ($sale->status ?: 'completed') !== 'completed') {
            return false;
        }

        // A client can only return their own purchases.
        if (\Illuminate\Support\Facades\Auth::user()->type == 'client' && (int) $sale->customer_id !== (int) \Illuminate\Support\Facades\Auth::id()) {
            return false;
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'return_date' => 'required|date',
            'customer_id' => 'nullable|exists:users,id',
            'warehouse_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('warehouses', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'original_pos_id' => 'required|exists:pos,id',
            'reason' => 'nullable|string',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:product_service_items,id',
            'items.*.original_pos_item_id' => 'required|exists:pos_items,id',
            'items.*.return_quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.reason' => 'nullable|string'
        ];
    }
}
