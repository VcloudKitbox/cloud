<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceRequest extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['closed_at' => 'datetime'];

    public const TYPES = [
        'top_up' => 'Data Top-Up', 'upgrade' => 'Upgrade Plan', 'downgrade' => 'Downgrade Plan', 'suspend' => 'Suspend Service', 'resume' => 'Resume Service',
        'cancel' => 'Cancel Service', 'new_service' => 'New Service', 'relocate' => 'Change Vessel or Site', 'support' => 'Technical Support', 'billing' => 'Billing Query', 'other' => 'Other',
    ];
    public const STATUSES = ['open' => 'Open', 'in_progress' => 'In Progress', 'done' => 'Done', 'declined' => 'Declined'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function subscription() { return $this->belongsTo(Subscription::class); }
    public function handler() { return $this->belongsTo(User::class, 'handled_by'); }
}
