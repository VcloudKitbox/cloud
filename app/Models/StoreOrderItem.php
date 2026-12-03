<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreOrderItem extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['options' => 'encrypted:array', 'rc_response' => 'array', 'amount' => 'decimal:2'];

    public function order() { return $this->belongsTo(StoreOrder::class, 'store_order_id'); }
    public function service() { return $this->belongsTo(StoreService::class, 'store_service_id'); }

    /** "Register example.com — 1 year", "Web Hosting (Starter) for example.com — 12 months" */
    public function title(): string
    {
        $term = $this->product === 'domain'
            ? intdiv($this->months, 12) . ' ' . str('year')->plural(intdiv($this->months, 12))
            : $this->months . ' ' . str('month')->plural($this->months);
        if ($this->product === 'domain') return ['register' => 'Register', 'transfer' => 'Transfer', 'renew' => 'Renew'][$this->action] . ' ' . $this->domain . ' — ' . $term;
        $label = config("store.products.{$this->product}.label", ucfirst($this->product));
        $plan = $this->plan_name ? " ({$this->plan_name})" : '';
        $qty = $this->product === 'email' ? ', ' . $this->quantity . ' ' . str('mailbox')->plural($this->quantity) : '';
        return ($this->action === 'renew' ? 'Renew ' : '') . $label . $plan . ' for ' . $this->domain . ' — ' . $term . $qty;
    }
}
