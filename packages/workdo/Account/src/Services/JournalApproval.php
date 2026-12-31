<?php

namespace Workdo\Account\Services;

use App\Models\User;
use Workdo\Account\Models\JournalEntry;

/**
 * Finance phase 2, stage C3 (Shakir #7): approval of manual journals, decided by permission (like Odoo).
 *
 * A user with approve-journal-entries posts manual journals directly and is recorded as their approver. A user without
 * it can only save drafts; a user with the permission then approves or posts them. Editing a draft clears its approval.
 * Automatic journals (invoices, bills, payments) are not affected: their documents have their own approval.
 *
 * The rule is provisional: it applies only while the server lock for this key is open. While locked, manual journals
 * post as before and nothing needs approval. The old per-company switch (SETTING) is no longer read.
 */
class JournalApproval
{
    public const SETTING = 'journal_approval_enabled';

    public const PERMISSION = 'approve-journal-entries';

    /** Whether the approval rule applies at all (server lock for this key). */
    public static function active(): bool
    {
        return \App\Support\ProvisionalFeatures::keyAllowed(self::SETTING);
    }

    /** Kept for callers that ask per company; the rule is the same for every company now. */
    public static function enabled(?int $company = null): bool
    {
        return self::active();
    }

    /** True when a journal this user saves must wait for approval instead of posting. */
    public static function needsApproval(?User $user): bool
    {
        return self::active() && !($user?->can(self::PERMISSION));
    }

    /** Null when $user may approve $entry, otherwise the reason. Approvers may approve their own drafts. */
    public static function refusal(JournalEntry $entry, User $user): ?string
    {
        if (!$user->can(self::PERMISSION)) {
            return __('Permission denied');
        }
        if (!self::active()) {
            return __('Journal approval is off.');
        }
        if ($entry->entry_type !== 'manual' || !$entry->isDraft()) {
            return __('Only draft manual journals can be approved.');
        }
        if ($entry->approved_by) {
            return __('This journal is already approved.');
        }

        return null;
    }

    /** Null when $entry may be posted now by $poster, otherwise the reason. An approver posting it approves it. */
    public static function postRefusal(JournalEntry $entry, ?User $poster = null): ?string
    {
        if (!self::active() || $entry->approved_by || $poster?->can(self::PERMISSION)) {
            return null;
        }

        return __('This journal needs approval by a user with the approve journal entries permission before it can be posted.');
    }

    /** Draft journal still waiting for someone with the permission. */
    public static function waiting(JournalEntry $entry): bool
    {
        return self::active() && $entry->entry_type === 'manual' && $entry->isDraft() && !$entry->approved_by;
    }
}
