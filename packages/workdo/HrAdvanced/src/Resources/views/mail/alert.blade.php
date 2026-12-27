{{-- Bilingual alert e-mail. $c = EmailDelivery content: title_en, title_ar, detail_en, detail_ar, employee, number, link. All values are escaped. --}}
<!DOCTYPE html>
<html>
<body style="margin:0;padding:16px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e4e4e7;border-radius:8px;">
    <tr><td style="padding:20px 24px;">
        <h2 style="margin:0 0 8px;font-size:18px;">{{ $c['title_en'] }}</h2>
        @if (!empty($c['employee']))<p style="margin:0 0 6px;font-size:14px;"><strong>Employee:</strong> {{ $c['employee'] }}</p>@endif
        @if (!empty($c['number']))<p style="margin:0 0 6px;font-size:14px;"><strong>Reference:</strong> {{ $c['number'] }}</p>@endif
        @if (!empty($c['detail_en']))<p style="margin:0 0 6px;font-size:14px;">{{ $c['detail_en'] }}</p>@endif
        <hr style="border:0;border-top:1px solid #e4e4e7;margin:16px 0;">
        <div dir="rtl" style="text-align:right;">
            <h2 style="margin:0 0 8px;font-size:18px;">{{ $c['title_ar'] }}</h2>
            @if (!empty($c['employee']))<p style="margin:0 0 6px;font-size:14px;"><strong>الموظف:</strong> {{ $c['employee'] }}</p>@endif
            @if (!empty($c['number']))<p style="margin:0 0 6px;font-size:14px;"><strong>المرجع:</strong> {{ $c['number'] }}</p>@endif
            @if (!empty($c['detail_ar']))<p style="margin:0 0 6px;font-size:14px;">{{ $c['detail_ar'] }}</p>@endif
        </div>
        @if (!empty($c['link']))
            <p style="margin:20px 0 0;"><a href="{{ $c['link'] }}" style="display:inline-block;background:#18181b;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;font-size:14px;">Open / فتح</a></p>
        @endif
    </td></tr>
</table>
</body>
</html>
