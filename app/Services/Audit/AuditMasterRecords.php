<?php

namespace App\Services\Audit;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Workdo\Account\Models\BankAccount;

/**
 * The master records in the audit trail, in the same form as the documents in AuditDocuments. Two more lists are
 * possible: masked: columns of which only the last 4 digits are stored; hidden: columns of which only the fact of a
 * change is stored. company: the column with the company when it is not created_by.
 */
class AuditMasterRecords
{
    public static function definitions(Model $record): array
    {
        return [
            BankAccount::class => [
                'type' => 'bank_account',
                'number' => 'account_name',
                // current_balance is missing on purpose: the document that moves it has its own record.
                'fields' => ['account_name', 'bank_name', 'branch_name', 'account_type', 'currency_code', 'payment_gateway', 'opening_balance',
                    'swift_code', 'routing_number', 'is_active', 'gl_account_id'],
                'masked' => ['account_number', 'iban'],
            ],
            User::class => [
                'type' => 'user',
                'number' => 'name',
                'fields' => ['name', 'email', 'mobile_no', 'type', 'is_enable_login', 'is_disable'],
                'hidden' => ['password'],
                // The owner of a company is a user created by the superadmin.
                'company' => $record instanceof User && in_array($record->type, ['company', 'superadmin'], true) ? 'id' : 'created_by',
            ],
        ] + ($record instanceof Setting && AuditSettings::listed((string) $record->key) ? [
            Setting::class => ['type' => 'setting', 'number' => 'key', 'fields' => ['value']],
        ] : []);
    }
}
