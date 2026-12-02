<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\Subscription;
use Illuminate\Support\Carbon;

/** Starts, renews, expires and terminates contracts, keeping their service lines in step. */
class ContractLifecycle
{
    public function activate(Contract $c): void
    {
        $c->update(['status' => 'active']);
        foreach ($c->subscriptions()->where('status', 'pending')->get() as $s) $this->activateLine($s);
        Activity::log('activated contract', $c);
    }

    public function activateLine(Subscription $s, ?Carbon $from = null): void
    {
        $from ??= $s->start_date;
        $s->update(['status' => 'active', 'start_date' => $from, 'next_period_start' => $s->next_period_start ?? $from]);
    }

    public function suspend(Contract $c, bool $billWhileSuspended = false): void
    {
        $c->update(['status' => 'suspended']);
        $c->subscriptions()->where('status', 'active')->update(['status' => 'suspended', 'suspended_at' => now(), 'bill_while_suspended' => $billWhileSuspended]);
        Activity::log('suspended contract', $c, $billWhileSuspended ? 'billing continues' : 'billing paused');
    }

    public function resume(Contract $c): void
    {
        $c->update(['status' => 'active']);
        foreach ($c->subscriptions()->where('status', 'suspended')->get() as $s) $this->resumeLine($s);
        Activity::log('resumed contract', $c);
    }

    public function suspendLine(Subscription $s, bool $bill = false): void
    {
        $s->update(['status' => 'suspended', 'suspended_at' => now(), 'bill_while_suspended' => $bill]);
    }

    /** Billing restarts from today for the time it was not billed (nothing is charged for the paused days). */
    public function resumeLine(Subscription $s): void
    {
        $next = $s->next_period_start;
        if (!$s->bill_while_suspended && $next && $next->lt(today())) $next = today();
        $s->update(['status' => 'active', 'suspended_at' => null, 'bill_while_suspended' => false, 'next_period_start' => $next]);
    }

    public function cancelLine(Subscription $s, ?Carbon $endDate = null): void
    {
        $endDate ??= today();
        $s->update(['end_date' => $endDate, 'status' => $endDate->lte(today()) ? 'cancelled' : $s->status, 'cancelled_at' => $endDate->lte(today()) ? now() : null]);
    }

    public function terminate(Contract $c, Carbon $date, ?string $reason): void
    {
        $c->update(['status' => $date->lte(today()) ? 'terminated' : $c->status, 'end_date' => $date, 'auto_renew' => false, 'terminated_at' => now(), 'termination_reason' => $reason]);
        foreach ($c->subscriptions()->whereIn('status', ['pending', 'active', 'suspended'])->get() as $s) {
            if (!$s->end_date || $s->end_date->gt($date)) $this->cancelLine($s, $date);
        }
        Activity::log('terminated contract', $c, 'effective ' . $date->format('j M Y') . ($reason ? ' · ' . $reason : ''));
    }

    public function renew(Contract $c, ?int $months = null): void
    {
        $months ??= $c->renewal_term_months ?: 12;
        $old = $c->end_date;
        $new = ($old ?? today())->copy()->addMonthsNoOverflow($months);
        $c->update(['end_date' => $new, 'status' => $c->status === 'expired' ? 'active' : $c->status, 'renewal_notice_sent_at' => null]);
        // lines that ended with the contract carry on with it
        if ($old) $c->subscriptions()->whereDate('end_date', $old)->update(['end_date' => $new]);
        Activity::log('renewed contract', $c, ($old ? $old->format('j M Y') : 'open') . ' → ' . $new->format('j M Y'));
    }

    /** Daily: renew or expire contracts that reached their end, and send renewal reminders. Returns [renewed, expired, reminded]. */
    public function daily(): array
    {
        Activity::$actor = 'contract check';
        $renewed = $expired = $reminded = 0;
        foreach (Contract::with('customer')->whereIn('status', ['active', 'suspended'])->whereNotNull('end_date')->whereDate('end_date', '<', today())->get() as $c) {
            if ($c->auto_renew && !$c->terminated_at) {
                while ($c->end_date->lt(today())) $this->renew($c);
                $renewed++;
            } else {
                $c->update(['status' => 'expired']);
                $c->subscriptions()->whereIn('status', ['pending', 'active', 'suspended'])->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                Activity::log('contract expired', $c);
                $expired++;
            }
        }
        // the service lines that reached their own end date
        Subscription::whereIn('status', ['active', 'suspended'])->whereNotNull('end_date')->whereDate('end_date', '<', today())
            ->where(fn ($q) => $q->whereNull('next_period_start')->orWhereColumn('next_period_start', '>', 'end_date'))
            ->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        $days = (int) setting('contracts.reminder_days', 60);
        foreach (Contract::with('customer')->where('status', 'active')->whereNull('renewal_notice_sent_at')->whereNotNull('end_date')
                     ->whereDate('end_date', '<=', today()->addDays($days))->get() as $c) {
            $what = $c->auto_renew ? 'renews automatically for ' . $c->renewal_term_months . ' months on ' . $c->end_date->format('j F Y') : 'ends on ' . $c->end_date->format('j F Y') . ' and will not renew';
            Notifier::staff('Contract ' . $c->number . ' ' . ($c->auto_renew ? 'Renews' : 'Ends') . ' Soon: ' . $c->customer->name, [
                $c->title . ' (' . $c->customer->name . ') ' . $what . '.',
                'Notice deadline: ' . ($c->noticeDeadline()?->format('j F Y') ?? '—') . ' (' . $c->notice_days . ' days).',
            ], route('contracts.show', $c), 'Open Contract');
            if (\App\Support\Settings::bool('contracts.notify_customer') && ($to = $c->customer->billingEmail())) {
                Notifier::send($to, 'Your Vcloud-Kitbox Contract ' . $c->number . ' ' . ($c->auto_renew ? 'Renews' : 'Ends') . ' Soon', [
                    'Your contract "' . $c->title . '" ' . $what . '.',
                    $c->auto_renew ? 'If you do not want it to renew, please let us know by ' . ($c->noticeDeadline()?->format('j F Y') ?? 'the notice date') . '.' : 'Please contact us if you would like to renew.',
                ], route('customer.contracts.show', $c), 'View Contract');
            }
            $c->update(['renewal_notice_sent_at' => now()]);
            $reminded++;
        }
        return [$renewed, $expired, $reminded];
    }
}
