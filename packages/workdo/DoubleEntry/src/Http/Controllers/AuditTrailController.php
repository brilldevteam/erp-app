<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Audit\AuditPresenter;
use App\Services\Audit\AuditReportQuery;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\AccountingReportExcelExportService;

/** Who created, changed, approved or deleted each record, and when. AuditReportQuery checks the permission and the company. */
class AuditTrailController extends Controller
{
    /** The browser draws the PDF, so it takes fewer records than the Excel file. */
    public const PDF_LIMIT = 1000;

    private const PDF_TEXT = 1200;

    /** A cell of an Excel file holds 32,767 characters. */
    private const EXCEL_TEXT = 32000;

    public function __construct(private AuditPresenter $words, private AuditTrail $audit) {}

    public function index()
    {
        $query = $this->query();
        $options = fn (array $names) => collect($names)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => $label])->sortBy('label')->values();

        return Inertia::render('DoubleEntry/AuditTrail/Index', [
            'users' => $options($query->users()->all()),
            'types' => $options($query->types()->mapWithKeys(fn ($type) => [$type => $this->words->type($type)])->all()),
            'actions' => $options(AuditPresenter::actions()),
            'sources' => $options(AuditPresenter::sources()),
            'seesSalaries' => $query->seesSalaries(),
        ]);
    }

    public function list(Request $request)
    {
        $query = $this->query();
        $page = $query->page($this->filters($request), (int) $request->input('page', 1));
        $acting = $query->actingUsers($page->items());

        return response()->json([
            'rows' => array_map(fn (AuditLog $log) => $this->row($log, $acting), $page->items()),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'from' => $page->firstItem() ?? 0, 'to' => $page->lastItem() ?? 0],
        ]);
    }

    /** One record with its old and new values. Opening a salary record is recorded. */
    public function show(int $id)
    {
        $query = $this->query();
        $log = $query->find($id) ?? abort(404);
        if ($log->is_restricted && $log->document_type !== 'audit_trail') {
            $this->audit->summary('audit_trail', $query->companyId(), $log->id, $log->document_number, 'opened', ['record_type' => $log->document_type], restricted: true);
        }

        return response()->json($this->row($log, $query->actingUsers([$log])) + [
            'document_type' => $log->document_type,
            'document_id' => $log->document_id,
            'batch_id' => $log->batch_id,
            'batch_count' => $query->page(['batch_id' => $log->batch_id])->total(),
            'has_old' => $log->old_values !== null,
            'has_new' => $log->new_values !== null,
            'changes' => $this->words->changes($log, $query->names($log)),
        ]);
    }

    public function print(Request $request)
    {
        return Inertia::render('DoubleEntry/AuditTrail/Print', $this->export($request, 'pdf', self::PDF_LIMIT, self::PDF_TEXT));
    }

    public function excel(Request $request, AccountingReportExcelExportService $exporter)
    {
        $data = $this->export($request, 'excel', AuditReportQuery::EXPORT_LIMIT, self::EXCEL_TEXT);
        $head = array_column($data['filters'], 'value', 'label') + array_filter([__('Note') => implode("\n", $data['notes'])]);
        $path = $exporter->create(__('Audit Trail'), $head, $data['columns'], $data['rows'], textOnly: true);

        return response()->download($path, 'audit-trail-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** The content of a file. Every export is recorded with its filters. */
    private function export(Request $request, string $format, int $limit, int $textLimit): array
    {
        $query = $this->query();
        $filters = $this->filters($request);
        $timezone = $filters['timezone'] ?? config('app.timezone');
        $rows = [];
        foreach ($query->export($filters, $limit)->chunk(500) as $logs) {
            $acting = $query->actingUsers($logs);
            foreach ($logs as $log) {
                $row = $this->row($log, $acting);
                $texts = $this->words->texts($log, $query->names($log), $textLimit);
                $rows[] = [
                    $log->created_at->setTimezone($timezone)->format('Y-m-d H:i:s'),
                    $row['user'].($row['acting'] ? " ({$row['acting']})" : ''),
                    $row['type'], $row['number'] ?? '', $row['action'], $row['source'], $texts['old'], $texts['new'],
                ];
            }
        }
        $this->audit->summary('audit_trail', $query->companyId(), 0, null, 'exported', ['format' => $format, 'records' => count($rows)] + $filters);

        $notes = [];
        if ($query->exceedsExportLimit($filters, $limit)) {
            $notes[] = __('Only the newest :count records are in this file. Choose a shorter period to get the rest.', ['count' => number_format($limit)]);
        }
        if (!$query->seesSalaries()) {
            $notes[] = __('Salary and payroll records are not shown, because you do not have the permission for payroll.');
        }

        return [
            'columns' => [__('Date and Time'), __('User'), __('Record Type'), __('Number or Name'), __('Action'), __('Source'), __('Old Value'), __('New Value')],
            'rows' => $rows,
            'filters' => $this->described($query, $filters, $timezone),
            'notes' => $notes,
        ];
    }

    /** The filters in words, for the head of a file. */
    private function described(AuditReportQuery $query, array $filters, string $timezone): array
    {
        $shown = match (true) {
            isset($filters['batch_id']) => __('One import or request'),
            isset($filters['document_id']) => __('History of one record'),
            default => null,
        };
        $words = array_filter([
            __('Period') => isset($filters['from']) || isset($filters['to']) ? ($filters['from'] ?? '…').' '.__('to').' '.($filters['to'] ?? '…') : __('All dates'),
            __('Shown') => $shown,
            __('User') => isset($filters['user_id']) ? ($query->users()[$filters['user_id']] ?? '#'.$filters['user_id']) : null,
            __('Record Type') => isset($filters['type']) ? $this->words->type($filters['type']) : null,
            __('Action') => isset($filters['action']) ? $this->words->action($filters['action']) : null,
            __('Number or Name') => $filters['number'] ?? null,
            __('Source') => isset($filters['source']) ? $this->words->source($filters['source']) : null,
            __('Timezone') => $timezone,
        ]);

        return array_map(fn ($label, $value) => ['label' => $label, 'value' => $value], array_keys($words), $words);
    }

    private function row(AuditLog $log, array $acting): array
    {
        return [
            'id' => $log->id,
            'at' => $log->created_at->toIso8601String(),
            'user' => $log->user_name ?: __('System'),
            'acting' => $log->impersonator_id ? __('Logged in by :name', ['name' => $acting[$log->impersonator_id] ?? '#'.$log->impersonator_id]) : null,
            'type' => $this->words->type($log->document_type),
            'number' => $log->document_number,
            'action' => $this->words->action($log->action),
            'action_key' => $log->action,
            'source' => $this->words->source($log->source),
            'restricted' => $log->is_restricted,
        ];
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'user_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'max:50', 'required_with:document_id'],
            'action' => ['nullable', 'string', 'max:30'],
            'number' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', Rule::in(array_keys(AuditPresenter::sources()))],
            'document_id' => ['nullable', 'integer'],
            'batch_id' => ['nullable', 'uuid'],
            'timezone' => ['nullable', 'timezone'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        return array_filter(array_diff_key($data, ['page' => 1]), fn ($value) => $value !== null && $value !== '');
    }

    private function query(): AuditReportQuery
    {
        return new AuditReportQuery(Auth::user());
    }
}
