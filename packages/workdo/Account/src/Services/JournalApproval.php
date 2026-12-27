<?php

namespace Workdo\Account\Services;

use App\Models\User;
use Workdo\Account\Models\JournalEntry;

/**
 * Finance phase 2, stage C3 (Shakir #7): optional approval of manual journals. When the company switches it on, a
 * manual journal is saved as a draft and can be posted only after a user with approve-journal-entries, who is not the
 * person who entered it, approves it. Editing a draft clears its approval. Automatic journals (invoices, bills,
 * payments) are not affected: their documents have their own approval.
 */
class JournalApproval
{
    public const SETTING = 'journal_approval_enabled';

    public static function enabled(?int $company = null): bool
    {
        // Provisional (C3): read through the server lock, so a stored "on" does nothing while FINANCE_PROVISIONAL_FEATURES is off.
        return \App\Support\ProvisionalFeatures::on(self::SETTING, $company ?? (int) creatorId());
    }

    /** Null when $user may approve $entry, otherwise the reason. */
    public static function refusal(JournalEntry $entry, User $user): ?string
    {
        if (!$user->can('approve-journal-entries')) {
            return __('Permission denied');
        }
        if ($entry->entry_type !== 'manual' || !$entry->isDraft()) {
            return __('Only draft manual journals can be approved.');
        }
        if ($entry->approved_by) {
            return __('This journal is already approved.');
        }
        if (in_array((int) $user->id, [(int) $entry->creator_id, (int) $entry->last_edited_by], true)) {
            return __('The person who entered or changed a journal cannot approve it.');
        }

        return null;
    }

    /** Null when $entry may be posted now, otherwise the reason. */
    public static function postRefusal(JournalEntry $entry): ?string
    {
        return self::enabled((int) $entry->created_by) && !$entry->approved_by
            ? __('Journal approval is on: this journal must be approved by another user before it can be posted.')
            : null;
    }
}
