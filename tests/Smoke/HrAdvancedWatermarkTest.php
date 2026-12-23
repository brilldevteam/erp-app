<?php

namespace Tests\Smoke;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\HrAdvanced\Models\HrAuditLog;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Services\Documents\WatermarkException;
use Workdo\HrAdvanced\Services\Documents\WatermarkService;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/** HR Advanced: scan downloads are watermarked per request; the stored file is never changed. Scratch database only. */
class HrAdvancedWatermarkTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers;

    private function realPdf(int $pages = 1): string
    {
        $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'tempDir' => storage_path('app/mpdf-tmp')]);
        for ($i = 1; $i <= $pages; $i++) {
            $mpdf->AddPage();
            $mpdf->WriteHTML('<p>Scan page ' . $i . '</p>');
        }

        return $mpdf->Output('', 'S');
    }

    private function rawPng(): string
    {
        return base64_decode(substr($this->png(), strlen('data:image/png;base64,')));
    }

    private function store(string $name, string $bytes): HrDocument
    {
        $e = $this->emp();
        $type = HrDocumentType::forCompany($this->company->id)->firstOrFail();
        $path = 'hr-advanced/' . $this->company->id . '/documents/' . uniqid() . '-' . $name;
        Storage::disk('local')->put($path, $bytes);

        return HrDocument::createForCompany($this->company->id, [
            'employee_id' => $e->id, 'document_type_id' => $type->id, 'number' => 'N1', 'version' => 1, 'is_current' => true,
            'file_path' => $path, 'original_name' => $name,
        ], $this->company->id);
    }

    public function test_pdf_is_watermarked_and_stored_file_is_unchanged(): void
    {
        $original = $this->realPdf(2);
        $doc = $this->store('scan.pdf', $original);
        $res = $this->get(route('hra.documents.download', $doc->id));
        $res->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('scan.pdf', (string) $res->headers->get('Content-Disposition'));
        $body = $res->getContent();
        $this->assertStringStartsWith('%PDF', $body);
        $this->assertNotSame($original, $body);
        // the stamped PDF imports again with the same number of pages
        $tmp = tempnam(sys_get_temp_dir(), 'wm');
        file_put_contents($tmp, $body);
        $this->assertSame(2, (new \Mpdf\Mpdf(['tempDir' => storage_path('app/mpdf-tmp')]))->setSourceFile($tmp));
        @unlink($tmp);
        // the stored scan is untouched and no second copy was written
        $this->assertSame($original, Storage::disk('local')->get($doc->file_path));
        $this->assertCount(1, Storage::disk('local')->allFiles('hr-advanced/' . $this->company->id . '/documents'));
        $log = HrAuditLog::where('auditable_id', $doc->id)->where('field', 'download')->latest('id')->firstOrFail();
        $this->assertStringContainsString('watermarked', (string) $log->new_value);
        $this->assertStringContainsString($this->company->name, (string) $log->new_value);
    }

    public function test_service_stamps_pdf_and_png_and_text_has_name_time_and_reference(): void
    {
        $dir = sys_get_temp_dir() . '/wm' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/a.pdf', $this->realPdf());
        file_put_contents($dir . '/b.png', $this->rawPng());
        $text = WatermarkService::stampText('Sara Ali', 'Acme / Document #5', now()->setDate(2026, 12, 22)->setTime(9, 5));
        $this->assertSame('Sara Ali - 22/12/2026 09:05 - Acme / Document #5', $text);

        $svc = app(WatermarkService::class);
        $pdf = $svc->stamp($dir . '/a.pdf', $text);
        $this->assertSame('pdf', $pdf['extension']);
        $this->assertNotSame(file_get_contents($dir . '/a.pdf'), $pdf['content']);

        $png = $svc->stamp($dir . '/b.png', $text);
        $this->assertSame('image/png', $png['mime']);
        $this->assertStringStartsWith("\x89PNG", $png['content']);
        $this->assertNotSame(file_get_contents($dir . '/b.png'), $png['content']);
        $this->assertNotFalse(imagecreatefromstring($png['content']));

        // Arabic names are shaped by mPDF: the image becomes a one-page PDF
        $ar = $svc->stamp($dir . '/b.png', WatermarkService::stampText('سارة علي', 'Doc #1'));
        $this->assertSame('pdf', $ar['extension']);
        $this->assertStringStartsWith('%PDF', $ar['content']);

        file_put_contents($dir . '/c.pdf', $this->realPdf(WatermarkService::MAX_PDF_PAGES + 1));
        try {
            $svc->stamp($dir . '/c.pdf', $text);
            $this->fail('too many pages must be refused');
        } catch (WatermarkException $e) {
            $this->assertNotSame('', $e->getMessage());
        }
        file_put_contents($dir . '/d.docx', 'PK-not-an-image');
        $this->assertFalse(WatermarkService::isWatermarkable($dir . '/d.docx'));
        gc_collect_cycles();
        array_map(fn ($f) => @unlink($f), glob($dir . "/*"));
        @rmdir($dir);
    }

    public function test_png_download_is_stamped(): void
    {
        $original = $this->rawPng();
        $doc = $this->store('id.png', $original);
        $res = $this->get(route('hra.documents.download', $doc->id));
        $res->assertOk();
        $this->assertStringStartsWith("\x89PNG", $res->getContent());
        $this->assertNotSame($original, $res->getContent());
        $this->assertSame($original, Storage::disk('local')->get($doc->file_path));
    }

    public function test_unsupported_type_and_unreadable_pdf_need_the_original_permission(): void
    {
        $doc = $this->store('letter.docx', 'PK plain office file');
        $broken = $this->store('broken.pdf', "%PDF-1.4\nnot a real pdf");

        $reader = $this->staff($this->company, ['view-hra-documents', 'view-hra-sensitive-data']);
        $this->signIn($reader);
        $this->get(route('hra.documents.download', $doc->id))->assertSessionHas('error');
        $this->get(route('hra.documents.download', $broken->id))->assertSessionHas('error');

        $boss = $this->staff($this->company, ['view-hra-documents', 'view-hra-sensitive-data', 'download-hra-original-scans']);
        $this->signIn($boss);
        $res = $this->get(route('hra.documents.download', $doc->id));
        $res->assertOk();
        $this->assertSame('PK plain office file', $res->streamedContent());
        $this->assertStringContainsString('original', (string) HrAuditLog::where('auditable_id', $doc->id)->where('field', 'download')->latest('id')->value('new_value'));
        $this->get(route('hra.documents.download', $broken->id))->assertOk();
    }

    public function test_existing_download_rules_still_apply(): void
    {
        $doc = $this->store('scan.pdf', $this->realPdf());
        $noSensitive = $this->staff($this->company, ['view-hra-documents']);
        $this->signIn($noSensitive);
        $this->get(route('hra.documents.download', $doc->id))->assertSessionHas('error');

        $outsider = $this->staff($this->other, ['view-hra-documents', 'view-hra-sensitive-data', 'download-hra-original-scans']);
        $this->signIn($outsider);
        $this->get(route('hra.documents.download', $doc->id))->assertNotFound();
    }

    public function test_permission_exists(): void
    {
        $this->assertTrue(Permission::where('name', 'download-hra-original-scans')->exists());
    }
}
