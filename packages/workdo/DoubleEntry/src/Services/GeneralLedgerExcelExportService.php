<?php

namespace Workdo\DoubleEntry\Services;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Workdo\Account\Models\ChartOfAccount;

class GeneralLedgerExcelExportService
{
    public function create(array $data, ChartOfAccount $account, array $filters): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('General Ledger');
        $this->writeLedger($sheet, $data, $account, $filters);

        return $this->save($spreadsheet);
    }

    /**
     * One workbook for several ledgers: a summary sheet first, then one sheet per account.
     *
     * @param  array<int, array{account: ChartOfAccount, data: array}>  $ledgers
     */
    public function createMany(array $ledgers, array $filters): string
    {
        $spreadsheet = new Spreadsheet();
        $summary = $spreadsheet->getActiveSheet();
        $summary->setTitle('Summary');

        $summary->mergeCells('A1:G1');
        $summary->setCellValue('A1', __('General Ledger - Summary'));
        $summary->setCellValue('A2', __('Period'));
        $this->text($summary, 'B2', ($filters['from_date'] ?? '').' to '.($filters['to_date'] ?? ''));
        if (!empty($filters['cost_centre'])) {
            $summary->setCellValue('A3', __('Cost Centre'));
            $this->text($summary, 'B3', $this->centreLabel($filters['cost_centre']));
            $summary->setCellValue('C3', __('Only tagged journal lines are shown; master opening balances are excluded.'));
        }
        $summary->fromArray([
            __('Account Code'),
            __('Account Name'),
            __('Opening Balance'),
            __('Debit'),
            __('Credit'),
            __('Closing Balance'),
            __('Lines'),
        ], null, 'A4');

        $row = 5;
        $usedTitles = ['Summary'];
        foreach ($ledgers as $ledger) {
            $account = $ledger['account'];
            $data = $ledger['data'];
            $transactions = collect($data['transactions'] ?? []);

            $this->text($summary, "A{$row}", (string) $account->account_code);
            $this->text($summary, "B{$row}", (string) $account->account_name);
            $summary->setCellValue("C{$row}", (float) ($data['opening_balance'] ?? 0));
            $summary->setCellValue("D{$row}", (float) $transactions->sum('debit'));
            $summary->setCellValue("E{$row}", (float) $transactions->sum('credit'));
            $summary->setCellValue("F{$row}", (float) ($data['closing_balance'] ?? 0));
            $summary->setCellValue("G{$row}", $transactions->count());
            $row++;

            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($this->sheetTitle((string) $account->account_code, (string) $account->account_name, $usedTitles));
            $this->writeLedger($sheet, $data, $account, $filters);
        }

        $last = max(4, $row - 1);
        $summary->getStyle('A1:G1')->getFont()->setBold(true)->setSize(16);
        $summary->getStyle('A4:G4')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $summary->getStyle('A4:G4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF111827');
        $summary->getStyle("C5:F{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
        $summary->getColumnDimension('A')->setWidth(16);
        $summary->getColumnDimension('B')->setWidth(40);
        foreach (['C', 'D', 'E', 'F'] as $column) {
            $summary->getColumnDimension($column)->setWidth(18);
        }
        $summary->getColumnDimension('G')->setWidth(10);
        $summary->freezePane('A5');
        $spreadsheet->setActiveSheetIndex(0);

        return $this->save($spreadsheet);
    }

    private function writeLedger(Worksheet $sheet, array $data, ChartOfAccount $account, array $filters): void
    {
        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', __('General Ledger'));
        $sheet->setCellValue('A2', __('Account'));
        $this->text($sheet, 'B2', $account->account_code.' - '.$account->account_name);
        $sheet->setCellValue('A3', __('Period'));
        $this->text($sheet, 'B3', ($filters['from_date'] ?? '').' to '.($filters['to_date'] ?? ''));
        if (!empty($filters['cost_centre'])) {
            $sheet->setCellValue('A4', __('Cost Centre'));
            $this->text($sheet, 'B4', $this->centreLabel($filters['cost_centre']));
            $sheet->mergeCells('C4:G4');
            $sheet->setCellValue('C4', __('Only tagged journal lines are shown; master opening balances are excluded.'));
        }
        $sheet->fromArray([
            __('Date'),
            __('Description'),
            __('Reference'),
            __('Debit'),
            __('Credit'),
            __('Balance'),
            __('Cost Centre'),
        ], null, 'A5');

        $row = 6;
        $sheet->setCellValue("B{$row}", __('Opening Balance'));
        $sheet->setCellValue("F{$row}", (float) ($data['opening_balance'] ?? 0));
        $sheet->getStyle("A{$row}:F{$row}")->getFont()->setBold(true);
        $row++;

        foreach ($data['transactions'] ?? [] as $transaction) {
            $reference = trim(implode(' #', array_filter([
                $transaction['reference_type'] ?? null,
                $transaction['reference_id'] ?? null,
            ], fn ($value) => $value !== null && $value !== '')));

            // Text from users goes in as plain text, so a description such as "=HYPERLINK(...)"
            // is never run as a formula when the file is opened.
            $this->text($sheet, "A{$row}", (string) ($transaction['date'] ?? ''));
            $this->text($sheet, "B{$row}", (string) ($transaction['description'] ?? ''));
            $this->text($sheet, "C{$row}", $reference);
            $sheet->setCellValue("D{$row}", (float) ($transaction['debit'] ?? 0));
            $sheet->setCellValue("E{$row}", (float) ($transaction['credit'] ?? 0));
            $sheet->setCellValue("F{$row}", (float) ($transaction['balance'] ?? 0));
            $this->text($sheet, "G{$row}", (string) ($transaction['cost_centre'] ?? __('Not assigned')));
            $row++;
        }

        $sheet->setCellValue("B{$row}", __('Closing Balance'));
        $sheet->setCellValue("F{$row}", (float) ($data['closing_balance'] ?? 0));
        $sheet->getStyle("A{$row}:G{$row}")->getFont()->setBold(true);

        $sheet->getStyle('A1:G1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A1:G1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A5:G5')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('A5:G5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF111827');
        $sheet->getStyle("D6:F{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("D6:F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("A5:G{$row}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle("B6:C{$row}")->getAlignment()->setWrapText(true);
        $sheet->getColumnDimension('A')->setWidth(14);
        $sheet->getColumnDimension('B')->setWidth(50);
        $sheet->getColumnDimension('C')->setWidth(28);
        $sheet->getColumnDimension('G')->setWidth(26);
        foreach (['D', 'E', 'F'] as $column) {
            $sheet->getColumnDimension($column)->setWidth(18);
        }
        $sheet->freezePane('A6');
        $sheet->setAutoFilter("A5:G".max(5, $row - 1));
    }

    private function text(Worksheet $sheet, string $cell, string $value): void
    {
        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
    }

    private function centreLabel(string $value): string
    {
        $filter = \Workdo\Account\Services\CostCentres::filter($value);
        if ($filter->none) return __('Not assigned');
        return \Workdo\Account\Models\CostCentre::forCompany()->find($filter->id)?->code ?? __('Unavailable cost centre');
    }

    /** Excel sheet names: max 31 characters, no []:*?/\ and unique in the workbook. */
    private function sheetTitle(string $code, string $name, array &$used): string
    {
        $base = trim(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $code.' '.$name));
        $base = mb_substr($base !== '' ? $base : 'Ledger', 0, 31);
        $title = $base;
        for ($i = 2; in_array(mb_strtolower($title), array_map('mb_strtolower', $used), true); $i++) {
            $suffix = ' ('.$i.')';
            $title = mb_substr($base, 0, 31 - mb_strlen($suffix)).$suffix;
        }
        $used[] = $title;

        return $title;
    }

    private function save(Spreadsheet $spreadsheet): string
    {
        $temporary = tempnam(sys_get_temp_dir(), 'general-ledger-');
        (new Xlsx($spreadsheet))->save($temporary);
        $spreadsheet->disconnectWorksheets();

        return $temporary;
    }
}
