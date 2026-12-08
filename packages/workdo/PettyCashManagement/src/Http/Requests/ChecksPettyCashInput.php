<?php

namespace Workdo\PettyCashManagement\Http\Requests;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

trait ChecksPettyCashInput
{
    /** A person of this company. Somebody who manages only their own records can only ask for themself. */
    protected function personRule(string $permission, ?int $currentUserId = null): array
    {
        return ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($permission, $currentUserId) {
            if ($currentUserId !== null && (int) $value === $currentUserId) {
                return;
            }

            $allowed = Auth::user()->can('manage-any-' . $permission)
                ? (int) $value === (int) creatorId() || User::whereKey($value)->where('created_by', creatorId())->emp()->exists()
                : (int) $value === (int) Auth::id();

            if (!$allowed) {
                $fail(__('Choose a person from the list.'));
            }
        }];
    }

    protected function categoryRule(): array
    {
        return ['required', 'integer', Rule::exists('petty_cash_categories', 'id')->where('created_by', creatorId())];
    }

    protected function amountRule(): string
    {
        return 'required|numeric|gt:0|max:99999999.99';
    }
}
