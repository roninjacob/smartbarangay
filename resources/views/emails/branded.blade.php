<!DOCTYPE html>
<html lang="en">
{{-- The one HTML email layout (EmailContent $email). Tables and inline styles because mail apps need them; the
     colours are the Warm Civic light tokens. Solid backgrounds keep it readable when Gmail darkens it. --}}
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $email->subject }}</title>
    <style>
        @media (max-width: 480px) { .em-card { padding: 24px 20px !important; } .em-button { display: block !important; } }
        @media (prefers-color-scheme: dark) {
            .em-page { background: #0F1B2D !important; } .em-card { background: #17263C !important; border-color: #2B3F5C !important; }
            .em-ink, .em-fact-value { color: #F2F6FC !important; } .em-text { color: #D3DEEC !important; } .em-muted { color: #A9B8CC !important; }
            .em-panel { background: #1F3149 !important; } .em-smart, .em-link { color: #A9CBF5 !important; } .em-gold { color: #E9B949 !important; }
        }
    </style>
</head>
<body class="em-page" style="margin:0;padding:0;background:#F4F7FB;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $email->lines[0] ?? $email->subject }}</div>
<table role="presentation" class="em-page" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F7FB;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <tr><td align="center" style="padding:28px 12px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
            <tr><td style="padding:0 4px 18px;">
                <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                    <td style="padding-right:12px;"><img src="{{ $email::logoUrl() }}" width="48" height="48" alt="SmartBarangay logo" style="display:block;width:48px;height:48px;border:0;border-radius:12px;"></td>
                    <td style="line-height:1.3;">
                        <span style="font-size:21px;font-weight:800;"><span class="em-smart" style="color:#1E4E8C;">Smart</span><span class="em-gold" style="color:#7D5608;">Barangay</span></span><br>
                        <span class="em-muted" style="color:#566479;font-size:13px;">Barangay Calayo, Nasugbu, Batangas</span>
                    </td>
                </tr></table>
            </td></tr>
            <tr><td class="em-card" style="padding:32px;border:1px solid #DDE5F0;border-top:4px solid #E0B14A;border-radius:16px;background:#FFFFFF;">
                <p class="em-ink" style="margin:0 0 16px;color:#14213D;font-size:18px;font-weight:700;">{{ $email->greeting }}</p>
                @foreach($email->lines as $line)
                    <p class="em-text" style="margin:0 0 14px;color:#344257;font-size:16px;line-height:1.6;">{{ $line }}</p>
                @endforeach
                @if($email->quote)
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 18px;"><tr><td class="em-panel" style="padding:14px 16px;border-left:4px solid #E9B949;border-radius:8px;background:#FBF3DE;">
                        <p class="em-ink" style="margin:0 0 4px;color:#14213D;font-size:13px;font-weight:700;">Message from the barangay office</p>
                        <p class="em-text" style="margin:0;color:#344257;font-size:15px;line-height:1.6;white-space:pre-line;">{{ $email->quote }}</p>
                    </td></tr></table>
                @endif
                @if($email->facts !== [])
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="em-panel" style="margin:4px 0 18px;border-radius:10px;background:#F4F7FB;">
                        @foreach($email->facts as $label => $value)
                            <tr>
                                <td class="em-muted" valign="top" style="width:38%;padding:10px 8px 10px 16px;color:#566479;font-size:14px;">{{ $label }}</td>
                                <td class="em-fact-value" valign="top" style="padding:10px 16px 10px 8px;color:#14213D;font-size:15px;font-weight:600;">{{ $value }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
                @if($email->action && $email->url)
                    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 20px;"><tr><td style="border-radius:10px;background:#1E4E8C;">
                        <a class="em-button" href="{{ $email->url }}" style="display:inline-block;padding:14px 26px;border-radius:10px;background:#1E4E8C;color:#FFFFFF;font-size:16px;font-weight:700;text-align:center;text-decoration:none;">{{ $email->action }}</a>
                    </td></tr></table>
                    @if($email->secondAction && $email->secondUrl)
                        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:-8px 0 20px;"><tr><td class="em-panel" style="border-radius:10px;background:#FBF3DE;">
                            <a class="em-button em-ink" href="{{ $email->secondUrl }}" style="display:inline-block;padding:12px 24px;border:2px solid #E0B14A;border-radius:10px;color:#14213D;font-size:16px;font-weight:700;text-align:center;text-decoration:none;">{{ $email->secondAction }}</a>
                        </td></tr></table>
                    @endif
                @endif
                @foreach($email->closing as $line)
                    <p class="em-text" style="margin:0 0 12px;color:#344257;font-size:15px;line-height:1.6;">{{ $line }}</p>
                @endforeach
                @if($email->action && $email->url)
                    <p class="em-muted" style="margin:14px 0 0;color:#566479;font-size:13px;line-height:1.5;">If the button does not work, copy this link into your browser:<br><a class="em-link" href="{{ $email->url }}" style="color:#1E4E8C;word-break:break-all;">{{ $email->url }}</a></p>
                @endif
            </td></tr>
            <tr><td class="em-muted" align="center" style="padding:20px 12px 0;color:#566479;font-size:13px;line-height:1.6;">
                <strong>Barangay Calayo, Nasugbu, Batangas</strong><br>{{ $email->reason }}
                @if($email->optional)<br><a class="em-link" href="{{ $email::preferencesUrl() }}" style="color:#1E4E8C;">Change your email preferences</a>@endif
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
