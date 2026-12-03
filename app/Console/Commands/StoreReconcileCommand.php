<?php

namespace App\Console\Commands;

use App\Models\PaymentAttempt;
use App\Models\StoreOrder;
use App\Services\Activity;
use App\Services\Paystack;
use App\Services\StoreProvisioner;
use Illuminate\Console\Command;

/**
 * Safety net for the store: a customer who paid but closed the browser before Paystack sent them back still gets
 * their order (the payment is verified with Paystack here); paid orders interrupted half-way are finished; unpaid
 * orders are cancelled after 7 days.
 */
class StoreReconcileCommand extends Command
{
    protected $signature = 'store:reconcile';
    protected $description = 'Verify unconfirmed store payments, finish interrupted orders and cancel old unpaid ones';

    public function handle(Paystack $paystack, StoreProvisioner $provisioner): int
    {
        Activity::$actor = 'store';
        $done = 0;
        if ($paystack->configured()) {
            $pending = PaymentAttempt::where('kind', 'store')->where('status', 'pending')->whereNotNull('store_order_id')
                ->whereBetween('created_at', [now()->subHours(48), now()->subMinutes(2)])->get();
            foreach ($pending as $a) {
                $data = $paystack->verify($a->reference);
                $st = $data['status'] ?? null;
                if ($st === 'success' && strtoupper($data['currency'] ?? '') === $a->currency && (int) ($data['amount'] ?? 0) === Paystack::minor((float) $a->amount)) {
                    $a->update(['status' => 'success', 'message' => $data['gateway_response'] ?? null]);
                    $provisioner->paid($a);
                    $done++;
                } elseif (in_array($st, ['failed', 'abandoned', 'reversed'], true) && $a->created_at->lt(now()->subHours(2))) {
                    $a->update(['status' => $st === 'abandoned' ? 'abandoned' : 'failed', 'message' => $data['gateway_response'] ?? null]);
                }
            }
        }
        // paid but not set up yet (paid from the invoice or by bank transfer in Books), or stopped half-way (restart, crash): carry on
        $todo = StoreOrder::whereNotNull('paid_at')->where(fn ($q) => $q->where('status', 'paid')
            ->orWhere(fn ($w) => $w->where('status', 'provisioning')->where('updated_at', '<', now()->subMinutes(15))))->get();
        foreach ($todo as $o) {
            $provisioner->provision($o);
            $done++;
        }
        $cancelled = StoreOrder::where('status', 'pending_payment')->whereNull('paid_at')->where('created_at', '<', now()->subDays(7))->update(['status' => 'cancelled']);
        $this->info("Orders completed or advanced: $done. Unpaid orders cancelled: $cancelled.");
        return self::SUCCESS;
    }
}
