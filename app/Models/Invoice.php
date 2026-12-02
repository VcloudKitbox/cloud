<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** This portal's copy of an invoice held in Vcloud-Kitbox Books (Books is the record; we keep a mirror for lists and the customer area). */
class Invoice extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['date' => 'date', 'due_date' => 'date', 'period_start' => 'date', 'period_end' => 'date', 'lines' => 'array', 'billed' => 'array',
        'pushed_at' => 'datetime', 'synced_at' => 'datetime', 'total' => 'decimal:2', 'balance' => 'decimal:2', 'paid_to_date' => 'decimal:2',
        'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function contract() { return $this->belongsTo(Contract::class); }
    public function run() { return $this->belongsTo(BillingRun::class, 'billing_run_id'); }
    public function attempts() { return $this->hasMany(PaymentAttempt::class)->latest('id'); }
    public function charges() { return $this->hasMany(Charge::class); }

    public function scopeOpen($q) { return $q->whereIn('status', ['sent', 'partial', 'overdue', 'viewed'])->where('balance', '>', 0); }
    public function scopeVisibleToCustomer($q) { return $q->whereNotNull('books_id')->whereNotIn('status', ['draft', 'pending', 'failed', 'cancelled']); }

    public function isOpen(): bool { return in_array($this->status, ['sent', 'partial', 'overdue', 'viewed']) && (float) $this->balance > 0; }
    public function isOverdue(): bool { return $this->isOpen() && $this->due_date && $this->due_date->lt(today()); }

    public function displayStatus(): string
    {
        if ($this->isOverdue()) return 'overdue';
        return $this->status;
    }

    public function label(): string { return $this->number ?: 'Pending #' . $this->id; }

    /** The first text line of each invoice line (what was billed). */
    public function summary(int $max = 2): string
    {
        $l = collect($this->lines ?? [])->map(fn ($l) => strtok((string) ($l['description'] ?? ''), "\n"))->filter();
        return $l->take($max)->join(', ') . ($l->count() > $max ? ' +' . ($l->count() - $max) . ' more' : '');
    }
}
