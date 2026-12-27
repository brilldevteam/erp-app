<?php

namespace Workdo\HrAdvanced\Services\Forms;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplate;
use Workdo\HrAdvanced\Models\HrFormTemplateVersion;
use Workdo\HrAdvanced\Models\HrSignature;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Print data and PDF for forms.
 *
 * viewData() builds ONE display-ready array used by the browser print page (Inertia HrAdvanced/Forms/Print) and by the PDF Blade
 * view (hr-advanced::forms.pdf), so they always agree. A4 portrait, English and Arabic labels side by side, the format box, every
 * section, checklists, signatures (image, name, role, date and time), comments; footer with the request number, a QR code that opens
 * the record and "Page x of y"; the conditions text on page 2. Blank mode prints the same layout with no values (for paper filling).
 *
 * Masking: QID, passport number, salary, IBAN and the end-of-service estimate are masked unless the viewer has view-hra-sensitive-data
 * (screen AND PDF), and a sick-leave reason shows "Hidden". The archived copy of a finished form is generated unmasked and is only
 * served to users who may see sensitive data; everyone else gets a masked copy rendered on demand.
 */
class FormPdfService
{
    public const BULK_MAX = 50;

    public function __construct(
        private FormLookupService $lookups,
        private SignatureService $signatures,
        private FormPostingService $posting,
        private ApprovalEngine $engine,
    ) {
    }

    // ------------------------------------------------------------ display data

    /** QR code as an SVG data URI (bacon/bacon-qr-code, no imagick needed); null if the library is missing. */
    private function qrDataUri(string $url): ?string
    {
        try {
            if (!class_exists(\BaconQrCode\Writer::class)) {
                return null;
            }
            $renderer = new \BaconQrCode\Renderer\ImageRenderer(
                new \BaconQrCode\Renderer\RendererStyle\RendererStyle(200, 0),
                new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
            );
            $svg = (new \BaconQrCode\Writer($renderer))->writeString($url);
            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param bool $mask hide sensitive values (true for every viewer without view-hra-sensitive-data)
     * @param bool $withImages embed signature / logo images as data URIs (PDF and print page)
     */
    public function viewData(int $companyId, ?HrFormRequest $form, HrFormTemplate $template, HrFormTemplateVersion $version, bool $mask, bool $blank = false, bool $withImages = true): array
    {
        $schema = $version->schema ?? ['sections' => []];
        $data = $blank || !$form ? [] : ($form->data ?? []);
        $employeeId = $form?->employee_id;
        $lookupValues = array_fill_keys(FormLookupService::KEYS, null);
        $signatures = [];
        if (!$blank && $form) {
            $snapshot = $form->lookup_snapshot ?? [];
            if (!empty($snapshot['final'])) {
                $lookupValues = $snapshot['final'];
            } elseif (!empty($snapshot['submitted']) && $form->status !== 'draft') {
                $lookupValues = $snapshot['submitted'];
            } else {
                $detail = $form->leave_application_id ? $this->posting->linkedLeave($companyId, $form->employee_id, (int) $form->leave_application_id) : null;
                if (!$detail && !empty($data['request']['leave_application_id'])) {
                    $detail = $this->posting->linkedLeave($companyId, $form->employee_id, (int) $data['request']['leave_application_id']);
                }
                $lookupValues = $this->lookups->forEmployee($companyId, $employeeId, ['leave' => $detail, 'actual_return_date' => $data['request']['actual_return_date'] ?? null]);
            }
            foreach (HrSignature::forCompany($companyId)->active()->where('form_request_id', $form->id)->orderBy('id')->get() as $sig) {
                $signatures[$sig->section] = $sig;
            }
        }
        if ($mask) {
            foreach (FormLookupService::SENSITIVE as $key) {
                if (isset($lookupValues[$key]) && $lookupValues[$key] !== '') {
                    $lookupValues[$key] = SensitiveDataMasker::mask($lookupValues[$key]);
                }
            }
        }

        $names = $this->employeeNames($companyId, $data);
        $airports = DB::table('hra_masters')->where('created_by', $companyId)->where('type', 'airport')->get(['id', 'name_en', 'name_ar'])->keyBy('id');
        $sickHidden = $mask && ($data['request']['kind'] ?? null) === 'sick';

        $sections = [];
        foreach (FormSchema::sections($schema) as $section) {
            $key = $section['key'];
            $values = $data[$key] ?? [];
            $rows = [];
            foreach ($section['fields'] ?? [] as $field) {
                $isLookup = !empty($field['source']);
                $raw = $blank ? null : ($isLookup ? ($lookupValues[$field['source']] ?? null) : ($values[$field['key']] ?? null));
                if (!$blank && $field['key'] === 'approved_amount' && $key === 'result') {
                    $raw = $data['result']['approved_amount'] ?? null;
                }
                $hidden = $key === 'request' && $field['key'] === 'reason' && $sickHidden && $raw !== null && $raw !== '';
                [$en, $ar] = $hidden ? ['Hidden', 'مخفي'] : $this->display($field, $raw, $names, $airports, $companyId, $form);
                $rows[] = [
                    'key' => $field['key'], 'label_en' => $field['label_en'], 'label_ar' => $field['label_ar'] ?? '', 'type' => $field['type'], 'is_lookup' => $isLookup,
                    'value_en' => $en, 'value_ar' => $ar, 'hidden' => $hidden, 'checked' => $field['type'] === 'checkbox' ? (bool) $raw : null,
                ];
            }
            $items = [];
            foreach ($section['items'] ?? [] as $item) {
                $entry = $blank ? [] : ($values['items'][$item['key']] ?? []);
                $status = $entry['status'] ?? null;
                $statusLabel = collect($section['item_statuses'] ?? [])->firstWhere('value', $status);
                $items[] = [
                    'key' => $item['key'], 'label_en' => $item['label_en'], 'label_ar' => $item['label_ar'] ?? '', 'status' => $status,
                    'status_en' => $statusLabel['label_en'] ?? null, 'status_ar' => $statusLabel['label_ar'] ?? null,
                    'remarks' => $entry['remarks'] ?? null, 'value' => $entry['value'] ?? null,
                ];
            }
            $signature = null;
            $signedBy = $key === 'employee' ? FormSchema::REQUEST : $key;
            if (isset($signatures[$signedBy]) && !in_array($section['type'], ['lookup', 'result'], true)) {
                $s = $signatures[$signedBy];
                $signature = [
                    'id' => $s->id, 'signer_name' => $s->signer_name, 'signer_role' => $s->signer_role, 'signed_at' => $s->signed_at?->format('Y-m-d H:i'),
                    'on_behalf_of' => $s->on_behalf_of_user_id ? DB::table('users')->where('id', $s->on_behalf_of_user_id)->value('name') : null,
                    'method' => $s->method, 'image' => $withImages ? $this->signatures->dataUri($s) : null,
                ];
            }
            $sections[] = [
                'key' => $key, 'type' => $section['type'], 'title_en' => $section['title_en'], 'title_ar' => $section['title_ar'] ?? '',
                'fields' => $rows, 'items' => $items, 'item_value' => !empty($section['item_value']), 'signature' => $signature,
                'is_signable' => !in_array($section['type'], ['lookup', 'result'], true),
            ];
        }

        $establishment = $this->establishment($companyId, $employeeId);

        return [
            'blank' => $blank,
            'template' => ['code' => $template->code, 'name_en' => $template->name_en, 'name_ar' => $template->name_ar],
            'number' => $blank || !$form ? null : $form->number,
            'status' => $blank || !$form ? null : $form->status,
            'format' => [
                'format_no' => $version->format_no, 'issue_date' => $version->issue_date?->format('Y-m-d'), 'revision' => $version->revision,
                'revision_date' => $version->revision_date?->format('Y-m-d'), 'is_placeholder' => (bool) $version->format_is_placeholder,
            ],
            'company' => [
                'name_en' => $establishment['name_en'], 'name_ar' => $establishment['name_ar'],
                'logo' => $withImages ? $this->logoUri($establishment['logo_path']) : null,
            ],
            'sections' => $sections,
            'conditions' => ['en' => $version->conditions_en, 'ar' => $version->conditions_ar],
            'distribution' => $version->distribution ?? ['to' => [], 'cc' => []],
            'decisions' => $blank || !$form ? [] : $this->decisions($form, $mask && SensitiveDataMasker::isSickForm($companyId, $data)),
            'qr_url' => $form && !$blank ? route('hra.forms.show', $form->id) : null,
            'qr_svg' => $form && !$blank ? $this->qrDataUri(route('hra.forms.show', $form->id)) : null,
            'generated_at' => now()->format('Y-m-d H:i'),
        ];
    }

    private function display(array $field, mixed $raw, array $names, $airports, int $companyId, ?HrFormRequest $form): array
    {
        if ($raw === null || $raw === '') {
            return ['', ''];
        }
        switch ($field['type']) {
            case 'checkbox':
                return $raw ? ['Yes', 'نعم'] : ['', ''];
            case 'select':
                if (!empty($field['options'])) {
                    $opt = collect($field['options'])->firstWhere('value', (string) $raw);

                    return [$opt['label_en'] ?? (string) $raw, $opt['label_ar'] ?? ($opt['label_en'] ?? (string) $raw)];
                }
                if (($field['options_source'] ?? null) === 'airport') {
                    $a = $airports[(int) $raw] ?? null;

                    return [(string) ($a->name_en ?? ''), (string) ($a->name_ar ?? $a->name_en ?? '')];
                }

                return [(string) $raw, (string) $raw];
            case 'yes_no_na':
            case 'returned_status':
                return [ucfirst(str_replace('_', ' ', (string) $raw)), ucfirst(str_replace('_', ' ', (string) $raw))];
            case 'employee':
                $n = $names[(int) $raw] ?? null;

                return [(string) $n, (string) $n];
            case 'leave':
                $row = DB::table('hra_leave_details as d')->join('leave_applications as a', 'a.id', '=', 'd.leave_application_id')
                    ->where('d.created_by', $companyId)->where('d.leave_application_id', (int) $raw)->first(['d.kind', 'a.start_date', 'a.end_date']);
                $text = $row ? ucfirst($row->kind) . ' ' . substr((string) $row->start_date, 0, 10) . ' - ' . substr((string) $row->end_date, 0, 10) : '';

                return [$text, $text];
            case 'money':
            case 'number':
                $n = is_numeric($raw) ? rtrim(rtrim(number_format((float) $raw, 2, '.', ','), '0'), '.') : (string) $raw;

                return [$n, $n];
            default:
                // Lookup values that are numbers (days, years, salary) and plain text.
                if (is_float($raw) || is_int($raw)) {
                    $n = rtrim(rtrim(number_format((float) $raw, 2, '.', ','), '0'), '.');

                    return [$n, $n];
                }

                return [(string) $raw, (string) $raw];
        }
    }

    /** employee id => name for the employee-type fields of this form's data. */
    private function employeeNames(int $companyId, array $data): array
    {
        $ids = [];
        foreach ($data as $section) {
            foreach (['handover_to_employee_id', 'handed_over_to_employee_id'] as $key) {
                if (is_array($section) && !empty($section[$key])) {
                    $ids[] = (int) $section[$key];
                }
            }
        }
        if (!$ids) {
            return [];
        }

        return DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->where('e.created_by', $companyId)->whereIn('e.id', $ids)
            ->get(['e.id', 'e.employee_id as no', 'u.name'])->mapWithKeys(fn ($r) => [(int) $r->id => trim(($r->no ? $r->no . ' ' : '') . $r->name)])->all();
    }

    /** @return array{name_en: ?string, name_ar: ?string, logo_path: ?string} */
    private function establishment(int $companyId, ?int $employeeId): array
    {
        $est = $employeeId
            ? DB::table('hra_employee_profiles as hp')->join('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
                ->where('hp.employee_id', $employeeId)->where('hp.created_by', $companyId)->first(['es.name_en', 'es.name_ar', 'es.logo_path'])
            : null;
        if ($est) {
            return ['name_en' => $est->name_en, 'name_ar' => $est->name_ar, 'logo_path' => $est->logo_path];
        }
        $company = DB::table('users')->where('id', $companyId)->value('name');

        return ['name_en' => $company, 'name_ar' => null, 'logo_path' => null];
    }

    private function logoUri(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        foreach (['local', 'public'] as $disk) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    $binary = Storage::disk($disk)->get($path);
                    $info = @getimagesizefromstring($binary);
                    if ($info && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) && strlen($binary) <= 1024 * 1024) {
                        return 'data:' . $info['mime'] . ';base64,' . base64_encode($binary);
                    }
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    /** Decisions with a comment (returns, rejections, approver notes), newest round last. */
    private function decisions(HrFormRequest $form, bool $hideComments = false): array
    {
        if (!$form->approval_request_id) {
            return [];
        }
        $approval = HrApprovalRequest::forCompany((int) $form->created_by)->find($form->approval_request_id);
        if (!$approval) {
            return [];
        }
        $out = [];
        try {
            foreach ($this->engine->timeline($approval)['rounds'] as $round) {
                foreach ($round['steps'] as $step) {
                    if (!empty($step['comment']) && in_array($step['status'], ['approved', 'rejected', 'returned'], true)) {
                        $out[] = [
                            'round' => $round['round'], 'step_en' => $step['name_en'], 'step_ar' => $step['name_ar'], 'status' => $step['status'],
                            'by' => $step['acted_by']['name'] ?? null, 'at' => $step['acted_at'], 'comment' => $hideComments ? __('Hidden') : $step['comment'],
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $out;
    }

    // ------------------------------------------------------------ PDF

    /** PDF bytes of one form (or of the blank template when $form is null / $blank). */
    public function pdf(int $companyId, ?HrFormRequest $form, HrFormTemplate $template, HrFormTemplateVersion $version, bool $mask, bool $blank = false): string
    {
        $data = $this->viewData($companyId, $form, $template, $version, $mask, $blank, true);

        return $this->render($data);
    }

    public function render(array $data): string
    {
        if (!class_exists(\Mpdf\Mpdf::class)) {
            throw ValidationException::withMessages(['pdf' => __('PDF output is not available on this server.')]);
        }
        $html = view('hr-advanced::forms.pdf', ['d' => $data])->render();
        $mpdf = $this->newMpdf();
        $mpdf->SetTitle($data['template']['name_en'] . ($data['number'] ? ' ' . $data['number'] : ''));
        $mpdf->SetCreator('HR Advanced');
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    private function newMpdf(): \Mpdf\Mpdf
    {
        $tmp = storage_path('app/mpdf-tmp');
        if (!is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }

        return new \Mpdf\Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'orientation' => 'P', 'tempDir' => $tmp,
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'autoArabic' => true,
            'default_font' => 'dejavusans', 'default_font_size' => 9,
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 22, 'margin_footer' => 6,
            'useSubstitutions' => true,
        ]);
    }

    /** Writes the finished form's PDF (unmasked) to the private disk and records the path. */
    public function archive(HrFormRequest $form): string
    {
        $companyId = (int) $form->created_by;
        $template = HrFormTemplate::forCompany($companyId)->findOrFail($form->template_id);
        $version = HrFormTemplateVersion::forCompany($companyId)->findOrFail($form->template_version_id);
        $bytes = $this->pdf($companyId, $form, $template, $version, false);
        $path = 'hr-advanced/' . $companyId . '/forms/' . $form->id . '/final-' . preg_replace('/[^A-Za-z0-9-]/', '', $form->number) . '.pdf';
        app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->put($path, $bytes);
        $form->forceFill(['final_pdf_path' => $path])->save();

        return $path;
    }

    // ------------------------------------------------------------ bulk

    /**
     * Many forms as one merged PDF or a ZIP of PDFs. At most BULK_MAX (50) per call; the caller raises the time limit and deletes the file even when logging fails.
     * @param \Illuminate\Support\Collection<int, HrFormRequest> $forms already filtered to what the user may download
     * @return array{path: string, name: string, mime: string} a temporary file the caller sends and deletes
     */
    public function bulk(int $companyId, $forms, bool $mask, string $format): array
    {
        if ($forms->count() > self::BULK_MAX) {
            throw ValidationException::withMessages(['forms' => __('Select at most :n forms at a time.', ['n' => self::BULK_MAX])]);
        }
        if ($forms->isEmpty()) {
            throw ValidationException::withMessages(['forms' => __('No forms match.')]);
        }
        $templates = HrFormTemplate::forCompany($companyId)->get()->keyBy('id');
        $versions = HrFormTemplateVersion::forCompany($companyId)->whereIn('id', $forms->pluck('template_version_id'))->get()->keyBy('id');
        $pdfs = [];
        foreach ($forms as $form) {
            $pdfs[$form->number] = $this->pdf($companyId, $form, $templates[$form->template_id], $versions[$form->template_version_id], $mask);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'hrf');
        try {
            if ($format === 'zip') {
                $zip = new \ZipArchive();
                if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
                    throw new \RuntimeException('Could not create the ZIP file.');
                }
                foreach ($pdfs as $number => $bytes) {
                    $zip->addFromString(preg_replace('/[^A-Za-z0-9-]/', '', $number) . '.pdf', $bytes);
                }
                $zip->close();

                return ['path' => $tmp, 'name' => 'hr-forms.zip', 'mime' => 'application/zip'];
            }
            if (count($pdfs) === 1) {
                file_put_contents($tmp, reset($pdfs));
            } else {
                file_put_contents($tmp, $this->merge(array_values($pdfs)));
            }

            return ['path' => $tmp, 'name' => 'hr-forms.pdf', 'mime' => 'application/pdf'];
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw $e;
        }
    }

    /** Merges finished PDFs into one document (mPDF's FPDI import). */
    private function merge(array $pdfs): string
    {
        $mpdf = $this->newMpdf();
        foreach ($pdfs as $bytes) {
            $count = $mpdf->setSourceFile(\setasign\Fpdi\PdfParser\StreamReader::createByString($bytes));
            for ($i = 1; $i <= $count; $i++) {
                $mpdf->AddPage();
                $mpdf->useTemplate($mpdf->importPage($i));
            }
        }

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }
}
