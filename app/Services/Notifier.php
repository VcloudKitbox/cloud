<?php

namespace App\Services;

use App\Mail\Notice;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class Notifier
{
    /** @param string[] $lines paragraphs */
    public static function send(string|array $to, string $subject, array $lines, ?string $url = null, ?string $button = null): void
    {
        try { Mail::to($to)->send(new Notice($subject, $lines, $url, $button)); }
        catch (\Throwable $e) { Log::warning('Email not sent', ['to' => $to, 'subject' => $subject, 'e' => $e->getMessage()]); }
    }

    /** Administrators and contracts managers. */
    public static function staff(string $subject, array $lines, ?string $url = null, ?string $button = null): void
    {
        $to = User::whereIn('role', ['admin', 'manager'])->where('active', true)->pluck('email')->all();
        if (filled(setting('company.email'))) $to[] = setting('company.email');
        $to = array_values(array_unique(array_filter($to)));
        if ($to) self::send($to, $subject, $lines, $url, $button);
    }
}
