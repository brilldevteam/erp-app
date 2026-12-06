<?php

namespace Workdo\LandingPage\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlanSelectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return !$this->user() || $this->user()->type === 'company';
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where(function ($query) {
                $query->where('status', true)->where(function ($query) {
                    $query->where('custom_plan', false)
                        ->orWhereIn('created_by', User::select('id')->where('type', 'superadmin'));
                });
            })],
            'price_type' => ['required', Rule::in(['monthly', 'yearly'])],
            'users' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'storage' => ['nullable', 'numeric', 'min:0', 'max:9536743'],
            'modules' => ['nullable', 'array', 'max:1000'],
            'modules.*' => ['string', 'max:255', 'distinct', Rule::exists('add_ons', 'module')
                ->where('is_enable', true)->where('for_admin', false)
                ->whereNotIn('module', User::$superadmin_activated_module)],
        ];
    }
}
