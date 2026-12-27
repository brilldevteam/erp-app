<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;

/**
 * One standard HR report. Pure: it reads the database for one company and one user (establishment scope and masking applied inside) and
 * returns plain arrays, so the same data is shown on screen, exported to CSV / Excel and rendered to PDF.
 */
interface HrReport
{
    /** Stable key used in the URL and by the export (headcount, loans, ...). */
    public function key(): string;

    /** English title (already through __()). */
    public function title(): string;

    /** Arabic title (the PDF prints both). */
    public function titleAr(): string;

    /** Permission the user needs for this report's data, in addition to view-hra-reports. */
    public function permission(): string;

    /** Filter keys this report understands (subset of ReportFilters::KEYS). */
    public function filters(): array;

    /** Default date range for the filters date_from / date_to (['from' => 'Y-m-d', 'to' => 'Y-m-d']), or null when the report has no range. */
    public function defaultRange(): ?array;

    /**
     * @param array $filters normalised by ReportFilters::normalise()
     * @return array{columns: array<int, array{key: string, label: string, type?: string}>, rows: array<int, array<string, mixed>>,
     *               totals?: array<string, mixed>, chart?: array{type: string, series: array}, masked?: bool}
     */
    public function run(int $companyId, User $user, array $filters): array;
}
