<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;

/**
 * Bank account numbers in names. Account, bank and GL names often carry the account number (for example
 * "1010 - Bank - 0123456789012"). The finance-report right alone does not show them: a user sees a bank-related
 * name in full only if they may see the bank account on the Bank Accounts page (any scope, or own scope when
 * they created every bank record on that GL account). Everyone else gets each run of 6 or more digits cut to
 * its last four; 4-digit account codes stay. Used by the finance reports and their drill-downs, so JSON, print
 * and Excel get the same text.
 */
class BankNameMask
{
    private ?array $creatorsByGl = null;

    public function text(?string $name, bool $full): string
    {
        $name = (string) $name;

        return $full ? $name : (string) preg_replace_callback('/\d{6,}/', fn ($m) => '••••'.substr($m[0], -4), $name);
    }

    public function canSeeAll(): bool
    {
        $user = auth()->user();

        return (bool) ($user && $user->can('manage-bank-accounts') && $user->can('manage-any-bank-accounts'));
    }

    /** May the user see this bank record (same any/own scope as the Bank Accounts page)? */
    public function canSeeBank(?int $creatorId): bool
    {
        if ($this->canSeeAll()) {
            return true;
        }
        $user = auth()->user();

        return (bool) ($user && $creatorId && $user->can('manage-bank-accounts') && $user->can('manage-own-bank-accounts')
            && $creatorId === (int) $user->id);
    }

    /** Is a GL account bank-related: linked to a bank record, or a cash account? */
    public function isBankGl(int $glId, bool $isCash = false): bool
    {
        return $isCash || isset($this->creatorsByGl()[$glId]);
    }

    /** Full GL name only if the user may see every bank record on it; a cash GL with no bank record needs any scope. */
    public function canSeeGl(int $glId): bool
    {
        if ($this->canSeeAll()) {
            return true;
        }
        $creators = $this->creatorsByGl()[$glId] ?? [];
        if ($creators === []) {
            return false;
        }
        foreach ($creators as $creator) {
            if (!$this->canSeeBank($creator)) {
                return false;
            }
        }

        return true;
    }

    /** The GL name for this user: masked when bank-related and not visible to them. */
    public function glName(int $glId, ?string $name, bool $isCash = false): string
    {
        return $this->text($name, !$this->isBankGl($glId, $isCash) || $this->canSeeGl($glId));
    }

    private function creatorsByGl(): array
    {
        if ($this->creatorsByGl === null) {
            $this->creatorsByGl = [];
            foreach (DB::table('bank_accounts')->where('created_by', creatorId())->whereNotNull('gl_account_id')
                ->get(['gl_account_id', 'creator_id']) as $bank) {
                $this->creatorsByGl[(int) $bank->gl_account_id][] = $bank->creator_id ? (int) $bank->creator_id : null;
            }
        }

        return $this->creatorsByGl;
    }
}
