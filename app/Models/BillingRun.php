<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingRun extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['run_date' => 'date', 'totals' => 'array', 'finished_at' => 'datetime'];

    public function items() { return $this->hasMany(BillingRunItem::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    public function user() { return $this->belongsTo(User::class); }
}
