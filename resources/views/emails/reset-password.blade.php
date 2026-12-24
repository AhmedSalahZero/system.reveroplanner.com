@extends('emails.layout')

@php
    $lang = $locale ?? app()->getLocale();
    $side = $lang === 'ar' ? 'right' : 'left';
    $say = fn (string $key, array $with = []) => __("emails.reset_password.$key", $with, $lang);
    $text = "margin:0 0 16px;font-size:16px;line-height:26px;color:#3a4760;text-align:$side;";
    $small = "margin:0 0 6px;font-size:14px;line-height:22px;color:#5b6880;text-align:$side;";
@endphp

@section('title', $say('subject'))
@section('preview', $say('expire', ['count' => $expireMinutes]))

@section('content')
<h1 style="margin:0 0 20px;font-size:24px;line-height:32px;font-weight:bold;color:#0f2044;text-align:{{ $side }};">{{ $say('heading') }}</h1>

<p style="{{ $text }}">{{ $say('greeting', ['name' => $user->name]) }}</p>
<p style="{{ $text }}">{{ $say('intro') }}</p>

<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:28px 0 12px;">
    <tr>
        <td bgcolor="#1d54d8" style="background:#1d54d8;border-radius:10px;">
            <a href="{{ $url }}" style="display:inline-block;background:#1d54d8;border:1px solid #1d54d8;border-radius:10px;padding:14px 32px;font-size:16px;line-height:22px;font-weight:bold;color:#ffffff;text-decoration:none;">{{ $say('button') }}</a>
        </td>
    </tr>
</table>
<p style="{{ $small }}margin-bottom:28px;">{{ $say('expire', ['count' => $expireMinutes]) }}</p>

<p style="{{ $text }}">{{ $say('ignore') }}</p>
<p style="{{ $text }}margin-bottom:28px;">{{ $say('closing') }}</p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
    <tr>
        <td style="border-top:1px solid #e4eaf4;padding-top:20px;">
            <p style="{{ $small }}">{{ $say('fallback') }}</p>
            <p dir="ltr" style="margin:0;font-size:14px;line-height:22px;word-break:break-all;text-align:{{ $side }};"><a href="{{ $url }}" style="color:#1d54d8;text-decoration:underline;">{{ $url }}</a></p>
        </td>
    </tr>
</table>
@endsection
