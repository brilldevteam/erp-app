<?php

namespace Workdo\Account\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** A vendor's bank account. Finance phase 2, stage C2. Untrusted until another user trusts it. */
class VendorBankAccount extends Model
{
    protected $fillable = ['created_by', 'vendor_id', 'bank_name', 'account_name', 'account_number', 'iban', 'swift_code', 'currency_code', 'is_active', 'entered_by'];

    protected $casts = ['is_active' => 'boolean', 'trusted_at' => 'datetime'];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function trustedBy()
    {
        return $this->belongsTo(User::class, 'trusted_by');
    }

    public function enteredBy()
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function isTrusted(): bool
    {
        return $this->trusted_by !== null;
    }

    /** Last four characters only, for screens and reports. */
    public static function mask(?string $number): string
    {
        $number = preg_replace('/\s+/', '', (string) $number);

        return $number === '' ? '' : '••••'.mb_substr($number, -4);
    }
}
