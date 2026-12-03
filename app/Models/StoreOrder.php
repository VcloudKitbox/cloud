<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An online order from the hosting store: paid by card (Paystack), then provisioned item by item at ResellerClub. */
class StoreOrder extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['paid_at' => 'datetime', 'provisioned_at' => 'datetime', 'total' => 'decimal:2'];

    public const STATUSES = ['pending_payment' => 'Awaiting Payment', 'paid' => 'Paid', 'provisioning' => 'Setting Up', 'completed' => 'Completed',
        'partially_failed' => 'Needs Attention', 'failed' => 'Needs Attention', 'cancelled' => 'Cancelled'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function items() { return $this->hasMany(StoreOrderItem::class)->orderBy('id'); }
    public function attempts() { return $this->hasMany(PaymentAttempt::class)->latest('id'); }

    public function isPaid(): bool { return $this->paid_at !== null; }
    public function needsAttention(): bool { return in_array($this->status, ['partially_failed', 'failed']); }
    public function statusLabel(): string { return self::STATUSES[$this->status] ?? ucfirst($this->status); }

    public static function nextNumber(): string
    {
        $prefix = (string) setting('store.order_prefix', 'ORD-');
        return \Illuminate\Support\Facades\DB::transaction(function () use ($prefix) {
            $n = (int) setting('counter.store_order', 1000) + 1;
            while (self::where('number', $prefix . $n)->exists()) $n++;
            \App\Support\Settings::set('counter.store_order', (string) $n);
            return $prefix . $n;
        });
    }
}
