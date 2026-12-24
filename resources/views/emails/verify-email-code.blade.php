@extends('emails.layout')

@php
    $lang = $locale ?? app()->getLocale();
    $side = $lang === 'ar' ? 'right' : 'left';
    $say = fn (string $key, array $with = []) => __("emails.verify_code.$key", $with, $lang);
    $text = "margin:0 0 16px;font-size:16px;line-height:26px;color:#3a4760;text-align:$side;";
    $small = "margin:0 0 6px;font-size:14px;line-height:22px;color:#5b6880;text-align:$side;";
@endphp

@section('title', $say('subject'))
@section('preview', $say('expire', ['count' => $expiresMinutes]))

@section('content')
<h1 style="margin:0 0 20px;font-size:24px;line-height:32px;font-weight:bold;color:#0f2044;text-align:{{ $side }};">{{ $say('heading') }}</h1>

<p style="{{ $text }}">{{ $say('greeting', ['name' => $user->name]) }}</p>
<p style="{{ $text }}">{{ $say('intro') }}</p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:24px 0 12px;">
    <tr>
        <td align="center" dir="ltr" bgcolor="#eef3ff" style="background:#eef3ff;border:1px solid #c3d4fb;border-radius:10px;padding:20px 12px;font-family:Consolas,Menlo,monospace;font-size:34px;line-height:40px;font-weight:bold;letter-spacing:8px;color:#0f2044;">{{ $code }}</td>
    </tr>
</table>
<p style="{{ $small }}margin-bottom:28px;">{{ $say('expire', ['count' => $expiresMinutes]) }}</p>

<p style="{{ $text }}">{{ $say('instruction') }}</p>
<p style="{{ $text }}">{{ $say('ignore') }}</p>
<p style="{{ $text }}margin-bottom:0;">{{ $say('closing') }}</p>
@endsection
