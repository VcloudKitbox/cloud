<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['active' => 'boolean', 'price' => 'decimal:2', 'tax_rate' => 'decimal:2'];

    public function subscriptions() { return $this->hasMany(Subscription::class); }
}
