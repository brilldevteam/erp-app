<?php

namespace Workdo\Account\Http\Controllers;

use App\Models\DocumentTemplate;
use App\Services\DocumentTemplates\DocumentTemplateService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Workdo\Account\Models\Customer;
use Workdo\Account\Services\CustomerWorkspaceService;
use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Illuminate\Database\UniqueConstraintViolationException;
use Workdo\Account\Models\CustomerActivityLog;
use Workdo\Account\Models\StatementEmailLog;
use Workdo\Account\Services\StatementEmail;
use Workdo\Account\Services\StatementEmailSender;

class CustomerWorkspaceController extends Controller
{
    public function show(Request $request, Customer $customer, CustomerWorkspaceService $service)
    {
        $this->authorizeCustomer($customer);

        return Inertia::render('Account/Customers/Workspace', [
            'directory' => $service->directory($request, creatorId()),
            'workspace' => $service->workspace($customer, $request),
            'filters' => $request->only(['search', 'view', 'sort', 'direction', 'currency', 'portal', 'activity_from', 'type', 'status', 'start_date', 'end_date']),
        ]);
    }

    public function statementCsv(Request $request, Customer $customer, CustomerWorkspaceService $service)
    {
        $this->authorizeCustomer($customer);
        abort_unless(auth()->user()->can('view-customer-detail-report'), 403);
        $statement = $service->statementExport($customer, $request);

        return response()->streamDownload(function () use ($statement) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date', 'Type', 'Number', 'Debit', 'Credit', 'Running Balance']);
            foreach ($statement['data'] as $row) {
                fputcsv($output, [$row['date'], $row['type'], $row['number'], $row['debit'], $row['credit'], $row['running_balance']]);
            }
            fclose($output);
        }, 'customer-statement-' . $customer->customer_code . '.csv', ['Content-Type' => 'text/csv']);
    }

    public function statementPdf(Request $request, Customer $customer, CustomerWorkspaceService $workspace, DocumentTemplateService $templates)
    {
        $this->authorizeCustomer($customer);
        abort_unless(auth()->user()->can('print-customer-detail-report') || auth()->user()->can('view-customer-detail-report'), 403);

        $statement = $workspace->statementExport($customer, $request);
        $template = $templates->resolveForDocument(DocumentTemplate::TYPE_STATEMENT, creatorId(), null);

        return Inertia::render('Account/Customers/StatementPrint', [
            'customer' => $customer,
            'documentTemplate' => $template,
            'templateDocument' => $templates->customerStatementDocument(
                $customer->toArray(),
                $statement,
                $template,
                creatorId(),
                $request->string('start_date')->value() ?: null,
                $request->string('end_date')->value() ?: null,
            ),
        ]);
    }

    /** Company owner only: switch statement email on or off. Switching on needs the server lock open. */
    public function statementEmailSwitch(Request $request)
    {
        abort_unless(auth()->user()->type === 'company', 403);
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseEmailSwitchOn((bool) $data['enabled']);
        setSetting(StatementEmail::ENABLED, $data['enabled'] ? 'on' : 'off', creatorId());

        return back()->with('success', $data['enabled'] ? __('Statement email switched on.') : __('Statement email switched off.'));
    }

    /**
     * Ask for the statement to be emailed to the customer's contact email. It is sent after this page has been
     * returned (no queue worker). Nothing is sent while the feature is off or the email server lock is closed.
     */
    public function statementEmail(Request $request, Customer $customer, AuditTrail $audit)
    {
        $this->authorizeCustomer($customer);
        abort_unless(auth()->user()->can('print-customer-detail-report') || auth()->user()->can('view-customer-detail-report'), 403);
        if (!StatementEmail::enabled()) {
            return back()->with('error', ProvisionalFeatures::emailAllowed() ? __('Statement email is switched off for this company.') : ProvisionalFeatures::emailLockedMessage());
        }
        $data = $request->validate(['start_date' => 'nullable|date', 'end_date' => 'nullable|date|after_or_equal:start_date']);
        $recipient = StatementEmail::recipient($customer);
        if (!$recipient) {
            return back()->with('error', __('This customer has no valid contact email.'));
        }
        // One request per customer and period at a time: a double click does not send twice.
        $pending = StatementEmailLog::where('created_by', creatorId())->where('customer_id', $customer->user_id)
            ->where('start_date', $data['start_date'] ?? null)->where('end_date', $data['end_date'] ?? null)
            ->whereIn('status', ['requested', 'queued', 'sending', 'retrying'])->exists();
        if ($pending) {
            return back()->with('error', __('This statement is already waiting to be sent.'));
        }

        // The unique request key stops two clicks at the same moment (the check above cannot).
        $key = StatementEmailSender::requestKey((int) creatorId(), (int) $customer->user_id, $data['start_date'] ?? null, $data['end_date'] ?? null, $recipient);
        try {
            $log = $audit->created(fn () => StatementEmailLog::create([
                'created_by' => creatorId(), 'customer_id' => $customer->user_id, 'sent_by' => auth()->id(), 'recipient' => $recipient,
                'start_date' => $data['start_date'] ?? null, 'end_date' => $data['end_date'] ?? null, 'status' => 'requested', 'request_key' => $key,
            ]), 'email_requested');
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', __('This statement was just requested. Wait a few minutes before asking again.'));
        }
        CustomerActivityLog::create([
            'customer_id' => $customer->id, 'actor_id' => auth()->id(), 'created_by' => creatorId(), 'event_type' => 'statement.email_requested',
            'subject_type' => StatementEmailLog::class, 'subject_id' => $log->id, 'title' => __('Statement email requested for :email', ['email' => $recipient]),
            'metadata' => ['start_date' => $data['start_date'] ?? null, 'end_date' => $data['end_date'] ?? null], 'occurred_at' => now(),
        ]);
        app(StatementEmailSender::class)->afterResponse($log->id);

        return back()->with('success', __('The statement email to :email is requested. It is sent within a minute; its status is shown under Statement emails.', ['email' => $recipient]));
    }

    private function authorizeCustomer(Customer $customer): void
    {
        abort_unless(auth()->user()->can('manage-customers') || auth()->user()->can('view-customers'), 403);
        abort_unless((int) $customer->created_by === (int) creatorId(), 404);
        if (!auth()->user()->can('manage-any-customers')) {
            abort_unless(auth()->user()->can('manage-own-customers') && (int) $customer->creator_id === (int) auth()->id(), 403);
        }
    }
}
