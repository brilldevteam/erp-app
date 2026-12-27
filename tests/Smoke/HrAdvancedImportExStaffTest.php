<?php

namespace Tests\Smoke;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Services\Import\ExitImportService;
use Workdo\HrAdvanced\Services\Import\HrImportService;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/**
 * Staff import: duplicate emails are warnings (placeholder login for the later row) and the "Cancelled" sheet creates the ex-staff.
 * Small generated workbooks only. Scratch database only; every change is rolled back.
 */
class HrAdvancedImportExStaffTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers;

    private array $tmp = [];

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /** @param array<int, array<int, mixed>> $master rows of [no, name, status, email]; $cancelled rows of [no, name, status, email, notes] */
    private function book(array $master, ?array $cancelled): string
    {
        $book = new Spreadsheet();
        $sheets = [['Master List', $master]];
        if ($cancelled !== null) {
            $sheets[] = ['Cancelled', $cancelled];
        }
        foreach ($sheets as $i => [$title, $rows]) {
            $sheet = $i === 0 ? $book->getActiveSheet() : $book->createSheet();
            $sheet->setTitle($title);
            foreach (['Salary No.', 'Name', 'Status', 'Email', 'Notes', 'Basic Salary', 'Date of Joining'] as $c => $h) {
                $sheet->setCellValue([$c + 1, 1], $h);
            }
            foreach ($rows as $r => $row) {
                foreach (array_pad($row, 5, null) as $c => $v) {
                    if ($v !== null) {
                        $sheet->setCellValue([$c + 1, $r + 2], $v);
                    }
                }
                $sheet->setCellValue([6, $r + 2], 3000);
                $sheet->setCellValue([7, $r + 2], '2020-01-01');
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'hra-ex-') . '.xlsx';
        (new Xlsx($book))->save($path);
        $this->tmp[] = $path;

        return $path;
    }

    private function counts(): array
    {
        return ['employees' => Employee::where('created_by', $this->company->id)->count(), 'users' => User::where('created_by', $this->company->id)->count(),
            'profiles' => HrEmployeeProfile::forCompany($this->company->id)->count()];
    }

    private function fixture(): string
    {
        return $this->book(
            [['M1', 'Alice One', 'working', 'shared@example.test'], ['M2', 'Bob Two', 'Active', 'shared@example.test']],
            [
                ['X1', 'Xavier One', 'Cancelled', 'shared@example.test', 'Last working day 16/08/2023'],
                ['X2', 'Yara Two', 'Change sponser', null, 'Last working day 19/04/2026'],
                ['X3', 'Zed Three', 'Canceld', 'zed@example.test', 'Last working day 06/03/2023 - resigned'],
            ],
        );
    }

    public function test_dry_run_is_clean_and_saves_nothing(): void
    {
        $before = $this->counts();
        $report = app(HrImportService::class)->run($this->fixture(), $this->company->id, $this->company, false);
        $this->assertTrue($report['ok'], json_encode($report['issues']));
        $this->assertFalse($report['committed']);
        $this->assertSame($before, $this->counts());
        $this->assertSame(['rows' => 2, 'employees_new' => 2, 'ex_staff_rows' => 3, 'ex_staff_new' => 3], array_intersect_key($report['summary'], array_flip(['rows', 'employees_new', 'ex_staff_rows', 'ex_staff_new'])));
        $this->assertSame(0, $report['summary']['ex_staff_updated']);
        $dups = collect($report['issues'])->where('type', 'duplicate_email');
        $this->assertCount(2, $dups);
        $this->assertSame('warning', $dups->first()['severity']);
        $this->assertStringContainsString('shared@example.test', $dups->first()['message']);
        $this->assertStringContainsString('row 2', $dups->first()['message']);
        $this->assertSame(['M2' => 3, 'X1' => 2], $dups->mapWithKeys(fn ($i) => [$i['sheet'] === 'Cancelled' ? 'X1' : 'M2' => $i['row']])->all());
    }

    public function test_commit_creates_active_and_ex_staff_then_exit_import_closes_them_and_rerun_is_idempotent(): void
    {
        $path = $this->fixture();
        $report = app(HrImportService::class)->run($path, $this->company->id, $this->company, true);
        $this->assertTrue($report['committed'], json_encode($report['issues']));

        $byNo = Employee::where('created_by', $this->company->id)->get()->keyBy('employee_id');
        $this->assertCount(5, $byNo);
        $status = fn (string $no) => HrEmployeeProfile::forCompany($this->company->id)->where('employee_id', $byNo[$no]->id)->value('status');
        $this->assertSame(['working', 'working', 'cancelled', 'transferred', 'cancelled'], array_map($status, ['M1', 'M2', 'X1', 'X2', 'X3']));
        $emails = array_map(fn ($no) => User::find($byNo[$no]->user_id)->email, ['M1', 'M2', 'X1', 'X2', 'X3']);
        $this->assertCount(5, array_unique($emails));
        $this->assertSame('shared@example.test', $emails[0]);
        $this->assertSame('m2@import.local', $emails[1]);
        $this->assertSame('x1@import.local', $emails[2]);
        $this->assertSame('x2@import.local', $emails[3]);
        $this->assertSame('zed@example.test', $emails[4]);
        foreach (['M1', 'X1', 'X3'] as $no) {
            $this->assertSame(0, (int) User::find($byNo[$no]->user_id)->is_enable_login);
        }

        $exit = app(ExitImportService::class);
        $dry = $exit->run($path, $this->company->id, $this->company, false);
        $this->assertTrue($dry['ok'], json_encode($dry['issues']));
        $this->assertSame(3, $dry['summary']['cases_new']);
        $real = $exit->run($path, $this->company->id, $this->company, true);
        $this->assertTrue($real['committed']);
        $this->assertSame(3, HrExitCase::forCompany($this->company->id)->count());
        $this->assertSame('cancelled', $status('X1'));
        $this->assertSame('transferred', $status('X2'));

        // Re-import of the staff file: nothing new, same statuses, same logins.
        $before = $this->counts();
        $again = app(HrImportService::class)->run($path, $this->company->id, $this->company, true);
        $this->assertTrue($again['committed'], json_encode($again['issues']));
        $this->assertSame($before, $this->counts());
        $this->assertSame(['employees_new' => 0, 'employees_updated' => 2, 'ex_staff_new' => 0, 'ex_staff_updated' => 3],
            array_intersect_key($again['summary'], array_flip(['employees_new', 'employees_updated', 'ex_staff_new', 'ex_staff_updated'])));
        $this->assertSame($emails, array_map(fn ($no) => User::find($byNo[$no]->user_id)->email, ['M1', 'M2', 'X1', 'X2', 'X3']));
        $this->assertSame(3, HrExitCase::forCompany($this->company->id)->count());
    }

    public function test_the_cancelled_sheet_can_be_left_out_and_a_code_on_both_sheets_is_an_error(): void
    {
        $path = $this->fixture();
        $off = app(HrImportService::class)->run($path, $this->company->id, $this->company, true, ['include_cancelled' => false]);
        $this->assertTrue($off['committed']);
        $this->assertSame(2, Employee::where('created_by', $this->company->id)->count());
        $this->assertSame(0, $off['summary']['ex_staff_rows']);

        $clash = $this->book([['M1', 'Alice One', 'working', null]], [['M1', 'Alice Again', 'Cancelled', null, 'Last working day 01/01/2024']]);
        $before = $this->counts();
        $report = app(HrImportService::class)->run($clash, $this->company->id, $this->company, true);
        $this->assertFalse($report['ok']);
        $this->assertFalse($report['committed']);
        $this->assertSame(['duplicate_employee' => 1], $report['error_types']);
        $this->assertSame($before, $this->counts());
    }

    public function test_master_list_accepts_the_change_sponsor_and_canceld_spellings(): void
    {
        $path = $this->book([['M1', 'A', 'Change sponser', null], ['M2', 'B', 'change to our sponsor', null], ['M3', 'C', 'Canceld', null]], null);
        $report = app(HrImportService::class)->run($path, $this->company->id, $this->company, true);
        $this->assertTrue($report['committed'], json_encode($report['issues']));
        $statuses = HrEmployeeProfile::forCompany($this->company->id)->orderBy('id')->pluck('status')->all();
        $this->assertSame(['transferred', 'transferred', 'cancelled'], $statuses);
    }
}
