<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['consolidate_billing' => 'boolean'];

    public const STATUSES = ['active' => 'Active', 'on_hold' => 'On Hold', 'archived' => 'Archived'];

    public function contracts() { return $this->hasMany(Contract::class); }
    public function subscriptions() { return $this->hasMany(Subscription::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    public function charges() { return $this->hasMany(Charge::class); }
    public function contacts() { return $this->hasMany(User::class)->where('role', 'customer'); }
    public function cards() { return $this->hasMany(CardAuthorization::class)->where('status', 'active'); }
    public function requests() { return $this->hasMany(ServiceRequest::class); }

    /** The card charged automatically, if any. */
    public function autopayCard(): ?CardAuthorization
    {
        return $this->cards()->where('autopay', true)->latest('id')->get()->first(fn ($c) => !$c->expired());
    }

    /** Monthly recurring value of active services, per currency. */
    public function mrr(): array
    {
        return Subscription::mrrBy($this->subscriptions()->billable()->with('contract')->get());
    }

    public function billingEmail(): ?string
    {
        return $this->email ?: $this->contacts()->where('is_billing_contact', true)->value('email') ?: $this->contacts()->value('email');
    }
}
