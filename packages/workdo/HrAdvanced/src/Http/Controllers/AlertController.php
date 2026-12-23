<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * My document alerts: the hra:document-alerts rows addressed to the signed-in user (any signed-in member of the company, so
 * an employee or a superior can see theirs without HR permissions). Nothing here shows document numbers.
 *
 * index GET  hra.alerts.index -> Inertia 'HrAdvanced/Alerts/Index'
 *   props: alerts: Array<{id, document_id, employee_id, employee_no, employee_name|null, type_name_en, type_name_ar|null, expiry_date|null,
 *            days_to_expiry|null, status, threshold_days (90|60|30|0 ...), recipient_type: hr|employee|superior, sent_at, read_at|null}> (latest 100),
 *          unread: int
 *   Release 4 additions (the props above are unchanged):
 *   work_alerts: Array<{id, kind: clearance_overdue|contract_end|probation_end|loan_arrears|exit_clearance_due, employee_id, employee_no, employee_name|null, source_type, source_id,
 *            recipient_type: hr|employee|superior|department_head, threshold_key (overdue|d30|m2), payload: object (clearance_overdue {exit_case_id, task_title, section|null, due_date};
 *            contract_end {document_id, expiry_date}; probation_end {probation_end_date}; loan_arrears {loan_id, sequence, due_month, amount (masked "****" without view-hra-sensitive-data)}),
 *            route (hra.exits.show|hra.employees.show|hra.loans.show), route_params ({case}|{employee}|{loan}), sent_at, read_at|null}> (latest 100 addressed to me),
 *          work_unread: int (unread work alerts), unread_total: int (unread document + work alerts)
 * read  POST hra.alerts.read  body: id? (one alert; none = mark all mine as read, document and work alerts), type? (document|work: which table id refers to; default document)
 */
class AlertController extends HrAdvancedController
{
    public function index()
    {
        $cid = $this->cid();
        $rows = DB::table('hra_document_alerts as a')
            ->join('hra_documents as d', 'd.id', '=', 'a.document_id')
            ->join('hra_document_types as t', 't.id', '=', 'd.document_type_id')
            ->join('employees as e', 'e.id', '=', 'a.employee_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('a.created_by', $cid)->where('a.recipient_user_id', Auth::id())
            ->orderByDesc('a.sent_at')->orderByDesc('a.id')->limit(100)
            ->get(['a.id', 'a.document_id', 'a.employee_id', 'e.employee_id as employee_no', 'u.name as employee_name', 't.name_en as type_name_en',
                't.name_ar as type_name_ar', 'd.expiry_date', 'a.threshold_days', 'a.recipient_type', 'a.sent_at', 'a.read_at']);

        return Inertia::render('HrAdvanced/Alerts/Index', [
            'alerts' => $rows->map(function ($r) {
                $days = $r->expiry_date ? (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($r->expiry_date)->startOfDay(), false) : null;

                return [
                    'id' => $r->id, 'document_id' => $r->document_id, 'employee_id' => $r->employee_id, 'employee_no' => $r->employee_no,
                    'employee_name' => $r->employee_name, 'type_name_en' => $r->type_name_en, 'type_name_ar' => $r->type_name_ar,
                    'expiry_date' => $r->expiry_date ? substr((string) $r->expiry_date, 0, 10) : null, 'days_to_expiry' => $days,
                    'status' => HrDocument::statusForDays($days), 'threshold_days' => (int) $r->threshold_days, 'recipient_type' => $r->recipient_type,
                    'sent_at' => substr((string) $r->sent_at, 0, 19), 'read_at' => $r->read_at ? substr((string) $r->read_at, 0, 19) : null,
                ];
            }),
            'unread' => $unreadDocuments = DB::table('hra_document_alerts')->where('created_by', $cid)->where('recipient_user_id', Auth::id())->whereNull('read_at')->count(),
            'work_alerts' => $this->workAlerts($cid),
            'work_unread' => $unreadWork = DB::table('hra_work_alerts')->where('created_by', $cid)->where('recipient_user_id', Auth::id())->whereNull('read_at')->count(),
            'unread_total' => $unreadDocuments + $unreadWork,
        ]);
    }

    public function read()
    {
        request()->validate(['id' => ['nullable', 'integer'], 'type' => ['nullable', 'in:document,work']]);
        $id = request('id');
        $type = request('type', 'document');
        foreach (['document' => 'hra_document_alerts', 'work' => 'hra_work_alerts'] as $kind => $table) {
            // One alert: only the table its id belongs to. No id: every unread alert of mine in both tables.
            if ($id && $type !== $kind) {
                continue;
            }
            DB::table($table)->where('created_by', $this->cid())->where('recipient_user_id', Auth::id())->whereNull('read_at')
                ->when($id, fn ($q, $one) => $q->where('id', $one))->update(['read_at' => now()]);
        }

        return back();
    }

    /** Work alerts addressed to me; links are route names, amounts are masked without the sensitive permission. */
    private function workAlerts(int $cid): array
    {
        $sensitive = SensitiveDataMasker::canView();
        $rows = DB::table('hra_work_alerts as a')->join('employees as e', 'e.id', '=', 'a.employee_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('a.created_by', $cid)->where('a.recipient_user_id', Auth::id())
            ->orderByDesc('a.sent_at')->orderByDesc('a.id')->limit(100)
            ->get(['a.id', 'a.kind', 'a.employee_id', 'e.employee_id as employee_no', 'u.name as employee_name', 'a.source_type', 'a.source_id', 'a.recipient_type',
                'a.threshold_key', 'a.payload', 'a.sent_at', 'a.read_at']);

        return $rows->map(function ($r) use ($sensitive) {
            $payload = json_decode((string) $r->payload, true) ?: [];
            if (isset($payload['amount']) && !$sensitive) {
                $payload['amount'] = SensitiveDataMasker::mask($payload['amount']);
            }
            [$route, $params] = match ($r->kind) {
                'clearance_overdue' => ['hra.exits.show', ['case' => $payload['exit_case_id'] ?? null]],
                'loan_arrears' => ['hra.loans.show', ['loan' => $payload['loan_id'] ?? null]],
                default => ['hra.employees.show', ['employee' => (int) $r->employee_id]],
            };

            return [
                'id' => $r->id, 'kind' => $r->kind, 'employee_id' => $r->employee_id, 'employee_no' => $r->employee_no, 'employee_name' => $r->employee_name,
                'source_type' => $r->source_type, 'source_id' => $r->source_id, 'recipient_type' => $r->recipient_type, 'threshold_key' => $r->threshold_key,
                'payload' => (object) $payload, 'route' => $route, 'route_params' => $params,
                'sent_at' => substr((string) $r->sent_at, 0, 19), 'read_at' => $r->read_at ? substr((string) $r->read_at, 0, 19) : null,
            ];
        })->values()->all();
    }
}
