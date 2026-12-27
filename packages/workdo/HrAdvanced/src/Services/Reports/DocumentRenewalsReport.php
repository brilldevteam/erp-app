<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;

/** Document renewals done (new versions created in the period) and due (current documents expiring in the period), by document type. */
class DocumentRenewalsReport extends AbstractReport
{
    public function key(): string
    {
        return 'document_renewals';
    }

    public function title(): string
    {
        return __('Document renewals');
    }

    public function titleAr(): string
    {
        return 'تجديد المستندات';
    }

    public function permission(): string
    {
        return 'view-hra-documents';
    }

    public function defaultRange(): ?array
    {
        return ['from' => now()->startOfYear()->toDateString(), 'to' => now()->addDays(90)->toDateString()];
    }

    public function run(int $companyId, User $user, array $filters): array
    {
        [$from, $to] = [$filters['date_from'], $filters['date_to']];
        $docs = fn () => $this->employees($companyId, $user, $filters)
            ->join('hra_documents as d', function ($join) use ($companyId) {
                $join->on('d.employee_id', '=', 'e.id')->where('d.created_by', '=', $companyId);
            })
            ->join('hra_document_types as t', function ($join) use ($companyId) {
                $join->on('t.id', '=', 'd.document_type_id')->where('t.created_by', '=', $companyId);
            });

        $renewed = $docs()->whereNotNull('d.supersedes_id')->whereBetween('d.created_at', [$this->startOfDay($from), $this->endOfDay($to)])
            ->selectRaw('t.id as tid, count(*) as c')->groupBy('t.id')->pluck('c', 'tid');
        $due = \Workdo\HrAdvanced\Models\HrEmployeeProfile::whereCurrentStaff($docs())->where('d.is_current', true)->whereNotNull('d.expiry_date')->whereBetween('d.expiry_date', [$from, $to])
            ->selectRaw('t.id as tid, count(*) as c, sum(case when d.expiry_date < ? then 1 else 0 end) as overdue', [now()->toDateString()])->groupBy('t.id')->get()->keyBy('tid');

        $types = \Workdo\HrAdvanced\Models\HrDocumentType::forCompany($companyId)->orderBy('name_en')->get(['id', 'name_en', 'name_ar']);
        $rows = [];
        $tot = ['renewed' => 0, 'due' => 0, 'overdue' => 0];
        $dueP = $doneP = [];
        foreach ($types as $type) {
            $r = (int) ($renewed[$type->id] ?? 0);
            $d = (int) ($due[$type->id]->c ?? 0);
            $o = (int) ($due[$type->id]->overdue ?? 0);
            if ($r === 0 && $d === 0) {
                continue;
            }
            $rows[] = ['type' => $type->name_en, 'type_ar' => $type->name_ar, 'renewed' => $r, 'due' => $d, 'overdue' => $o];
            $tot['renewed'] += $r;
            $tot['due'] += $d;
            $tot['overdue'] += $o;
            $doneP[] = ['label' => $type->name_en, 'value' => $r];
            $dueP[] = ['label' => $type->name_en, 'value' => $d];
        }

        return [
            'columns' => [
                ['key' => 'type', 'label' => __('Document type'), 'type' => 'text'],
                ['key' => 'type_ar', 'label' => __('Name (Arabic)'), 'type' => 'text'],
                ['key' => 'renewed', 'label' => __('Renewed'), 'type' => 'number'],
                ['key' => 'due', 'label' => __('Due'), 'type' => 'number'],
                ['key' => 'overdue', 'label' => __('Already expired'), 'type' => 'number'],
            ],
            'rows' => $rows,
            'totals' => ['type' => __('Total')] + $tot,
            'chart' => $this->chart('bar', [$this->series(__('Renewed'), $doneP), $this->series(__('Due'), $dueP)]),
        ];
    }
}
