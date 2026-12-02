<?php

namespace App\Models;

use App\Support\ServiceTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A billable service line on a contract: one Starlink kit, Inmarsat SIM, VSAT link or hosting plan.
 * next_period_start is the first day not yet invoiced; each billing run invoices one period and moves it on.
 */
class Subscription extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['details' => 'array', 'start_date' => 'date', 'end_date' => 'date', 'next_period_start' => 'date', 'last_billed_at' => 'date',
        'suspended_at' => 'datetime', 'cancelled_at' => 'datetime', 'bill_while_suspended' => 'boolean', 'quantity' => 'decimal:2', 'unit_price' => 'decimal:2'];

    public const CYCLES = ['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'semiannual' => 'Every 6 Months', 'annual' => 'Annually', 'one_time' => 'One-Off'];
    public const CYCLE_MONTHS = ['monthly' => 1, 'quarterly' => 3, 'semiannual' => 6, 'annual' => 12, 'one_time' => 0];
    public const STATUSES = ['pending' => 'Pending Activation', 'active' => 'Active', 'suspended' => 'Suspended', 'cancelled' => 'Cancelled'];

    public function contract() { return $this->belongsTo(Contract::class); }
    public function customer() { return $this->belongsTo(Customer::class); }
    public function plan() { return $this->belongsTo(Plan::class); }

    /** Lines that are earning: active, or suspended but still billed. */
    public function scopeBillable($q)
    {
        return $q->where(fn ($w) => $w->where('status', 'active')->orWhere(fn ($s) => $s->where('status', 'suspended')->where('bill_while_suspended', true)));
    }

    public function months(): int { return self::CYCLE_MONTHS[$this->billing_cycle] ?? 1; }

    public function typeLabel(): string { return ServiceTypes::label($this->service_type); }

    public function amount(): float { return round((float) $this->quantity * (float) $this->unit_price, 2); }

    /** Monthly equivalent (for MRR); one-off lines count nothing. */
    public function monthly(): float { return $this->months() ? round($this->amount() / $this->months(), 2) : 0.0; }

    public static function mrrBy(Collection $subs): array
    {
        $out = [];
        foreach ($subs as $s) { $c = $s->contract?->currency ?? 'USD'; $out[$c] = round(($out[$c] ?? 0) + $s->monthly(), 2); }
        ksort($out);
        return $out;
    }

    /** The name printed on the invoice: description, else the plan name, plus the vessel/site. */
    public function invoiceName(): string
    {
        $name = $this->description ?: ($this->plan?->name ?? ServiceTypes::label($this->service_type) . ' Service');
        return $this->label ? $name . ' - ' . $this->label : $name;
    }

    /** Last day this line may be billed to: its own end date, or the contract's when it will not renew. */
    public function effectiveEnd(): ?Carbon
    {
        $ends = array_filter([$this->end_date, ($this->contract && !$this->contract->auto_renew) ? $this->contract->end_date : null]);
        return $ends ? collect($ends)->sort()->first()->copy() : null;
    }

    /**
     * The period that starts on $start: [start, end, fraction of a full period].
     * Calendar contracts run periods from the 1st of the month, so a mid-month start gives a short first period.
     */
    public function periodFrom(Carbon $start): array
    {
        $start = $start->copy()->startOfDay();
        $m = $this->months();
        if ($m === 0) return [$start, $start->copy(), 1.0];
        $anchor = $this->contract?->period_anchor ?? 'calendar';
        $prorate = (bool) ($this->contract?->prorate ?? true);
        if ($anchor === 'calendar' && $start->day !== 1) {
            $fullStart = $start->copy()->startOfMonth();
            $end = $fullStart->copy()->addMonthsNoOverflow($m)->subDay();
            $fullDays = $fullStart->diffInDays($end) + 1;
        } else {
            $fullStart = $start->copy();
            $end = $start->copy()->addMonthsNoOverflow($m)->subDay();
            $fullDays = $fullStart->diffInDays($end) + 1;
        }
        if (($cap = $this->effectiveEnd()) && $cap->lt($end)) $end = $cap->copy();
        $days = $start->diffInDays($end) + 1;
        $fraction = $prorate ? min(1, round($days / $fullDays, 6)) : 1.0;
        return [$start, $end, $fraction];
    }

    /** The day the period starting $start should be invoiced. */
    public function billDateFor(Carbon $start): Carbon
    {
        [$s, $e] = $this->periodFrom($start);
        if ($this->billing_timing === 'arrears' && $this->months() > 0) return $e->copy()->addDay();
        return $s->copy()->subDays((int) setting('billing.lead_days', 0));
    }

    public function isEarning(): bool
    {
        return $this->status === 'active' || ($this->status === 'suspended' && $this->bill_while_suspended);
    }

    /** Is the next unbilled period due to be invoiced on or before $asOf? */
    public function isDue(Carbon $asOf): bool
    {
        if (!$this->isEarning() || !$this->next_period_start) return false;
        if (!$this->contract || $this->contract->status !== 'active') return false;
        if (($end = $this->effectiveEnd()) && $this->next_period_start->gt($end)) return false;
        return $this->billDateFor($this->next_period_start)->lte($asOf);
    }

    /** Period text under the line, in the house style: "NOVEMBER 2026", or "Period: September 1, 2026 to August 31, 2027". */
    public static function periodText(Carbon $s, Carbon $e, int $months): string
    {
        if ($months === 0) return $s->format('F j, Y');
        if ($s->day === 1 && $e->isSameDay($s->copy()->endOfMonth()) && $s->isSameMonth($e)) return mb_strtoupper($s->format('F Y'));
        return 'Period: ' . $s->format('F j, Y') . ' to ' . $e->format('F j, Y');
    }

    public function detail(string $key) { return $this->details[$key] ?? null; }
}
