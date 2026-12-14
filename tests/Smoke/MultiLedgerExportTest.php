<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;

/** Sithari's review #3: several ledgers in one Excel file (summary + one sheet per ledger). */
class MultiLedgerExportTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function accounts(int $count)
    {
        return ChartOfAccount::where('created_by', self::COMPANY)->where('is_active', true)->orderBy('account_code')->take($count)->get();
    }

    private function url(array $ids, string $from = '2026-01-01', string $to = '2026-12-31'): string
    {
        return route('double-entry.reports.general-ledger.excel-multi').'?'.http_build_query([
            'account_ids' => $ids, 'from_date' => $from, 'to_date' => $to,
        ]);
    }

    public function test_one_file_has_a_summary_and_one_sheet_per_ledger_with_text_kept_as_text(): void
    {
        [$a, $b] = $this->accounts(2)->all();
        $entry = JournalEntry::create(['journal_date' => '2026-12-02', 'entry_type' => 'manual', 'reference_type' => 'Manual Journal',
            'description' => 'Multi ledger test', 'total_debit' => 40, 'total_credit' => 40, 'status' => 'posted',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $entry->items()->createMany([
            ['account_id' => $a->id, 'description' => '=HYPERLINK("http://example.test","x")', 'debit_amount' => 40, 'credit_amount' => 0, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY],
            ['account_id' => $b->id, 'description' => 'plain', 'debit_amount' => 0, 'credit_amount' => 40, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY],
        ]);

        $response = $this->get($this->url([$a->id, $b->id], '2026-12-01', '2026-12-31'));
        $response->assertOk();

        $book = IOFactory::load($response->baseResponse->getFile()->getPathname());
        $this->assertSame(3, $book->getSheetCount());
        $this->assertSame('Summary', $book->getSheet(0)->getTitle());

        $sheet = $book->getSheet(1);
        $found = false;
        foreach ($sheet->getRowIterator(7) as $row) {
            $cell = $sheet->getCell('B'.$row->getRowIndex());
            if (str_starts_with((string) $cell->getValue(), '=HYPERLINK')) {
                $this->assertSame('s', $cell->getDataType(), 'User text must be stored as text, never as a formula.');
                $found = true;
            }
        }
        $this->assertTrue($found);
    }

    public function test_another_companys_account_is_refused(): void
    {
        $own = $this->accounts(1)->first();
        $foreign = ChartOfAccount::where('created_by', '!=', self::COMPANY)->first();

        $this->from('/double-entry/reports')->get($this->url([$own->id, $foreign->id]))
            ->assertSessionHasErrors('account_ids.1');
    }

    public function test_more_than_fifty_accounts_is_refused(): void
    {
        $ids = ChartOfAccount::where('created_by', self::COMPANY)->take(51)->pluck('id')->all();
        $this->assertCount(51, $ids);

        $this->from('/double-entry/reports')->get($this->url($ids))->assertSessionHasErrors('account_ids');
    }
}
