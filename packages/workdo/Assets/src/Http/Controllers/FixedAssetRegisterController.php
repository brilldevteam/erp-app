<?php

namespace Workdo\Assets\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Workdo\Assets\Services\FixedAssetRegisterService;

/** Fixed Asset Register: assets with depreciation and net book value as at a date (Sithari's review #6). */
class FixedAssetRegisterController extends Controller
{
    public function __construct(private readonly FixedAssetRegisterService $register)
    {
    }

    private function allowed(): bool
    {
        return Auth::user()->can('manage-assets')
            && (Auth::user()->can('manage-any-assets') || Auth::user()->can('manage-own-assets'));
    }

    private function asAt(Request $request): string
    {
        $validated = $request->validate(['as_at' => ['nullable', 'date']]);

        return $validated['as_at'] ?? now()->toDateString();
    }

    public function index(Request $request)
    {
        if (!$this->allowed()) {
            return back()->with('error', __('Permission denied'));
        }

        return Inertia::render('Assets/FixedAssetRegister/Index', [
            'report' => $this->register->build($this->asAt($request)),
        ]);
    }

    public function print(Request $request)
    {
        abort_unless($this->allowed(), 403);

        return Inertia::render('Assets/FixedAssetRegister/Print', [
            'report' => $this->register->build($this->asAt($request)),
        ]);
    }

    public function excel(Request $request)
    {
        abort_unless($this->allowed(), 403);
        $report = $this->register->build($this->asAt($request));

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Fixed Asset Register');
        $sheet->setCellValue('A1', __('Fixed Asset Register'));
        $sheet->setCellValue('A2', __('As at'));
        $sheet->setCellValueExplicit('B2', $report['as_at'], DataType::TYPE_STRING);

        $headers = [__('Asset'), __('Serial Code'), __('Category'), __('Location'), __('Supplier'), __('Purchase Voucher Number'),
            __('Purchase Date'), __('Cost'), __('Method'), __('Useful Life (Years)'), __('Salvage Value'),
            __('Annual Depreciation'), __('Accumulated Depreciation'), __('Net Book Value'), __('Custodian')];
        $sheet->fromArray($headers, null, 'A4');

        $row = 5;
        foreach ($report['rows'] as $item) {
            // Text typed by users is written as text, never as a formula.
            foreach (['A' => 'name', 'B' => 'serial_code', 'C' => 'category', 'D' => 'location', 'E' => 'supplier',
                'F' => 'purchase_voucher_no', 'G' => 'purchase_date'] as $column => $key) {
                $sheet->setCellValueExplicit("{$column}{$row}", (string) ($item[$key] ?? ''), DataType::TYPE_STRING);
            }
            $sheet->setCellValue("H{$row}", $item['cost']);
            $method = $item['method'] ? __(ucwords(str_replace('_', ' ', $item['method']))) : __('Not set');
            $sheet->setCellValueExplicit("I{$row}", $method, DataType::TYPE_STRING);
            $sheet->setCellValue("J{$row}", $item['useful_life_years']);
            $sheet->setCellValue("K{$row}", $item['salvage_value']);
            $sheet->setCellValue("L{$row}", $item['annual_depreciation']);
            $sheet->setCellValue("M{$row}", $item['accumulated_depreciation']);
            $sheet->setCellValue("N{$row}", $item['net_book_value']);
            $sheet->setCellValueExplicit("O{$row}", (string) ($item['custodian'] ?? ''), DataType::TYPE_STRING);
            $row++;
        }

        $sheet->setCellValue("A{$row}", __('Total'));
        $sheet->setCellValue("H{$row}", $report['totals']['cost']);
        $sheet->setCellValue("M{$row}", $report['totals']['accumulated_depreciation']);
        $sheet->setCellValue("N{$row}", $report['totals']['net_book_value']);
        $sheet->getStyle("A{$row}:N{$row}")->getFont()->setBold(true);

        if ($report['ledger'] && $report['ledger']['balance'] !== null) {
            $row += 2;
            $sheet->setCellValue("A{$row}", __('Check against the general ledger'));
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            foreach ($report['ledger']['accounts'] as $account) {
                $row++;
                $sheet->setCellValueExplicit("A{$row}", $account['account_code'].' - '.$account['account_name'], DataType::TYPE_STRING);
                $sheet->setCellValue("M{$row}", $account['balance']);
            }
            $row++;
            $sheet->setCellValue("A{$row}", __('Ledger accumulated depreciation'));
            $sheet->setCellValue("M{$row}", $report['ledger']['balance']);
            $row++;
            $sheet->setCellValue("A{$row}", __('Difference (register minus ledger)'));
            $sheet->setCellValue("M{$row}", $report['ledger']['difference']);
            $sheet->getStyle("A{$row}:N{$row}")->getFont()->setBold(true);
        }

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A4:O4')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('A4:O4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF111827');
        $sheet->getStyle("H5:N{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("J5:J{$row}")->getNumberFormat()->setFormatCode('0');
        foreach (range('A', 'O') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
        $sheet->freezePane('B5');

        $path = tempnam(sys_get_temp_dir(), 'fixed-asset-register-');
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return response()->download($path, 'Fixed-Asset-Register-'.$report['as_at'].'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
