<?php

namespace Tests\Smoke;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Services\Documents\ScanVault;
use Workdo\HrAdvanced\Services\Documents\ScanVaultException;
use Workdo\HrAdvanced\Services\Forms\SignatureService;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/** HR Advanced: scans, attachments, signatures and archived PDFs are encrypted at rest. Scratch database only. */
class HrAdvancedScanVaultTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers;

    private function realPdf(): string
    {
        $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'tempDir' => storage_path('app/mpdf-tmp')]);
        $mpdf->AddPage();
        $mpdf->WriteHTML('<p>Scan page</p>');

        return $mpdf->Output('', 'S');
    }

    private function vault(): ScanVault
    {
        return app(ScanVault::class);
    }

    public function test_round_trip_is_random_and_tampering_is_refused(): void
    {
        $plain = "%PDF-1.4 secret passport scan \x00\x01\xff";
        $a = $this->vault()->encrypt($plain);
        $b = $this->vault()->encrypt($plain);
        $this->assertNotSame($a, $b, 'a fresh salt and iv per file');
        $this->assertTrue(ScanVault::isEncrypted($a));
        $this->assertStringNotContainsString('passport', $a);
        $this->assertSame([$plain, 0], $this->vault()->decrypt($a));
        $this->assertSame($plain, $this->vault()->decrypt($b)[0]);

        $flipped = $a;
        $flipped[strlen($flipped) - 3] = $flipped[strlen($flipped) - 3] ^ "\x01";
        $this->expectException(ScanVaultException::class);
        $this->vault()->decrypt($flipped);
    }

    public function test_a_truncated_file_and_an_empty_file_are_handled(): void
    {
        $this->assertSame('', $this->vault()->decrypt($this->vault()->encrypt(''))[0]);
        $this->expectException(ScanVaultException::class);
        $this->vault()->decrypt(ScanVault::MAGIC . 'short');
    }

    public function test_wrong_key_fails_and_previous_keys_still_open_old_files(): void
    {
        $blob = $this->vault()->encrypt('hello');
        config(['hr-advanced.scan_key' => 'a-completely-different-long-passphrase-123']);
        try {
            $this->vault()->decrypt($blob);
            $this->fail('the new key must not open a file made with the app key');
        } catch (ScanVaultException) {
            $this->assertTrue(true);
        }
        config(['hr-advanced.scan_previous_keys' => 'app']);
        [$plain, $index] = $this->vault()->decrypt($blob);
        $this->assertSame('hello', $plain);
        $this->assertSame(1, $index, 'opened with a previous key');
        $this->assertSame(0, $this->vault()->decrypt($this->vault()->encrypt('x'))[1], 'new files use the current key');
    }

    public function test_base64_key_and_plain_files_are_read_transparently(): void
    {
        config(['hr-advanced.scan_key' => 'base64:' . base64_encode(random_bytes(32))]);
        $this->assertSame('x', $this->vault()->decrypt($this->vault()->encrypt('x'))[0]);

        Storage::disk('local')->put('hr-advanced/1/legacy.pdf', '%PDF legacy plain');
        $this->assertSame('plain', $this->vault()->status('hr-advanced/1/legacy.pdf'));
        $this->assertSame('%PDF legacy plain', $this->vault()->get('hr-advanced/1/legacy.pdf'));
        $this->assertSame('missing', $this->vault()->status('hr-advanced/1/none.pdf'));
        $this->vault()->put('hr-advanced/1/new.pdf', '%PDF new');
        $this->assertSame('encrypted', $this->vault()->status('hr-advanced/1/new.pdf'));
        $this->assertSame('%PDF new', $this->vault()->get('hr-advanced/1/new.pdf'));
    }

    public function test_an_uploaded_document_is_encrypted_on_disk_and_downloads_watermarked(): void
    {
        $e = $this->emp();
        $type = HrDocumentType::forCompany($this->company->id)->where('code', 'qid')->firstOrFail();
        $pdf = $this->realPdf();
        $this->post(route('hra.documents.store'), [
            'employee_id' => $e->id, 'document_type_id' => $type->id, 'number' => '29000000001',
            'file' => UploadedFile::fake()->createWithContent('scan.pdf', $pdf),
        ])->assertSessionHasNoErrors();
        $doc = HrDocument::forCompany($this->company->id)->where('employee_id', $e->id)->firstOrFail();
        $raw = Storage::disk('local')->get($doc->file_path);
        $this->assertTrue(ScanVault::isEncrypted($raw));
        $this->assertStringNotContainsString('%PDF', $raw);
        $this->assertSame($pdf, $this->vault()->get($doc->file_path));

        $res = $this->get(route('hra.documents.download', $doc->id));
        $res->assertOk();
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertNotSame($pdf, $res->getContent());
        $this->assertSame($raw, Storage::disk('local')->get($doc->file_path), 'the stored file is untouched by a download');
    }

    public function test_a_file_changed_on_disk_is_refused_not_served(): void
    {
        $e = $this->emp();
        $type = HrDocumentType::forCompany($this->company->id)->firstOrFail();
        $path = 'hr-advanced/' . $this->company->id . '/documents/t.pdf';
        $this->vault()->put($path, $this->realPdf());
        $raw = Storage::disk('local')->get($path);
        $raw[strlen($raw) - 5] = $raw[strlen($raw) - 5] ^ "\x01";
        Storage::disk('local')->put($path, $raw);
        $doc = HrDocument::createForCompany($this->company->id, [
            'employee_id' => $e->id, 'document_type_id' => $type->id, 'number' => 'N1', 'version' => 1, 'is_current' => true, 'file_path' => $path, 'original_name' => 't.pdf',
        ], $this->company->id);
        $this->get(route('hra.documents.download', $doc->id))->assertSessionHas('error');
    }

    public function test_the_command_encrypts_plain_files_once_and_can_verify_and_rekey(): void
    {
        $dir = 'hr-advanced/' . $this->company->id . '/documents/';
        Storage::disk('local')->put($dir . 'a.pdf', '%PDF plain a');
        Storage::disk('local')->put($dir . 'b.png', "\x89PNG plain b");
        $this->vault()->put($dir . 'c.pdf', '%PDF already');

        $this->artisan('hra:scans-encrypt', ['--dry-run' => true])->expectsOutputToContain('Encrypted now: 2, already encrypted: 1')->assertExitCode(0);
        $this->assertSame('plain', $this->vault()->status($dir . 'a.pdf'), 'a dry run changes nothing');

        $this->artisan('hra:scans-encrypt')->expectsOutputToContain('Encrypted now: 2, already encrypted: 1')->assertExitCode(0);
        $this->assertSame('encrypted', $this->vault()->status($dir . 'a.pdf'));
        $this->assertSame('%PDF plain a', $this->vault()->get($dir . 'a.pdf'));
        $this->assertSame("\x89PNG plain b", $this->vault()->get($dir . 'b.png'));
        $this->assertEmpty(array_filter(Storage::disk('local')->allFiles('hr-advanced'), fn ($f) => str_ends_with($f, '.hra-tmp')));

        $this->artisan('hra:scans-encrypt', ['--verify' => true])->expectsOutputToContain('Encrypted now: 0, already encrypted: 3')->assertExitCode(0);

        // key change: without the old key the files fail; with it and --rekey they move to the new key
        config(['hr-advanced.scan_key' => 'the-new-company-key-for-scans-0001']);
        $this->artisan('hra:scans-encrypt', ['--verify' => true])->expectsOutputToContain('failed: 3')->assertExitCode(1);
        config(['hr-advanced.scan_previous_keys' => 'app']);
        $this->artisan('hra:scans-encrypt', ['--rekey' => true])->expectsOutputToContain('re-keyed: 3')->assertExitCode(0);
        config(['hr-advanced.scan_previous_keys' => '']);
        $this->assertSame('%PDF plain a', $this->vault()->get($dir . 'a.pdf'));
        $this->artisan('hra:scans-encrypt', ['--verify' => true])->expectsOutputToContain('failed: 0')->assertExitCode(0);
    }

    public function test_stored_signature_images_are_encrypted_and_still_verify(): void
    {
        $svc = app(SignatureService::class);
        $row = $svc->saveStored($this->company, $this->company->id, $this->png(), null);
        $raw = Storage::disk('local')->get($row->image_path);
        $this->assertTrue(ScanVault::isEncrypted($raw));
        $binary = $svc->storedBinary($row);
        $this->assertNotNull($binary);
        $this->assertSame($row->sha256, hash('sha256', $binary));
        $this->assertNotFalse(@imagecreatefromstring($binary));
    }
}
