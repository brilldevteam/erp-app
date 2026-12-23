<?php

namespace Workdo\HrAdvanced\Services\Settlement;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrSettlement;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\Forms\FormLookupService;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Print data and PDF of the final settlement (A4, English and Arabic labels, same look as the HR forms). One display array feeds the
 * browser print page (Inertia `HrAdvanced/Settlements/Print`) and the PDF view, so they always agree.
 *
 * Masking: every money figure, the years of service and the QID are hidden for a viewer without view-hra-sensitive-data (screen and PDF).
 * The archived copy written when the settlement is posted is unmasked and only served to users who may see sensitive data.
 */
class SettlementPdfService
{
    /** line kind => [English, Arabic] */
    public const KIND_LABELS = [
        'salary' => ['Salary to last working day (paid by payroll)', 'الراتب حتى آخر يوم عمل (يصرف مع الرواتب)'],
        'leave' => ['Unused leave payout', 'بدل الإجازة غير المستخدمة'],
        'eos' => ['End of service', 'مكافأة نهاية الخدمة'],
        'ticket' => ['Air ticket', 'تذكرة السفر'],
        'addition' => ['Addition', 'إضافة'],
        'loan' => ['Outstanding loan', 'قرض مستحق'],
        'charge' => ['Charge for company property', 'خصم عهدة الشركة'],
        'deduction' => ['Deduction', 'خصم'],
    ];

    public function __construct(
        private SettlementService $settlements,
        private FormLookupService $lookups,
        private ApprovalEngine $engine,
    ) {
    }

    public function viewData(HrSettlement $settlement, bool $mask, bool $withImages = true): array
    {
        $companyId = (int) $settlement->created_by;
        $case = HrExitCase::forCompany($companyId)->findOrFail($settlement->exit_case_id);
        $lookup = $this->lookups->forEmployee($companyId, (int) $settlement->employee_id);
        if ($mask && !empty($lookup['qid_number'])) {
            $lookup['qid_number'] = SensitiveDataMasker::mask($lookup['qid_number']);
        }
        $est = DB::table('hra_employee_profiles as hp')->join('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->where('hp.employee_id', $settlement->employee_id)->where('hp.created_by', $companyId)->first(['es.name_en', 'es.name_ar', 'es.logo_path']);
        $companyName = $est->name_en ?? DB::table('users')->where('id', $companyId)->value('name');
        $present = $this->settlements->present($settlement->loadMissing('lines'), $mask);

        $decisions = [];
        $approval = $settlement->approval_request_id ? HrApprovalRequest::forCompany($companyId)->find($settlement->approval_request_id) : null;
        if ($approval) {
            try {
                $rounds = $this->engine->timeline($approval)['rounds'];
                foreach (array_slice($rounds, -1) as $round) {
                    foreach ($round['steps'] as $step) {
                        if (in_array($step['status'], ['approved', 'rejected', 'returned'], true)) {
                            $decisions[] = [
                                'step_en' => $step['name_en'], 'step_ar' => $step['name_ar'], 'status' => $step['status'],
                                'by' => $step['acted_by']['name'] ?? null, 'at' => $step['acted_at'], 'comment' => $step['comment'],
                            ];
                        }
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return [
            'number' => $present['number'], 'status' => $settlement->status, 'mask' => $mask,
            'company' => ['name_en' => $companyName, 'name_ar' => $est->name_ar ?? null, 'logo' => $withImages ? $this->logoUri($est->logo_path ?? null) : null],
            'employee' => [
                'name' => $lookup['name'], 'employee_no' => $lookup['employee_no'], 'job_title' => $lookup['job_title'], 'department' => $lookup['department'],
                'nationality' => $lookup['nationality'], 'joining_date' => $lookup['joining_date'], 'qid_number' => $lookup['qid_number'],
            ],
            'case' => ['exit_type' => $case->exit_type, 'last_working_day' => $case->last_working_day->toDateString(), 'reason' => $case->reason, 'residence_outcome' => $case->residence_outcome],
            'settlement' => $present,
            'kind_labels' => self::KIND_LABELS,
            'decisions' => $decisions,
            'qr_svg' => $this->qrDataUri(route('hra.settlements.show', $settlement->id)),
            'generated_at' => now()->format('Y-m-d H:i'),
        ];
    }

    /** PDF bytes. Masked copies are rendered on demand; unmasked ones are archived when the settlement is posted. */
    public function render(HrSettlement $settlement, bool $mask): string
    {
        if (!class_exists(\Mpdf\Mpdf::class)) {
            throw ValidationException::withMessages(['pdf' => __('PDF output is not available on this server.')]);
        }
        $data = $this->viewData($settlement, $mask, true);
        $html = view('hr-advanced::settlement.pdf', ['d' => $data])->render();
        $tmp = storage_path('app/mpdf-tmp');
        if (!is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'orientation' => 'P', 'tempDir' => $tmp,
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'autoArabic' => true,
            'default_font' => 'dejavusans', 'default_font_size' => 9,
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 22, 'margin_footer' => 6,
            'useSubstitutions' => true,
        ]);
        $mpdf->SetTitle('Final settlement ' . $data['number']);
        $mpdf->SetCreator('HR Advanced');
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    /** The posted settlement's archived PDF (unmasked) for viewers who may see sensitive data, else a masked copy rendered now. */
    public function forViewer(HrSettlement $settlement, bool $mask): string
    {
        if (!$mask && $settlement->final_pdf_path && Storage::disk('local')->exists($settlement->final_pdf_path)) {
            return app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->get($settlement->final_pdf_path);
        }

        return $this->render($settlement, $mask);
    }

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

            return 'data:image/svg+xml;base64,' . base64_encode((new \BaconQrCode\Writer($renderer))->writeString($url));
        } catch (\Throwable) {
            return null;
        }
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
}
