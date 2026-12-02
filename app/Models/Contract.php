<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Contract extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'signed_at' => 'date', 'auto_renew' => 'boolean', 'prorate' => 'boolean',
        'bank_account_ids' => 'array', 'terminated_at' => 'datetime', 'renewal_notice_sent_at' => 'datetime', 'tax_rate' => 'decimal:2'];

    public const STATUSES = ['draft' => 'Draft', 'active' => 'Active', 'suspended' => 'Suspended', 'expired' => 'Expired', 'terminated' => 'Terminated'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function subscriptions() { return $this->hasMany(Subscription::class)->orderBy('service_type')->orderBy('label'); }
    public function documents() { return $this->hasMany(ContractDocument::class)->latest(); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    public function charges() { return $this->hasMany(Charge::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public static function nextNumber(): string
    {
        $prefix = (string) setting('contracts.prefix', 'VCK-CTR-');
        $n = (int) setting('counter.contract', 1);
        do { $num = $prefix . str_pad((string) $n, 4, '0', STR_PAD_LEFT); $n++; } while (self::where('number', $num)->exists());
        \App\Support\Settings::set('counter.contract', (string) $n);
        return $num;
    }

    /** Last day on which the customer may give notice not to renew. */
    public function noticeDeadline(): ?Carbon
    {
        return $this->end_date?->copy()->subDays($this->notice_days);
    }

    public function daysToEnd(): ?int
    {
        return $this->end_date ? (int) today()->diffInDays($this->end_date, false) : null;
    }

    public function isLive(): bool { return in_array($this->status, ['active', 'suspended']); }

    public function serviceTypes(): array
    {
        return $this->subscriptions->pluck('service_type')->unique()->values()->all();
    }
}
