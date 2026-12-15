<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f6fb;font-family:'Segoe UI',Tahoma,Arial,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6fb;padding:24px 0;">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(15,45,89,.08);">
                <tr>
                    <td style="background:#0f2d59;padding:18px 24px;color:#ffffff;">
                        <div style="font-size:18px;font-weight:700;">{{ config('app.name', 'ALA ORBIT') }}</div>
                        <div style="font-size:13px;opacity:.85;">إشعار حركة مالية — المحاسبة</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px;">
                        @if($recipientName)
                            <p style="margin:0 0 12px;font-size:15px;">عزيزي <strong>{{ $recipientName }}</strong>،</p>
                        @endif

                        <div style="font-size:14px;line-height:1.9;">{!! $bodyHtml !!}</div>

                        @if(!empty($rows))
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px;border-collapse:collapse;font-size:13px;">
                                @foreach($rows as $row)
                                    <tr>
                                        <td style="padding:8px 10px;background:#f8fafc;border:1px solid #e5e7eb;width:40%;color:#475569;">{{ $row['label'] }}</td>
                                        <td style="padding:8px 10px;border:1px solid #e5e7eb;font-weight:600;">{{ $row['value'] }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif

                        @if($actionUrl)
                            <p style="margin:24px 0 0;">
                                <a href="{{ $actionUrl }}" style="display:inline-block;background:#0f2d59;color:#ffffff;text-decoration:none;padding:11px 22px;border-radius:8px;font-size:14px;font-weight:600;">
                                    {{ $actionText ?: 'فتح في النظام' }}
                                </a>
                            </p>
                            <p style="margin:14px 0 0;font-size:12px;color:#64748b;word-break:break-all;">{{ $actionUrl }}</p>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding:14px 24px;background:#f8fafc;color:#64748b;font-size:12px;border-top:1px solid #e5e7eb;">
                        هذه رسالة تلقائية من نظام {{ config('app.name', 'ALA ORBIT') }} — لا تحتاج إلى رد.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
