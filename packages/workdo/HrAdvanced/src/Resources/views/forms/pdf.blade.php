{{-- HR form, A4 portrait, rendered by mPDF (Services/Forms/FormPdfService). $d = FormPdfService::viewData(). All values are escaped. --}}
@php
    $dash = fn ($v) => ($v === null || $v === '') ? '-' : $v;
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: dejavusans, sans-serif; font-size: 9pt; color: #111; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; }
    .head td { padding: 2px 4px; }
    .company { text-align: center; font-weight: bold; font-size: 11pt; }
    .company-ar { text-align: center; font-size: 11pt; }
    .box td { border: 0.4pt solid #444; padding: 2px 5px; font-size: 8pt; }
    .title { background: #222; color: #fff; padding: 4px 6px; font-size: 11pt; font-weight: bold; }
    .title-ar { background: #222; color: #fff; padding: 4px 6px; font-size: 11pt; font-weight: bold; text-align: right; }
    .section { margin-top: 7pt; }
    .sec-head td { background: #e8e8e8; border: 0.4pt solid #444; padding: 3px 6px; font-weight: bold; }
    .fields td { border: 0.4pt solid #999; padding: 3px 5px; }
    .lbl { width: 30%; color: #333; }
    .lbl-ar { width: 30%; color: #333; text-align: right; }
    .val { width: 40%; font-weight: bold; text-align: center; }
    .items th { background: #f1f1f1; border: 0.4pt solid #666; padding: 3px 4px; font-size: 8pt; }
    .items td { border: 0.4pt solid #999; padding: 3px 4px; }
    .sig td { border: 0.4pt solid #999; padding: 3px 6px; }
    .sig-img { height: 38px; }
    .muted { color: #666; font-size: 8pt; }
    .conditions { font-size: 9pt; line-height: 1.5; }
    .ar { direction: rtl; text-align: right; }
    .blank-line { border-bottom: 0.4pt solid #444; height: 22px; }
    .decisions td { border: 0.4pt solid #999; padding: 3px 5px; font-size: 8pt; }
</style>
</head>
<body>
<htmlpagefooter name="hrfooter">
    <table style="border-top: 0.4pt solid #444;">
        <tr>
            <td style="width: 38%; font-size: 8pt;">
                @if($d['number']) {{ $d['number'] }} @else {{ __('Blank form') }} @endif<br>
                {{ $d['template']['name_en'] }}
            </td>
            <td style="width: 34%; text-align: center; font-size: 8pt;">
                Page {PAGENO} of {nbpg}<br><span lang="ar" dir="rtl">صفحة {PAGENO} من {nbpg}</span>
            </td>
            <td style="width: 28%; text-align: right;">
                @if($d['qr_url'])
                    @if($d['qr_svg'])<img src="{{ $d['qr_svg'] }}" width="60" height="60" />@endif
                @endif
            </td>
        </tr>
    </table>
</htmlpagefooter>
<sethtmlpagefooter name="hrfooter" value="on" />

<table class="head">
    <tr>
        <td style="width: 15%;">
            @if($d['company']['logo']) <img src="{{ $d['company']['logo'] }}" style="height: 48px;"> @endif
        </td>
        <td style="width: 52%;">
            <div class="company">{{ $dash($d['company']['name_en']) }}</div>
            @if($d['company']['name_ar'])<div class="company-ar" lang="ar" dir="rtl">{{ $d['company']['name_ar'] }}</div>@endif
        </td>
        <td style="width: 33%;">
            <table class="box">
                <tr><td>Format No. / رقم النموذج</td><td>{{ $dash($d['format']['format_no']) }}</td></tr>
                <tr><td>Issue date / تاريخ الإصدار</td><td>{{ $dash($d['format']['issue_date']) }}</td></tr>
                <tr><td>Revision no. / رقم المراجعة</td><td>{{ $d['format']['revision'] }}</td></tr>
                <tr><td>Revision date / تاريخ المراجعة</td><td>{{ $dash($d['format']['revision_date']) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table style="margin-top: 6pt;">
    <tr>
        <td class="title" style="width: 55%;">{{ $d['template']['name_en'] }}</td>
        <td class="title-ar" style="width: 45%;" lang="ar" dir="rtl">{{ $d['template']['name_ar'] }}</td>
    </tr>
</table>
<table style="margin-top: 3pt;">
    <tr>
        <td style="width: 50%;">@if($d['number']) <b>{{ __('Request no.') }}:</b> {{ $d['number'] }} @else <b>{{ __('Request no.') }}:</b> ____________ @endif</td>
        <td style="width: 50%; text-align: right;" class="muted">{{ __('Printed') }}: {{ $d['generated_at'] }}</td>
    </tr>
</table>

@foreach($d['sections'] as $section)
    <div class="section">
        <table>
            <tr class="sec-head">
                <td style="width: 55%;">{{ $section['title_en'] }}</td>
                <td style="width: 45%; text-align: right;" lang="ar" dir="rtl">{{ $section['title_ar'] }}</td>
            </tr>
        </table>
        @if(count($section['fields']))
            <table class="fields">
                @foreach($section['fields'] as $f)
                    <tr>
                        <td class="lbl">{{ $f['label_en'] }}</td>
                        <td class="val">
                            @if($f['type'] === 'checkbox')
                                {{ $f['checked'] ? '☑' : '☐' }}
                            @elseif($d['blank'])
                                &nbsp;
                            @elseif($f['hidden'])
                                <i>{{ $f['value_en'] }} / <span lang="ar">{{ $f['value_ar'] }}</span></i>
                            @elseif($f['is_lookup'] || ($f['value_en'] === '' ))
                                {{ $dash($f['value_en']) }}
                            @elseif($f['value_en'] === $f['value_ar'])
                                {{ $f['value_en'] }}
                            @else
                                {{ $f['value_en'] }} / <span lang="ar">{{ $f['value_ar'] }}</span>
                            @endif
                        </td>
                        <td class="lbl-ar" lang="ar" dir="rtl">{{ $f['label_ar'] }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
        @if(count($section['items']))
            <table class="items" style="margin-top: 2pt;">
                <tr>
                    <th style="width: 34%;">Item / Description</th>
                    <th style="width: 26%;" lang="ar" dir="rtl">البند / الوصف</th>
                    <th style="width: 14%;">Status / الحالة</th>
                    @if($section['item_value'])<th style="width: 10%;">Value / القيمة</th>@endif
                    <th>Remarks / ملاحظات</th>
                </tr>
                @foreach($section['items'] as $it)
                    <tr>
                        <td>{{ $it['label_en'] }}</td>
                        <td lang="ar" dir="rtl" class="ar">{{ $it['label_ar'] }}</td>
                        <td style="text-align: center;">{{ $d['blank'] ? '' : ($it['status_en'] ? $it['status_en'] . ' / ' : '') }}@if(!$d['blank'] && $it['status_ar'])<span lang="ar">{{ $it['status_ar'] }}</span>@endif</td>
                        @if($section['item_value'])<td style="text-align: center;">{{ $d['blank'] || $it['value'] === null ? '' : number_format((float) $it['value'], 2) }}</td>@endif
                        <td>{{ $d['blank'] ? '' : $it['remarks'] }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
        @if($section['is_signable'])
            <table class="sig" style="margin-top: 2pt;">
                <tr>
                    <td style="width: 34%;">
                        Signature and date / التوقيع والتاريخ
                    </td>
                    <td style="width: 66%;">
                        @if($section['signature'])
                            @if($section['signature']['image'])<img class="sig-img" src="{{ $section['signature']['image'] }}"><br>@endif
                            <b>{{ $section['signature']['signer_name'] }}</b>
                            @if($section['signature']['signer_role']) - {{ $section['signature']['signer_role'] }} @endif
                            <br><span class="muted">{{ $section['signature']['signed_at'] }}
                            @if($section['signature']['on_behalf_of']) ({{ __('on behalf of') }} {{ $section['signature']['on_behalf_of'] }}) @endif</span>
                        @else
                            <div class="blank-line">&nbsp;</div>
                        @endif
                    </td>
                </tr>
            </table>
        @endif
    </div>
@endforeach

@if(count($d['decisions']))
    <div class="section">
        <table><tr class="sec-head"><td>Comments / التعليقات</td></tr></table>
        <table class="decisions">
            @foreach($d['decisions'] as $c)
                <tr>
                    <td style="width: 24%;">{{ $c['step_en'] }}<br><span class="muted">{{ ucfirst($c['status']) }} - {{ __('Round') }} {{ $c['round'] }}</span></td>
                    <td>{{ $c['comment'] }}<br><span class="muted">{{ $c['by'] }} {{ $c['at'] }}</span></td>
                </tr>
            @endforeach
        </table>
    </div>
@endif

@if(count($d['distribution']['to'] ?? []) || count($d['distribution']['cc'] ?? []))
    <table style="margin-top: 6pt;">
        <tr>
            <td class="muted" style="width: 55%;">
                To: {{ collect($d['distribution']['to'])->pluck('en')->implode(', ') }}
                &nbsp; Cc: {{ collect($d['distribution']['cc'])->pluck('en')->implode(', ') }}
            </td>
            <td class="muted ar" style="width: 45%;" lang="ar" dir="rtl">
                إلى: {{ collect($d['distribution']['to'])->pluck('ar')->implode('، ') }}
                &nbsp; نسخة: {{ collect($d['distribution']['cc'])->pluck('ar')->implode('، ') }}
            </td>
        </tr>
    </table>
@endif

@if(!empty($d['conditions']['en']) || !empty($d['conditions']['ar']))
    <pagebreak />
    <table>
        <tr>
            <td class="title" style="width: 55%;">{{ $d['template']['name_en'] }} - {{ __('Conditions') }}</td>
            <td class="title-ar" style="width: 45%;" lang="ar" dir="rtl">الشروط</td>
        </tr>
    </table>
    <table style="margin-top: 6pt;">
        <tr>
            <td style="width: 50%; padding-right: 8pt;"><div class="conditions">{!! nl2br(e($d['conditions']['en'])) !!}</div></td>
            <td style="width: 50%; padding-left: 8pt;" lang="ar" dir="rtl"><div class="conditions ar">{!! nl2br(e($d['conditions']['ar'])) !!}</div></td>
        </tr>
    </table>
@endif
</body>
</html>
