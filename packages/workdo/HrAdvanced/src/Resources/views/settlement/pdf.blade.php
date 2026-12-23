{{-- Final settlement, A4 portrait, rendered by mPDF (Services/Settlement/SettlementPdfService). $d = SettlementPdfService::viewData(). All values are escaped. --}}
@php
    $dash = fn ($v) => ($v === null || $v === '') ? '-' : $v;
    $mask = $d['mask'];
    $s = $d['settlement'];
    $money = fn ($v) => $mask ? '****' : ($v === null ? '-' : number_format((float) $v, 2));
    $types = [
        'resignation' => ['Resignation', 'استقالة'], 'termination' => ['Termination', 'إنهاء خدمات'], 'illness' => ['Illness or health problems', 'مرض ومشاكل صحية'],
        'contract_end_1y' => ['Finished contract (1 year)', 'انتهاء عقد العمل (سنة)'], 'contract_end_2y' => ['Finished contract (2 years)', 'انتهاء عقد العمل (سنتين)'],
        'absconded' => ['Absconded', 'ترك العمل'], 'death' => ['Death', 'وفاة'],
    ];
    $type = $types[$d['case']['exit_type']] ?? [$d['case']['exit_type'], $d['case']['exit_type']];
    $totals = [
        ['Unused leave payout', 'بدل الإجازة غير المستخدمة', $s['leave_amount'], false],
        ['End of service', 'مكافأة نهاية الخدمة', $s['eos_amount'], false],
        ['Air ticket', 'تذكرة السفر', $s['ticket_amount'], false],
        ['Additions', 'إضافات', $s['additions_total'], false],
        ['Outstanding loans', 'قروض مستحقة', $s['loan_balance'], true],
        ['Charges for company property', 'خصم عهدة الشركة', $s['charges_total'], true],
        ['Other deductions', 'خصومات أخرى', $s['deductions_total'], true],
    ];
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: dejavusans, sans-serif; font-size: 9pt; color: #111; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; }
    .company { text-align: center; font-weight: bold; font-size: 11pt; }
    .company-ar { text-align: center; font-size: 11pt; }
    .title { background: #222; color: #fff; padding: 4px 6px; font-size: 11pt; font-weight: bold; }
    .title-ar { background: #222; color: #fff; padding: 4px 6px; font-size: 11pt; font-weight: bold; text-align: right; }
    .section { margin-top: 8pt; }
    .sec-head td { background: #e8e8e8; border: 0.4pt solid #444; padding: 3px 6px; font-weight: bold; }
    .fields td { border: 0.4pt solid #999; padding: 3px 5px; }
    .lbl { width: 28%; color: #333; }
    .lbl-ar { width: 28%; color: #333; text-align: right; }
    .val { width: 44%; font-weight: bold; text-align: center; }
    .lines th { background: #f1f1f1; border: 0.4pt solid #666; padding: 3px 4px; font-size: 8pt; }
    .lines td { border: 0.4pt solid #999; padding: 3px 4px; }
    .num { text-align: right; white-space: nowrap; }
    .total td { background: #f6f6f6; font-weight: bold; }
    .net td { background: #222; color: #fff; font-weight: bold; font-size: 10pt; padding: 5px; }
    .muted { color: #666; font-size: 8pt; }
    .ar { direction: rtl; text-align: right; }
    .sig td { border: 0.4pt solid #999; padding: 4px 6px; height: 40px; }
</style>
</head>
<body>
<htmlpagefooter name="hrfooter">
    <table style="border-top: 0.4pt solid #444;">
        <tr>
            <td style="width: 38%; font-size: 8pt;">{{ $d['number'] }}<br>Final settlement</td>
            <td style="width: 34%; text-align: center; font-size: 8pt;">
                Page {PAGENO} of {nbpg}<br><span lang="ar" dir="rtl">صفحة {PAGENO} من {nbpg}</span>
            </td>
            <td style="width: 28%; text-align: right;">@if($d['qr_svg'])<img src="{{ $d['qr_svg'] }}" width="60" height="60" />@endif</td>
        </tr>
    </table>
</htmlpagefooter>
<sethtmlpagefooter name="hrfooter" value="on" />

<table>
    <tr>
        <td style="width: 18%;">@if($d['company']['logo']) <img src="{{ $d['company']['logo'] }}" style="height: 48px;"> @endif</td>
        <td style="width: 64%;">
            <div class="company">{{ $dash($d['company']['name_en']) }}</div>
            @if($d['company']['name_ar'])<div class="company-ar" lang="ar" dir="rtl">{{ $d['company']['name_ar'] }}</div>@endif
        </td>
        <td style="width: 18%;"></td>
    </tr>
</table>

<table style="margin-top: 6pt;">
    <tr>
        <td class="title" style="width: 55%;">Final settlement</td>
        <td class="title-ar" style="width: 45%;" lang="ar" dir="rtl">المخالصة النهائية</td>
    </tr>
</table>
<table style="margin-top: 3pt;">
    <tr>
        <td style="width: 50%;"><b>{{ __('Settlement no.') }}:</b> {{ $d['number'] }}</td>
        <td style="width: 50%; text-align: right;" class="muted">{{ __('Printed') }}: {{ $d['generated_at'] }} &nbsp; {{ ucfirst($d['status']) }}</td>
    </tr>
</table>

<div class="section">
    <table><tr class="sec-head"><td style="width: 55%;">Employee</td><td style="width: 45%; text-align: right;" lang="ar" dir="rtl">الموظف</td></tr></table>
    <table class="fields">
        <tr><td class="lbl">Employee name</td><td class="val">{{ $dash($d['employee']['name']) }}</td><td class="lbl-ar" lang="ar" dir="rtl">اسم الموظف</td></tr>
        <tr><td class="lbl">Employee number</td><td class="val">{{ $dash($d['employee']['employee_no']) }}</td><td class="lbl-ar" lang="ar" dir="rtl">رقم الموظف</td></tr>
        <tr><td class="lbl">Designation</td><td class="val">{{ $dash($d['employee']['job_title']) }}</td><td class="lbl-ar" lang="ar" dir="rtl">المهنة</td></tr>
        <tr><td class="lbl">Department</td><td class="val">{{ $dash($d['employee']['department']) }}</td><td class="lbl-ar" lang="ar" dir="rtl">القسم</td></tr>
        <tr><td class="lbl">Nationality</td><td class="val">{{ $dash($d['employee']['nationality']) }}</td><td class="lbl-ar" lang="ar" dir="rtl">الجنسية</td></tr>
        <tr><td class="lbl">ID no.</td><td class="val">{{ $dash($d['employee']['qid_number']) }}</td><td class="lbl-ar" lang="ar" dir="rtl">رقم البطاقة</td></tr>
        <tr><td class="lbl">Date of joining</td><td class="val">{{ $dash($d['employee']['joining_date']) }}</td><td class="lbl-ar" lang="ar" dir="rtl">تاريخ الالتحاق</td></tr>
        <tr><td class="lbl">Last working day</td><td class="val">{{ $d['case']['last_working_day'] }}</td><td class="lbl-ar" lang="ar" dir="rtl">آخر يوم عمل</td></tr>
        <tr><td class="lbl">Type of exit</td><td class="val">{{ $type[0] }} / <span lang="ar">{{ $type[1] }}</span></td><td class="lbl-ar" lang="ar" dir="rtl">نوع إنهاء الخدمة</td></tr>
        <tr><td class="lbl">Years of service</td><td class="val">{{ $mask ? '****' : $dash($s['years_of_service']) }}</td><td class="lbl-ar" lang="ar" dir="rtl">سنوات الخدمة</td></tr>
        <tr><td class="lbl">Basic salary</td><td class="val">{{ $money($s['basic_salary']) }}</td><td class="lbl-ar" lang="ar" dir="rtl">الراتب الأساسي</td></tr>
    </table>
</div>

<div class="section">
    <table><tr class="sec-head"><td style="width: 55%;">Settlement details</td><td style="width: 45%; text-align: right;" lang="ar" dir="rtl">تفاصيل المخالصة</td></tr></table>
    <table class="lines">
        <tr>
            <th style="width: 40%;">Description</th>
            <th style="width: 22%;" lang="ar" dir="rtl">البيان</th>
            <th style="width: 14%;">Type / النوع</th>
            <th style="width: 24%;">Amount / المبلغ</th>
        </tr>
        @foreach($s['lines'] as $line)
            <tr>
                <td>{{ $line['label'] }}@if($line['notes'])<br><span class="muted">{{ $line['notes'] }}</span>@endif</td>
                <td lang="ar" dir="rtl" class="ar">{{ $d['kind_labels'][$line['kind']][1] ?? '' }}</td>
                <td style="text-align: center;">{{ $line['direction'] === 'payment' ? 'Payment / دفع' : 'Deduction / خصم' }}</td>
                <td class="num">@if($line['direction'] === 'deduction')- @endif{{ $money($line['amount']) }}@if(!$line['post_to_payroll'])<br><span class="muted">Info / للعلم</span>@endif</td>
            </tr>
        @endforeach
        @if(!count($s['lines']))
            <tr><td colspan="4" style="text-align: center;" class="muted">-</td></tr>
        @endif
    </table>

    <table class="lines" style="margin-top: 6pt;">
        @foreach($totals as $row)
            <tr>
                <td style="width: 40%;">{{ $row[0] }}</td>
                <td style="width: 36%;" lang="ar" dir="rtl" class="ar">{{ $row[1] }}</td>
                <td style="width: 24%;" class="num">@if($row[3])- @endif{{ $money($row[2]) }}</td>
            </tr>
        @endforeach
        <tr class="net">
            <td>Net settlement @if(!$mask && $s['employee_owes'])(owed by the employee)@endif</td>
            <td lang="ar" dir="rtl" class="ar">صافي المخالصة @if(!$mask && $s['employee_owes'])(مستحق على الموظف)@endif</td>
            <td class="num">{{ $money($s['net_amount']) }}</td>
        </tr>
    </table>
    <p class="muted">Salary up to the last working day is paid by payroll and is not part of the net amount. / الراتب حتى آخر يوم عمل يصرف مع الرواتب وليس جزءا من صافي المخالصة.</p>
</div>

@if(count($d['decisions']))
    <div class="section">
        <table><tr class="sec-head"><td>Approvals / الموافقات</td></tr></table>
        <table class="lines">
            @foreach($d['decisions'] as $c)
                <tr>
                    <td style="width: 30%;">{{ $c['step_en'] }}<br><span class="muted" lang="ar">{{ $c['step_ar'] }}</span></td>
                    <td style="width: 14%;">{{ ucfirst($c['status']) }}</td>
                    <td>{{ $c['by'] }} {{ $c['at'] }}@if($c['comment'])<br><span class="muted">{{ $c['comment'] }}</span>@endif</td>
                </tr>
            @endforeach
        </table>
    </div>
@endif

<div class="section">
    <table class="sig">
        <tr>
            <td style="width: 33%;">Prepared by / أعده<br><span class="muted">&nbsp;</span></td>
            <td style="width: 34%;">Employee acknowledgement / إقرار الموظف<br><span class="muted">&nbsp;</span></td>
            <td style="width: 33%;">Approved by / اعتمده<br><span class="muted">&nbsp;</span></td>
        </tr>
    </table>
</div>
</body>
</html>
