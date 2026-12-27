# Finance G1: report and statement emails without a queue worker (Shakir #22, #65)

Branch `shakir-finance-phase1`. Written 2026-12-27. Local only until approved.

## 1. Where we are
- **Mail account:** every company already sends through the central super admin mailer (`SetConfigEmail`, `app/Helpers/Helper.php`). Live uses it today for Helpdesk emails, so no new mail server is needed.
- **Queue:** live has `QUEUE_CONNECTION=database` and **no queue worker**. Anything dispatched to a queue sits in `jobs`.
- **#65 customer statement email:** `CustomerWorkspaceController` (line 111) dispatches `SendCustomerStatementEmail` to the `emails` queue. The log row is `statement_email_logs` (queued, sending, sent, retrying, failed, cancelled). Switch `statement_email_enabled`, server-locked.
- **#22 scheduled report email:** the command `finance:send-report-schedules` (daily 06:00 in `routes/console.php`) inserts one `report_schedule_deliveries` row per recipient and day (unique key), then dispatches `SendScheduledReport` to the queue. The job checks recipient rights again at send time. Switch `report_schedules_enabled`, server-locked.
- **Working pattern on live:** `HelpdeskEmailService::sendAfterResponse()` sends in `app()->terminating()` after the page has been returned. It also retries up to 5 recent pending rows (2 minutes old or more, under the try limit, at most 1 day old). No worker and no cron.

## 2. Proposed behaviour
### G1a: statement email sent after the response (#65)
1. Replace the queue dispatch with a `StatementEmailSender::afterResponse($logId)` that runs the existing job's `handle()` in `app()->terminating()`. The rest stays the same: the claim on `queued`/`retrying`, the rights and lock check at send time, the status log and the 3-try limit.
2. Retry: on each new send, also retry up to 5 `retrying` rows of the same company, at least 5 minutes old and under 1 day old. A final failure is `failed` with the error shown in the statement log.
3. Duplicate guard: the existing claim update stops double sends. Add a guard against the same customer, same period and same recipient within 10 minutes; the second click is refused with a message.
4. The user sees "Statement email queued; it is sent within a minute" and the log status.

### G1b: scheduled reports sent without a worker (#22)
1. Trigger options, in order:
   - **(a) Cron (recommended):** one CloudPanel cron entry `* * * * * php artisan schedule:run` as the site user. The command then sends each delivery **directly** (no dispatch), one at a time, with the same claim, rights check and status.
   - **(b) Fallback without cron:** on an authenticated page request after 06:00 (company time), a `terminating` callback runs due schedules for that company only, under a cache lock (`Cache::lock('finance-report-schedules:'.$company, 600)`), at most once per company and day. Off unless cron is missing.
2. The command keeps its unique delivery key, so cron and the fallback never send the same report twice.
3. Retry: `retrying` deliveries are picked up on the next run (cron every minute, or the next page view), up to 3 tries, with a backoff of 1, 5 and 15 minutes from `updated_at`.
4. Large reports: each send has a time limit; a failure leaves the row `retrying`, not `sending`. A row stuck in `sending` for more than 15 minutes goes back to `retrying`.

### G1c: test send and status
1. A "Send test email" button on the schedule page sends the preview to the person clicking. It is allowed only while the switch is on, uses the same mailer, and records a delivery row with kind `test`.
2. Delivery and statement log pages show status, attempts, last error and sent time. Bank numbers are masked the same way as on the report.
3. Both switches stay off by default and server-locked (`FINANCE_PROVISIONAL_FEATURES`). Activation on live is a separate approval.

## 3. Tests (smoke, `phpunit.smoke.xml` only)
- Mail is faked (`Mail::fake()`). The statement email sends after the response with no job left in `jobs`. Retry, final failure and duplicate click are refused.
- The scheduled command sends directly with no dispatch. A recipient whose access was revoked after scheduling is skipped with a reason. Each recipient is sent only once per date across cron and the fallback (lock plus unique key). A stuck `sending` row is recovered.
- Switch off or lock off: nothing is sent, through direct routes, the command or the fallback.
- Company isolation: one company's runs never send another company's schedules. Test send goes only to the clicking user.
- Audit history for switch changes, test sends and schedule edits.

## 4. Live steps (after release and approval)
1. Choose cron (a) or fallback (b). For (a), add the CloudPanel cron entry as `brillcrew-dasherp`.
2. Switch on one company, send one test email, check `report_schedule_deliveries` and `statement_email_logs`.
3. Keep the provisional lock off for every other feature.

## 5. Open questions for review
- Cron versus page-request fallback: is (b) acceptable for scheduled mail, or must it need cron?
- Should statement emails attach the PDF as well as the Excel file (Zoho sends a PDF statement)?
- Time zone for "06:00": company setting or server time?

## 6. Revised after Codex review (2026-12-27)
The review found the after-response send in section 2 is not durable. These rules replace section 2 where they differ.

1. **One synchronous sender per kind.** `StatementEmailSender` and `ScheduledReportSender` hold the send logic now inside the two jobs. They count tries from the row's `attempts` column, not the queue's `attempts()`. Each send has a time limit and an attachment size limit. Before generating, the sender sets the recipient (or requester) as the acting user and restores the previous user afterwards. It calls `SetConfigEmail` for each company and resets the mail configuration between companies. The jobs stay as thin wrappers, for a future worker.
2. **Scheduled reports need cron.** The page-request fallback (2.G1b.1b) is dropped. Trigger: a CloudPanel cron entry as the site user, `* * * * * cd /home/brillcrew-dasherp/htdocs/dasherp.brillcrew.com && /usr/bin/php artisan schedule:run >> /dev/null 2>&1`. Check the PHP path on live first. The command sends directly (no dispatch), one delivery at a time.
3. **Time zone and catch-up.** The 06:00 run uses an explicit time zone (`Asia/Qatar`, or the company setting if one exists), not the UTC default. The command also sends due dates missed in the last 7 days. The unique `(schedule, date, recipient)` key means a date is never sent twice.
4. **Unknown outcome.** A row left in `sending` for more than 15 minutes becomes `unknown` and needs review: SMTP may have accepted it before the process died. It is never retried automatically. Only failures known to happen before SMTP accepted the message (building the report, connecting) become `retrying`. A user can resend an `unknown` row by hand, which creates a new attempt in the log.
5. **Statement duplicates.** Add a database unique key for the statement request (company, customer, period, recipient, 10-minute window bucket). A second click is refused. The claim update stays.
6. **Statuses tell the truth.** The customer activity says "statement email requested" when queued and "sent" only after success. Log states: requested, sending, sent, retrying, failed, skipped (access or switch, with the reason), unknown. SMTP errors are shortened and stripped of hosts, addresses and credentials before users see them. Logs are visible only inside the company. Retention: 12 months, then removed by the existing cleanup schedule.
7. **Send-time security.** Before generating, the sender re-checks: the company switch, the server lock, the recipient's company membership, the report's own permission (not only the broad report right), and for statements the requesting user's customer access. Scheduled reports are limited to an approved list. Provisional, group and payroll reports cannot be scheduled. Test sends go only to the clicking user, whatever recipients are saved. Statements that are too large or truncated (over the builder's row limit) are refused, not emailed. Bank masking and the Excel text guard stay server-side.
8. **Narrower server lock for email.** `FINANCE_PROVISIONAL_FEATURES` is global, so opening it for email would unlock every provisional feature. Add a separate environment lock, `FINANCE_EMAIL_DELIVERY` (default off), that both email switches need instead of the global lock. Opening it on live affects only these two emails.
9. **Formats.** Statements stay Excel, as built; adding a PDF is a separate request, not a silent change.

### Extra tests
Two statement clicks at the same time; cron and a manual command run at the same time; SMTP accepted then the process killed before `sent` (row becomes `unknown`, no resend); stale `sending`; direct run with no queue worker; missed-day catch-up and the 06:00 time zone; recipient right revoked after scheduling; switch or lock turned off after the claim; another company's ids; oversized and truncated attachments; formula and bank-number leaks in attachments; test send ignoring saved recipients; mail configuration restored between two companies; a controlled transport failure.

### References
Odoo 19 customer statements: https://www.odoo.com/documentation/19.0/applications/finance/accounting/payments/follow_up.html . Odoo mail FAQ (scheduled-action delivery): https://www.odoo.com/documentation/19.0/applications/general/email_communication/faq.html . Zoho Books scheduled reports: https://www.zoho.com/us/books/help/reports/manage-reports.html . Zoho Books customer statements: https://www.zoho.com/us/books/help/contacts/other-actions.html . These are workflow references only.

## 7. Built locally (2026-12-27)
- Lock: `FINANCE_EMAIL_DELIVERY` (config `provisional.email`, default off) controls both email switches; `FINANCE_PROVISIONAL_FEATURES` no longer does. Time zone `FINANCE_EMAIL_TIMEZONE` (default Asia/Qatar), send hour 06:00.
- Senders: `Account/Services/StatementEmailSender.php` and `DoubleEntry/Services/ScheduledReportSender.php`. Tries come from the row (3 tries, back-off 5 then 15 minutes), rows stuck in `sending` for 15 minutes become `unknown` and are never resent, errors are cleaned by `App\Support\MailErrorText`. Jobs are thin wrappers.
- Statements: sent after the page responds; migration `2026_12_27_000004_add_statement_email_request_key` adds a unique request key (10-minute window) so a double click is refused. Activity says "requested" first. Limits: 5,000 lines, 5 MB. The last 10 sends show on the statement tab.
- Scheduled reports: `finance:send-report-schedules` (3-day catch-up, never before the schedule existed) and the new `finance:send-statement-emails` (retries and cleanup) run every five minutes from `schedule:run`. Provisional, group, payroll and user-access reports cannot be scheduled; saved ones are skipped. "Send me a test email" goes only to the clicking user. Deliveries are kept 12 months.
- Tests: FinanceEmailDeliveryTest (9), ReportScheduleDeliveryTest (5), StatementEmailTest, ReportSchedulesTest; group run 43 tests, 609 assertions OK. tsc clean, build OK. 37 Arabic keys.
- Browser, locked (company 664): Report schedules shows "Finance emails are locked" and no test button; the customer statement tab shows no email button or switch.
- Live later: set `FINANCE_EMAIL_DELIVERY=true` only after approval, add the CloudPanel cron line from section 6, then switch each company on and use the test send.
