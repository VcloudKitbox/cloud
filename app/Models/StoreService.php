<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A domain, hosting account, mailbox order, certificate or server a customer holds at ResellerClub. */
class StoreService extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['details' => 'array', 'expires_at' => 'date', 'reminded_at' => 'datetime', 'synced_at' => 'datetime'];

    public const STATUSES = ['active' => 'Active', 'pending' => 'Being Set Up', 'suspended' => 'Suspended', 'expired' => 'Expired', 'deleted' => 'Deleted'];

    public function customer() { return $this->belongsTo(Customer::class); }

    public function label(): string
    {
        return $this->product === 'domain' ? 'Domain' : (string) config("store.products.{$this->product}.label", ucfirst($this->product));
    }

    public function icon(): string { return $this->product === 'domain' ? 'globe' : (string) config("store.products.{$this->product}.icon", 'box'); }

    public function daysLeft(): ?int { return $this->expires_at ? (int) today()->diffInDays($this->expires_at, false) : null; }

    public function expiringSoon(int $days = 30): bool { $d = $this->daysLeft(); return $d !== null && $d <= $days; }

    public function nameservers(): array { return array_values(array_filter((array) ($this->details['ns'] ?? []))); }
}
