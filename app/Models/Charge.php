<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A one-off charge (top-up, installation, hardware, overage) added to the customer's next invoice. */
class Charge extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['charge_date' => 'date', 'quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'tax_rate' => 'decimal:2'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function contract() { return $this->belongsTo(Contract::class); }
    public function subscription() { return $this->belongsTo(Subscription::class); }
    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function scopeUnbilled($q) { return $q->whereNull('invoice_id'); }
    public function amount(): float { return round((float) $this->quantity * (float) $this->unit_price, 2); }
}
