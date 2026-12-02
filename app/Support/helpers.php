<?php

use App\Support\Icons;
use App\Support\Money;
use App\Support\Settings;

if (!function_exists('icon')) {
    function icon(string $name, int $size = 18, string $class = ''): \Illuminate\Support\HtmlString { return new \Illuminate\Support\HtmlString(Icons::svg($name, $size, $class)); }
}
if (!function_exists('money')) {
    function money($v, ?string $currency = null): string
    {
        if (!$currency) return number_format((float) $v, 2);
        $v = (float) $v;
        return ($v < 0 ? '−' : '') . Money::symbol($currency) . number_format(abs($v), 2);
    }
}
if (!function_exists('money_list')) {
    /** ['USD' => 1100, 'NGN' => 50000] → "$1,100.00 · ₦50,000.00" */
    function money_list(array $by, string $empty = '—'): string
    {
        $by = array_filter($by, fn ($v) => abs((float) $v) >= 0.005);
        if (!$by) return $empty;
        uksort($by, fn ($a, $b) => $a === 'USD' ? -1 : ($b === 'USD' ? 1 : strcmp($a, $b)));
        return implode(' · ', array_map(fn ($c, $v) => money($v, $c), array_keys($by), $by));
    }
}
if (!function_exists('money_split')) {
    /** Main figure (USD first) and the rest: for big KPI numbers that must not wrap. */
    function money_split(array $by, string $empty = '—'): array
    {
        $by = array_filter($by, fn ($v) => abs((float) $v) >= 0.005);
        if (!$by) return [$empty, ''];
        uksort($by, fn ($a, $b) => $a === 'USD' ? -1 : ($b === 'USD' ? 1 : strcmp($a, $b)));
        $first = array_key_first($by);
        return [money($by[$first], $first), money_list(array_slice($by, 1, null, true), '')];
    }
}
if (!function_exists('setting')) {
    function setting(string $key, $default = null) { return Settings::get($key, $default); }
}
if (!function_exists('d')) {
    function d($date): string { return $date ? \Illuminate\Support\Carbon::parse($date)->format('d M Y') : ''; }
}
if (!function_exists('status_badge')) {
    function status_badge(?string $s, ?string $label = null): \Illuminate\Support\HtmlString
    {
        $s = (string) $s;
        $map = ['active' => 'paid', 'done' => 'paid', 'success' => 'paid', 'pushed' => 'paid', 'pending' => 'draft', 'in_progress' => 'sent', 'open' => 'sent', 'suspended' => 'partial',
            'on_hold' => 'partial', 'expired' => 'cancelled', 'terminated' => 'cancelled', 'removed' => 'cancelled', 'archived' => 'cancelled', 'failed' => 'overdue', 'declined' => 'cancelled', 'skipped' => 'draft'];
        $label ??= ucwords(str_replace('_', ' ', $s));
        return new \Illuminate\Support\HtmlString('<span class="badge b-' . e($map[$s] ?? $s) . '">' . e($label) . '</span>');
    }
}
if (!function_exists('per_page')) {
    function per_page(int $default = 50): int
    {
        $allowed = [25, 50, 100, 200];
        $key = 'per.' . (request()->route()?->getName() ?? request()->path());
        $per = (int) request('per');
        if (in_array($per, $allowed, true)) { session([$key => $per]); return $per; }
        $kept = (int) session($key);
        return in_array($kept, $allowed, true) ? $kept : $default;
    }
}
if (!function_exists('download_disposition')) {
    function download_disposition(string $name, bool $inline = false): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F"\\\\\/]+/', ' ', $name)) ?: 'file';
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name);
        return \Symfony\Component\HttpFoundation\HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, $ascii);
    }
}
