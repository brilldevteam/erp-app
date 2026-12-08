<?php

namespace Workdo\PettyCashManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;


class PettyCashCategory extends Model
{
    use HasFactory, OpenToPerson;

    public const PERMISSION = 'petty-cash-categories';

    protected $fillable = [
        'name',
        'account_id',
        'creator_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'account_id' => 'integer',
        ];
    }

    /**
     * Accounts a category can post to: the same expense/asset accounts a bill line can use, plus any account a
     * category of this company already uses (the Zoho migration's Petty cash step keeps the account the money
     * was spent on, which may sit outside those ranges), so such a category can still be edited.
     * Empty when the Account module is not active, so categories still work without accounting.
     */
    public static function expenseAccountOptions()
    {
        if (!class_exists(\Workdo\Account\Models\ChartOfAccount::class) || !Module_is_active('Account')) {
            return collect();
        }

        $options = \Workdo\Account\Models\ChartOfAccount::billAccountOptions(creatorId());
        $usedIds = static::where('created_by', creatorId())->whereNotNull('account_id')->pluck('account_id')
            ->map(fn ($id) => (int) $id)->diff($options->pluck('id')->map(fn ($id) => (int) $id))->values();
        if ($usedIds->isEmpty()) {
            return $options;
        }

        return $options->concat(\Workdo\Account\Models\ChartOfAccount::where('created_by', creatorId())->whereIn('id', $usedIds)
            ->orderBy('account_code')->get(['id', 'account_code', 'account_name']))->values();
    }

    /** Validation rules for the category's account: required whenever accounting is active. */
    public static function accountRules(): array
    {
        $ids = static::expenseAccountOptions()->pluck('id')->all();

        return $ids === []
            ? ['nullable', 'integer']
            : ['required', 'integer', \Illuminate\Validation\Rule::in($ids)];
    }

    /** Expense account this category posts to (Account module). */
    public function account()
    {
        return $this->belongsTo(\Workdo\Account\Models\ChartOfAccount::class, 'account_id');
    }
}
