<?php

namespace Tests\Smoke;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;
use Workdo\HrAdvanced\Services\Import\XlsxFileRule;

/** The xlsx upload rule: accepts a zip package named .xlsx whatever mime type PHP guesses, refuses everything else. No database. */
class HrAdvancedXlsxFileRuleTest extends TestCase
{
    private function passes(UploadedFile $file): bool
    {
        return Validator::make(['file' => $file], ['file' => [new XlsxFileRule()]])->passes();
    }

    public function test_zip_named_xlsx_passes_even_with_octet_stream_mime(): void
    {
        $file = UploadedFile::fake()->createWithContent('staff.xlsx', "PK\x03\x04rest-of-zip");
        $this->assertTrue($this->passes($file));
    }

    public function test_wrong_extension_or_content_is_refused(): void
    {
        $this->assertFalse($this->passes(UploadedFile::fake()->createWithContent('staff.csv', "PK\x03\x04abc")));
        $this->assertFalse($this->passes(UploadedFile::fake()->createWithContent('staff.xlsx', 'a,b,c')));
        $this->assertFalse($this->passes(UploadedFile::fake()->createWithContent('staff.xlsx', '')));
    }
}
