<?php

namespace Workdo\Account\Services;

use App\Models\User;
use App\Support\MailErrorText;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;
use Workdo\Account\Mail\CustomerStatementMail;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\StatementEmailLog;

/**
 * Finance G1 (Shakir #22): sends one customer statement email without a queue worker.
 *
 * Live has no queue worker, so a request is sent after the page has been returned (afterResponse) and the
 * command finance:send-statement-emails (every 5 minutes, cron) retries failures and recovers stuck rows.
 *
 * Statuses: requested -> sending -> sent; a failure before the mail server accepted the message becomes
 * retrying (up to MAX_TRIES, then failed); skipped when a check fails (switch, access, address, size). A row left
 * in sending for STALE_MINUTES becomes unknown: the mail server may have accepted it before the process stopped,
 * so it is never resent automatically. Tries are counted from the row's own attempts column.
 */
class StatementEmailSender
{
    public const MAX_TRIES = 3;

    public const STALE_MINUTES = 15;

    /** Minutes to wait before the next try, after 1 and 2 failed tries. */
    public const BACKOFF = [1 => 5, 2 => 15];

    /** Statements with more lines than this are not emailed (download them instead). */
    public const MAX_LINES = 5000;

    public const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024;

    public function __construct(private StatementEmail $statements)
    {
    }

    /** Send after the response has been returned; also retries a few due rows of the same company. */
    public function afterResponse(int $logId): void
    {
        app()->terminating(function () use ($logId) {
            $company = (int) StatementEmailLog::whereKey($logId)->value('created_by');
            foreach ([$logId, ...$this->dueRetries($company, 5, $logId)] as $id) {
                try {
                    $this->send($id);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        });
    }

    /** Ids of retrying rows whose wait has passed (oldest first), optionally for one company. */
    public function dueRetries(?int $company = null, int $limit = 20, ?int $except = null): array
    {
        return StatementEmailLog::where('status', 'retrying')->where('attempts', '<', self::MAX_TRIES)
            ->when($company, fn ($q) => $q->where('created_by', $company))
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where('created_at', '>=', now()->subDay())
            ->orderBy('id')->limit($limit * 3)->get(['id', 'attempts', 'updated_at'])
            ->filter(fn ($log) => $log->updated_at <= now()->subMinutes(self::BACKOFF[(int) $log->attempts] ?? 15))
            ->take($limit)->pluck('id')->all();
    }

    /** Rows stuck in sending become unknown (never resent automatically). Returns how many. */
    public function recoverStale(): int
    {
        return StatementEmailLog::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => 'unknown', 'last_error' => __('Sending stopped before the result was saved. The email may or may not have been delivered: check with the customer before sending again.')]);
    }

    /** Send one row. Returns the status it ends in (or null when another process has it). */
    public function send(int $logId): ?string
    {
        $claimed = StatementEmailLog::whereKey($logId)->whereIn('status', ['requested', 'queued', 'retrying'])->where('attempts', '<', self::MAX_TRIES)
            ->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'last_error' => null, 'updated_at' => now()]);
        if (!$claimed) {
            return null;
        }
        $log = StatementEmailLog::findOrFail($logId);
        $customer = Customer::where('user_id', $log->customer_id)->where('created_by', $log->created_by)->first();

        $refusal = $this->refusal($log, $customer);
        if ($refusal) {
            $log->update(['status' => 'skipped', 'last_error' => $refusal]);

            return 'skipped';
        }

        $previous = Auth::user();
        try {
            $mail = $this->statements->build($customer, $log->start_date?->toDateString(), $log->end_date?->toDateString());
            if ($mail['lines'] > self::MAX_LINES) {
                $log->update(['status' => 'skipped', 'last_error' => __('The statement has :count lines, more than :max: download it instead of emailing it.', ['count' => $mail['lines'], 'max' => self::MAX_LINES])]);

                return 'skipped';
            }
            if (strlen($mail['attachment']) > self::MAX_ATTACHMENT_BYTES) {
                $log->update(['status' => 'skipped', 'last_error' => __('The statement file is too large to email: download it instead.')]);

                return 'skipped';
            }
            SetConfigEmail((int) $log->created_by);
            Mail::to($log->recipient)->send(new CustomerStatementMail(
                (object) ['from' => config('mail.from.name'), 'subject' => $mail['subject'], 'content' => $mail['html']],
                (int) $log->created_by, $mail['attachment_name'], $mail['attachment'],
            ));
            $log->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null]);

            return 'sent';
        } catch (Throwable $exception) {
            $final = (int) $log->attempts >= self::MAX_TRIES;
            $log->update(['status' => $final ? 'failed' : 'retrying', 'last_error' => MailErrorText::clean($exception->getMessage())]);
            report($exception);

            return $log->status;
        } finally {
            $previous ? Auth::setUser($previous) : Auth::forgetGuards();
        }
    }

    /** Why the row must not be sent now, read again at send time; null when it may be sent. */
    private function refusal(StatementEmailLog $log, ?Customer $customer): ?string
    {
        if (!StatementEmail::enabled((int) $log->created_by)) {
            return __('Statement email is switched off or locked on this server.');
        }
        if (!$customer) {
            return __('The customer no longer exists.');
        }
        if (StatementEmail::recipient($customer) !== $log->recipient) {
            return __('The customer\'s email address has changed.');
        }
        $requester = $log->sent_by ? User::find($log->sent_by) : null;
        if (!$requester || !$this->mayEmail($requester, $customer)) {
            return __('The person who asked for this email no longer has access to the customer or its statement.');
        }

        return null;
    }

    /** The same rights the Email statement button needs, checked for the person who asked. */
    public function mayEmail(User $user, Customer $customer): bool
    {
        $company = (int) $customer->created_by;
        if ((int) $user->id !== $company && (int) $user->created_by !== $company) {
            return false;
        }
        if ((int) ($user->is_disable ?? 0) === 1) {
            return false;
        }
        if (!($user->can('manage-customers') || $user->can('view-customers'))) {
            return false;
        }
        if (!($user->can('print-customer-detail-report') || $user->can('view-customer-detail-report'))) {
            return false;
        }
        if (!$user->can('manage-any-customers')) {
            return $user->can('manage-own-customers') && (int) $customer->creator_id === (int) $user->id;
        }

        return true;
    }

    /** The request key for one customer, period and recipient in the current 10-minute window. */
    public static function requestKey(int $company, int $customerUserId, ?string $start, ?string $end, string $recipient): string
    {
        return hash('sha256', implode('|', [$company, $customerUserId, $start ?? '', $end ?? '', strtolower($recipient), intdiv(time(), 600)]));
    }
}
