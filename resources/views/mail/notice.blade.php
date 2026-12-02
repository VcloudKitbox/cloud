<!DOCTYPE html>
<html><body style="margin:0;background:#F3F4F6;font-family:Arial,Helvetica,sans-serif;color:#1D1F2C">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F3F4F6;padding:24px 0"><tr><td align="center">
<table width="560" cellpadding="0" cellspacing="0" style="background:#fff;border:1px solid #DDDFE6;border-radius:8px">
<tr><td style="padding:22px 28px;border-bottom:3px solid #0C4DC4"><img src="{{ asset('images/logo.png') }}" alt="Vcloud-Kitbox" height="40"></td></tr>
<tr><td style="padding:24px 28px;font-size:15px;line-height:1.6">
<h2 style="font-size:18px;margin:0 0 14px;color:#212434">{{ $heading }}</h2>
@foreach($lines as $l)<p style="margin:0 0 12px;white-space:pre-line">{{ $l }}</p>@endforeach
@if($url)<p style="margin:22px 0 6px"><a href="{{ $url }}" style="background:#0C4DC4;color:#fff;text-decoration:none;padding:11px 20px;border-radius:6px;display:inline-block;font-weight:bold">{{ $button ?? 'Open' }}</a></p>@endif
</td></tr>
<tr><td style="padding:16px 28px;border-top:1px solid #EAECF0;font-size:12px;color:#5C5F6C">{{ setting('company.name') }} · {{ setting('company.rc') }} · {{ str_replace("\n", ', ', (string) setting('company.address')) }}</td></tr>
</table></td></tr></table>
</body></html>
