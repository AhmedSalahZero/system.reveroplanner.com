{{-- The look is written on the elements: Gmail can drop the <style> block, which only makes the email fit a phone better. --}}
@php
    $lang = $locale ?? app()->getLocale();
    $rtl = $lang === 'ar';
    $dir = $rtl ? 'rtl' : 'ltr';
    $side = $rtl ? 'right' : 'left';
    $font = $rtl ? 'Cairo,Tahoma,Arial,sans-serif' : 'Inter,Helvetica,Arial,sans-serif';
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>@yield('title')</title>
    <style>
        @media only screen and (max-width: 600px) {
            .outer { padding: 0 !important; }
            .card { border-radius: 0 !important; }
            .pad { padding-left: 24px !important; padding-right: 24px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#eef2f9;">
{{-- the line an inbox shows next to the subject --}}
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#eef2f9;font-size:1px;line-height:1px;">@yield('preview')</div>
<table role="presentation" dir="{{ $dir }}" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#eef2f9" style="background:#eef2f9;">
    <tr>
        <td class="outer" align="center" style="padding:40px 16px;">
            <table class="card" role="presentation" dir="{{ $dir }}" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="max-width:560px;background:#ffffff;border:1px solid #d9e1ef;border-radius:14px;border-collapse:separate;overflow:hidden;">
                <tr>
                    <td class="pad" bgcolor="#1d54d8" align="{{ $side }}" style="background:#1d54d8;padding:22px 40px;border-bottom:4px solid #ffc94d;">
                        <table role="presentation" dir="{{ $dir }}" cellspacing="0" cellpadding="0" border="0">
                            <tr>
                                <td width="48" height="48" align="center" valign="middle" bgcolor="#ffffff" style="background:#ffffff;border-radius:10px;">
                                    <img src="{{ url('/images/logo-mark.png') }}" width="28" height="32" alt="REVERO" style="display:block;margin:0 auto;border:0;color:#0a47a0;font-family:Arial,sans-serif;font-size:7px;font-weight:bold;">
                                </td>
                                <td style="padding-{{ $side }}:14px;font-family:{{ $font }};text-align:{{ $side }};">
                                    <span style="display:block;font-size:19px;line-height:24px;font-weight:bold;letter-spacing:1px;color:#ffffff;">REVERO</span>
                                    <span style="display:block;font-size:13px;line-height:20px;color:#d6e3ff;">{{ __('emails.footer_tagline', [], $lang) }}</span>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td class="pad" align="{{ $side }}" style="padding:36px 40px 32px;font-family:{{ $font }};">
                        @yield('content')
                    </td>
                </tr>
                <tr>
                    <td class="pad" bgcolor="#f7f9fd" style="background:#f7f9fd;border-top:1px solid #e4eaf4;padding:18px 40px;font-family:{{ $font }};">
                        <p style="margin:0;font-size:12px;line-height:20px;color:#5b6880;text-align:{{ $side }};"><span dir="ltr">© {{ date('Y') }} {{ config('app.name') }}</span></p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
