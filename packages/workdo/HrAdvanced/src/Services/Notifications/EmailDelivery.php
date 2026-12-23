<?php

namespace Workdo\HrAdvanced\Services\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;
use Workdo\HrAdvanced\Mail\HrAlertMail;

/**
 * E-mail copy of an in-app alert. Called by the code that creates the alert row, once per new row, to the same user.
 *
 * Rules: never throws and never blocks (every step is inside try/catch, short SMTP timeout, no queue); sends nothing unless HR switched
 * e-mail on for the company and for that kind (NotificationSettings); when the platform mailer is not set up it skips and logs once per
 * process; content is bilingual and carries only employee name + number, the item name, a date and a link (no document numbers, QID,
 * passport, salary, loan amounts, medical or sick-leave comments).
 *
 * Mail mechanism: the ERP sends every company's mail through the central (super admin) SMTP set by the global helper SetConfigEmail($companyId)
 * (company name as sender name, company e-mail as reply-to). We call that helper, then Mail::to()->send().
 *
 * facts: employee_id? (Hrm employee id of this company), number?, detail_en?, detail_ar?, link? (absolute url; default the alerts page).
 */
class EmailDelivery
{
    /** kind => [English title, Arabic title] */
    public const TITLES = [
        'document_expiry' => ['A document is about to expire', 'مستند على وشك الانتهاء'],
        'approval_waiting' => ['An approval is waiting for you', 'طلب موافقة بانتظارك'],
        'approval_escalated' => ['An approval has been escalated to you', 'تم تصعيد طلب موافقة إليك'],
        'leave_due_back' => ['An employee is due back from leave', 'موظف يقترب موعد عودته من الإجازة'],
        'leave_overdue' => ['An employee has not returned from leave', 'موظف لم يعد من الإجازة'],
        'clearance_overdue' => ['An exit clearance task is overdue', 'مهمة إخلاء طرف متأخرة'],
        'contract_ending' => ['An employment contract is ending soon', 'عقد عمل ينتهي قريبا'],
        'probation_ending' => ['An employee probation period is ending soon', 'فترة تجربة موظف على وشك الانتهاء'],
    ];

    /** Tests may replace the mail set-up (return true = ready). Default: SetConfigEmail + a host check. */
    public static ?\Closure $configurator = null;

    private static array $loggedNotReady = [];

    /** Sends one alert e-mail when e-mail is enabled for the company and kind, and the push copy when push is enabled. @return bool true when the e-mail was handed to the mailer */
    public static function notify(int $companyId, string $kind, ?int $userId, array $facts = []): bool
    {
        // The push copy of the same alert (its own switches, never throws).
        PushDelivery::notify($companyId, $kind, $userId, $facts);

        try {
            if (!$userId || !isset(self::TITLES[$kind]) || !NotificationSettings::kindEnabled($companyId, $kind)) {
                return false;
            }
            $user = User::where(fn ($q) => $q->where('id', $companyId)->orWhere('created_by', $companyId))->where('is_disable', 0)->find($userId);
            if (!$user) {
                return false;
            }

            return self::deliver($companyId, $user, self::content($companyId, $kind, $facts)) === 'sent';
        } catch (Throwable $e) {
            self::logOnce('error:' . $companyId, 'HR Advanced alert e-mail failed: ' . $e->getMessage());

            return false;
        }
    }

    /** Test e-mail to the signed-in user (ignores the switches so HR can check the mail set-up). @return string sent|not_configured|no_email|failed */
    public static function sendTest(int $companyId, User $user): string
    {
        try {
            return self::deliver($companyId, $user, [
                'title_en' => 'HR Advanced test e-mail', 'title_ar' => 'رسالة تجريبية من الموارد البشرية المتقدمة',
                'detail_en' => 'If you can read this, alert e-mails work for your company.', 'detail_ar' => 'إذا وصلتك هذه الرسالة فإن رسائل التنبيه تعمل لشركتك.',
                'link' => route('hra.alerts.index'),
            ]);
        } catch (Throwable $e) {
            return 'failed';
        }
    }

    /** @return string sent|not_configured|no_email|failed */
    private static function deliver(int $companyId, User $user, array $content): string
    {
        try {
            if (!filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                return 'no_email';
            }
            if (!self::mailReady($companyId)) {
                self::logOnce('config:' . $companyId, 'HR Advanced alert e-mails are switched on but the mailer is not set up; e-mails are skipped.');

                return 'not_configured';
            }
            Mail::to($user->email)->send(new HrAlertMail($content['title_en'] . ' / ' . $content['title_ar'], $content));

            return 'sent';
        } catch (Throwable $e) {
            self::logOnce('error:' . $companyId, 'HR Advanced alert e-mail failed: ' . $e->getMessage());

            return 'failed';
        }
    }

    private static function mailReady(int $companyId): bool
    {
        if (self::$configurator) {
            return (bool) (self::$configurator)($companyId);
        }
        if (!function_exists('SetConfigEmail') || SetConfigEmail($companyId) !== true) {
            return false;
        }
        $driver = (string) config('mail.default');
        if ($driver === 'smtp') {
            if (blank(config('mail.mailers.smtp.host'))) {
                return false;
            }
            config(['mail.mailers.smtp.timeout' => 8]); // short: a dead mail server must not hold up the alert
        }

        return $driver !== '';
    }

    private static function content(int $companyId, string $kind, array $facts): array
    {
        [$en, $ar] = self::TITLES[$kind];

        return [
            'title_en' => $en, 'title_ar' => $ar, 'employee' => self::employeeLabel($companyId, $facts['employee_id'] ?? null),
            'number' => $facts['number'] ?? null, 'detail_en' => $facts['detail_en'] ?? null, 'detail_ar' => $facts['detail_ar'] ?? null,
            'link' => $facts['link'] ?? route('hra.alerts.index'),
        ];
    }

    /** "Name (EMP-1)" or null; the employee must belong to the company. */
    public static function employeeLabel(int $companyId, $employeeId): ?string
    {
        if (!$employeeId) {
            return null;
        }
        $row = DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.id', $employeeId)->where('e.created_by', $companyId)->first(['e.employee_id as no', 'u.name']);

        return $row ? trim(($row->name ?: '') . ' (' . $row->no . ')') : null;
    }

    private static function logOnce(string $key, string $message): void
    {
        if (isset(self::$loggedNotReady[$key])) {
            return;
        }
        self::$loggedNotReady[$key] = true;
        try {
            Log::warning($message);
        } catch (Throwable) {
        }
    }
}
