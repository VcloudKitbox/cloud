<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

class Activity
{
    /** Who to credit when there is no signed-in user: "billing run", "Books webhook", "Paystack"... */
    public static ?string $actor = null;

    public static function log(string $action, ?Model $subject = null, ?string $details = null): void
    {
        try {
            $u = auth()->user();
            \App\Models\Activity::create([
                'user_id' => $u?->id, 'actor' => self::$actor ?? $u?->name ?? 'system', 'action' => $action,
                'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(), 'details' => $details,
                'ip' => app()->runningInConsole() ? null : request()->ip(),
            ]);
        } catch (\Throwable) {}
    }
}
