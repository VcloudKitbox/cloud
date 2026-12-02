<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A reusable Paystack card authorisation the customer agreed may be charged for their invoices. */
class CardAuthorization extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['authorization_code'];
    protected $casts = ['authorization_code' => 'encrypted', 'autopay' => 'boolean', 'consented_at' => 'datetime'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function user() { return $this->belongsTo(User::class); }

    public function expired(): bool
    {
        if (!$this->exp_year || !$this->exp_month) return false;
        return now()->startOfMonth()->gt(\Illuminate\Support\Carbon::create((int) $this->exp_year, (int) $this->exp_month, 1));
    }

    public function expiresSoon(int $days = 45): bool
    {
        if (!$this->exp_year || !$this->exp_month) return false;
        return \Illuminate\Support\Carbon::create((int) $this->exp_year, (int) $this->exp_month, 1)->endOfMonth()->lte(now()->addDays($days));
    }

    public function label(): string
    {
        return trim(ucfirst((string) ($this->brand ?: $this->card_type)) . ' •••• ' . $this->last4) . ($this->exp_month ? ' · ' . $this->exp_month . '/' . substr((string) $this->exp_year, -2) : '');
    }
}
