<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingRunItem extends Model
{
    protected $guarded = ['id'];
    public function run() { return $this->belongsTo(BillingRun::class, 'billing_run_id'); }
    public function customer() { return $this->belongsTo(Customer::class); }
    public function invoice() { return $this->belongsTo(Invoice::class); }
}
