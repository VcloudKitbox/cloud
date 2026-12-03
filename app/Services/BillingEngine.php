<?php

namespace App\Services;

use App\Models\BillingRun;
use App\Models\Charge;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Recurring billing: finds every service line whose next period is due, groups the lines (and any one-off charges)
 * into one invoice per customer and currency (or per contract), and creates each invoice in Vcloud-Kitbox Books.
 *
 * Safety: a line's next_period_start only moves on inside the same transaction that reserves it, and moves back if
 * Books refuses the invoice. Each invoice carries a deterministic external_ref and Idempotency-Key, and Books is
 * checked for that reference first, so a retry after a lost response adopts the first invoice instead of billing twice.
 */
class BillingEngine
{
    private const MAX_PERIODS = 12;   // catch-up limit for one line in one run

    public function __construct(private BooksClient $books, private InvoiceSync $sync) {}

    /**
     * What would be invoiced on $asOf: a list of groups, each
     * ['key', 'customer', 'contract', 'currency', 'lines' => [...], 'charges' => Collection, 'total', 'problems' => [...]]
     */
    public function preview(Carbon $asOf, ?array $customerIds = null): Collection
    {
        $groups = [];
        $subs = Subscription::with(['contract', 'plan', 'customer'])
            ->whereNotNull('next_period_start')
            ->whereHas('contract', fn ($q) => $q->where('status', 'active'))
            ->whereHas('customer', fn ($q) => $q->where('status', 'active'))
            ->when($customerIds, fn ($q) => $q->whereIn('customer_id', $customerIds))
            ->billable()->orderBy('customer_id')->orderBy('contract_id')->orderBy('id')->get();

        foreach ($subs as $s) {
            $start = $s->next_period_start->copy();
            for ($i = 0; $i < self::MAX_PERIODS && $s->isDue($asOf); $i++) {
                [$ps, $pe, $fraction] = $s->periodFrom($start);
                $key = $this->groupKey($s->customer, $s->contract_id, $s->contract->currency);
                $groups[$key] ??= $this->newGroup($key, $s->customer, $s->contract, $s->contract->currency);
                $groups[$key]['lines'][] = $this->line($s, $ps, $pe, $fraction);
                $groups[$key]['periods'][] = [$ps, $pe];
                // look at the following period without saving anything
                $start = $pe->copy()->addDay();
                $s->next_period_start = $s->months() === 0 ? null : $start;
                if (!$s->next_period_start) break;
            }
            $s->refresh();
        }

        // one-off charges ride with the customer's next invoice in that currency; charges alone make an invoice on their date
        $charges = Charge::with(['customer', 'contract'])->unbilled()->whereDate('charge_date', '<=', $asOf)
            ->whereHas('customer', fn ($q) => $q->where('status', 'active'))
            ->when($customerIds, fn ($q) => $q->whereIn('customer_id', $customerIds))->orderBy('id')->get();
        foreach ($charges as $c) {
            $key = $this->groupKey($c->customer, $c->contract_id, $c->currency);
            $groups[$key] ??= $this->newGroup($key, $c->customer, $c->contract, $c->currency);
            $groups[$key]['charges']->push($c);
            $groups[$key]['lines'][] = [
                'charge_id' => $c->id, 'product_key' => $c->product_code, 'description' => $c->description,
                'quantity' => (float) $c->quantity, 'unit_cost' => (float) $c->unit_price, 'tax_rate' => $c->tax_rate ?? $c->contract?->tax_rate,
                'amount' => $c->amount(),
            ];
        }

        return collect($groups)->map(function ($g) {
            $g['total'] = round(collect($g['lines'])->sum('amount'), 2);
            if (!$g['customer']->books_client_id && !Settings::bool('billing.create_clients')) $g['problems'][] = 'Customer is not linked to a Books client.';
            if ($g['periods']) {
                $g['period_start'] = collect($g['periods'])->map(fn ($p) => $p[0]->toDateString())->min();
                $g['period_end'] = collect($g['periods'])->map(fn ($p) => $p[1]->toDateString())->max();
            }
            return $g;
        })->values();
    }

    private function groupKey(Customer $c, ?int $contractId, string $currency): string
    {
        return $c->id . '|' . $currency . '|' . ($c->consolidate_billing ? '*' : ($contractId ?? '*'));
    }

    private function newGroup(string $key, Customer $customer, $contract, string $currency): array
    {
        return ['key' => $key, 'customer' => $customer, 'contract' => $customer->consolidate_billing ? null : $contract, 'first_contract' => $contract,
            'currency' => $currency, 'lines' => [], 'periods' => [], 'charges' => collect(), 'total' => 0, 'problems' => []];
    }

    private function line(Subscription $s, Carbon $ps, Carbon $pe, float $fraction): array
    {
        $text = mb_strtoupper($s->invoiceName()) . "\n" . Subscription::periodText($ps, $pe, $s->months());
        if ($fraction < 0.999999) $text .= ' (part period, ' . ($ps->diffInDays($pe) + 1) . ' days)';
        if (Settings::bool('billing.show_identifier') && $s->identifier) $text .= "\n" . \App\Support\ServiceTypes::identifier($s->service_type) . ': ' . $s->identifier;
        $unit = round((float) $s->unit_price * $fraction, 2);
        return [
            'subscription_id' => $s->id, 'from' => $ps->toDateString(), 'to' => $pe->toDateString(), 'next' => $s->months() === 0 ? null : $pe->copy()->addDay()->toDateString(),
            'product_key' => $s->plan?->code, 'description' => $text, 'quantity' => (float) $s->quantity, 'unit_cost' => $unit,
            'tax_rate' => $s->plan?->tax_rate ?? $s->contract->tax_rate, 'amount' => round($unit * (float) $s->quantity, 2),
        ];
    }

    /** Run billing for $asOf: one Books invoice per group. */
    public function run(Carbon $asOf, string $trigger = 'schedule', ?int $userId = null, ?array $customerIds = null): BillingRun
    {
        Activity::$actor = $trigger === 'schedule' ? 'billing run' : null;
        $run = BillingRun::create(['run_date' => $asOf->toDateString(), 'trigger' => $trigger, 'user_id' => $userId, 'status' => 'running', 'invoices_count' => 0, 'errors_count' => 0]);
        $totals = [];
        foreach ($this->preview($asOf, $customerIds) as $g) {
            if ($g['problems']) {
                $run->items()->create(['customer_id' => $g['customer']->id, 'currency' => $g['currency'], 'amount' => $g['total'], 'status' => 'skipped', 'message' => implode(' ', $g['problems'])]);
                $run->increment('errors_count');
                continue;
            }
            try {
                $inv = $this->bill($g, $run, $asOf);
                $run->items()->create(['customer_id' => $g['customer']->id, 'invoice_id' => $inv->id, 'currency' => $g['currency'], 'amount' => $inv->total ?: $g['total'], 'status' => 'pushed',
                    'message' => 'Invoice ' . $inv->number . ' created in Books']);
                $run->increment('invoices_count');
                $totals[$g['currency']] = round(($totals[$g['currency']] ?? 0) + (float) ($inv->total ?: $g['total']), 2);
            } catch (\Throwable $e) {
                Log::warning('Billing failed', ['customer' => $g['customer']->id, 'error' => $e->getMessage()]);
                $run->items()->create(['customer_id' => $g['customer']->id, 'currency' => $g['currency'], 'amount' => $g['total'], 'status' => 'failed', 'message' => $e->getMessage()]);
                $run->increment('errors_count');
            }
        }
        $run->update(['status' => $run->errors_count ? 'done_with_errors' : 'done', 'totals' => $totals, 'finished_at' => now()]);
        Activity::log('billing run ' . $run->id . ': ' . $run->invoices_count . ' invoice(s), ' . $run->errors_count . ' problem(s)', $run);
        if ($run->errors_count) Notifier::staff('Billing Run Needs Attention', [
            'The billing run for ' . $asOf->format('j F Y') . ' finished with ' . $run->errors_count . ' problem(s) and ' . $run->invoices_count . ' invoice(s) created.',
        ], route('billing.runs.show', $run), 'Open Billing Run');
        return $run;
    }

    /** Reserve the group's periods and charges, create the invoice in Books, and roll back if Books refuses it. */
    private function bill(array $g, BillingRun $run, Carbon $asOf): Invoice
    {
        $customer = $g['customer'];
        $billed = collect($g['lines'])->map(fn ($l) => array_intersect_key($l, array_flip(['subscription_id', 'from', 'to', 'next', 'charge_id'])))->values()->all();
        $ref = 'VCKP-' . $customer->id . '-' . substr(sha1(json_encode($billed) . $g['currency']), 0, 12);
        if ($existing = Invoice::where('external_ref', $ref)->whereNotNull('books_id')->first()) return $existing;   // already done
        Invoice::where('external_ref', $ref)->whereNull('books_id')->delete();                                         // a stale reservation

        $contract = $g['contract'] ?? $g['first_contract'];
        $inv = DB::transaction(function () use ($g, $billed, $ref, $run, $customer, $asOf) {
            foreach ($billed as $b) {
                if (empty($b['subscription_id'])) continue;
                // only move a line on from exactly where we read it, so two runs can never bill the same period
                $moved = Subscription::where('id', $b['subscription_id'])->whereDate('next_period_start', $b['from'])
                    ->update(['next_period_start' => $b['next'], 'last_billed_at' => $asOf->toDateString()]);
                if ($moved === 0 && !$this->chained($billed, $b)) throw new \RuntimeException('Service line ' . $b['subscription_id'] . ' changed while billing; run again.');
            }
            $inv = Invoice::create([
                'customer_id' => $customer->id, 'contract_id' => $g['contract']?->id ?? (collect($billed)->pluck('subscription_id')->filter()->isEmpty() ? $g['first_contract']?->id : Subscription::find(collect($billed)->pluck('subscription_id')->filter()->first())?->contract_id),
                'billing_run_id' => $run->id, 'external_ref' => $ref, 'source' => 'billing', 'currency' => $g['currency'], 'status' => 'pending', 'date' => $asOf->toDateString(),
                'total' => $g['total'], 'balance' => $g['total'], 'billed' => $billed,
                'period_start' => $g['period_start'] ?? null, 'period_end' => $g['period_end'] ?? null,
                'lines' => collect($g['lines'])->map(fn ($l) => ['description' => $l['description'], 'quantity' => $l['quantity'], 'unit_cost' => $l['unit_cost'], 'line_total' => $l['amount']])->all(),
            ]);
            Charge::whereIn('id', $g['charges']->pluck('id'))->whereNull('invoice_id')->update(['invoice_id' => $inv->id]);
            return $inv;
        });

        try {
            $clientId = $this->ensureClient($customer);
            $payload = $this->payload($g, $clientId, $ref, $contract, $asOf, $customer);
            $data = $this->books->findInvoiceByRef($ref) ?? $this->books->createInvoice($payload, $ref);
            if (($data['status'] ?? '') === 'draft' && Settings::bool('billing.auto_issue')) $data = $this->books->issueInvoice($data['id']);
            $inv = $this->sync->store($data, $inv);
            $inv->update(['pushed_at' => now()]);
            Activity::log('invoice ' . $inv->number . ' created in Books', $inv, money($inv->total, $inv->currency) . ' · ' . $customer->name);
        } catch (\Throwable $e) {
            $this->rollback($inv);
            throw $e;
        }

        if (Settings::bool('billing.auto_email') && $inv->status !== 'draft') {
            try { $this->books->emailInvoice($inv->books_id); } catch (\Throwable $e) { Log::warning('Books email failed', ['invoice' => $inv->id, 'e' => $e->getMessage()]); }
        }
        if (Settings::bool('autopay.enabled') && setting('autopay.timing') === 'issue' && $inv->isOpen()) {
            try { app(Autopay::class)->charge($inv, 'autopay'); } catch (\Throwable $e) { Log::warning('Autopay on issue failed', ['invoice' => $inv->id, 'e' => $e->getMessage()]); }
        }
        return $inv;
    }

    /** A later period of the same line in the same invoice (catch-up billing): its start equals the previous period's next. */
    private function chained(array $billed, array $b): bool
    {
        return collect($billed)->contains(fn ($x) => ($x['subscription_id'] ?? null) === $b['subscription_id'] && ($x['next'] ?? null) === $b['from']);
    }

    /** Put the periods and charges back so the next run bills them again. */
    public function rollback(Invoice $inv): void
    {
        DB::transaction(function () use ($inv) {
            $first = collect($inv->billed ?? [])->filter(fn ($b) => !empty($b['subscription_id']))->groupBy('subscription_id')->map(fn ($rows) => $rows->min('from'));
            foreach ($first as $subId => $from) Subscription::where('id', $subId)->update(['next_period_start' => $from]);
            Charge::where('invoice_id', $inv->id)->update(['invoice_id' => null]);
            $inv->delete();
        });
    }

    /** The customer's client id in Books, creating the client when allowed ($force: always, e.g. for online store sign-ups). */
    public function ensureClient(Customer $c, bool $force = false): int
    {
        if ($c->books_client_id) return (int) $c->books_client_id;
        if (!$force && !Settings::bool('billing.create_clients')) throw new \RuntimeException($c->name . ' is not linked to a client in Books.');
        $lines = preg_split('/\r?\n/', (string) $c->address);
        $data = $this->books->createClient(array_filter([
            'name' => $c->name, 'currency' => $c->currency, 'email' => $c->billingEmail(), 'phone' => $c->phone, 'address1' => $lines[0] ?? null,
            'city' => $lines[1] ?? null, 'state' => $lines[2] ?? null, 'payment_terms' => $c->payment_terms, 'external_ref' => 'VCKP-CUST-' . $c->id,
            'contacts' => $c->contacts()->whereNotNull('email')->get()->map(fn ($u) => ['first_name' => \Illuminate\Support\Str::before($u->name, ' '),
                'last_name' => trim(\Illuminate\Support\Str::after($u->name, ' ')) ?: null, 'email' => $u->email, 'phone' => $u->phone, 'send_documents' => (bool) $u->is_billing_contact])->all(),
        ], fn ($v) => $v !== null && $v !== ''), 'vckp-client-' . $c->id);
        $c->update(['books_client_id' => $data['id']]);
        Activity::log('created client in Books', $c, '#' . $data['id']);
        return (int) $data['id'];
    }

    private function payload(array $g, int $clientId, string $ref, $contract, Carbon $asOf, Customer $customer): array
    {
        $terms = $contract?->payment_terms ?? $customer->payment_terms;
        return array_filter([
            'client_id' => $clientId, 'date' => $asOf->toDateString(), 'currency' => $g['currency'], 'external_ref' => $ref,
            'due_date' => $terms !== null ? $asOf->copy()->addDays($terms)->toDateString() : null,
            'po_number' => $contract?->po_number, 'bank_account_ids' => $contract?->bank_account_ids ?: null,
            'public_notes' => $contract?->invoice_notes, 'private_notes' => 'Raised by the Vcloud-Kitbox Contracts Portal' . ($contract ? ' · contract ' . $contract->number : ''),
            'issue' => Settings::bool('billing.auto_issue'),
            'lines' => collect($g['lines'])->map(fn ($l) => array_filter([
                'product_key' => $l['product_key'] ?? null, 'description' => $l['description'], 'quantity' => $l['quantity'], 'unit_cost' => $l['unit_cost'],
                'tax_rate' => $l['tax_rate'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''))->values()->all(),
        ], fn ($v) => $v !== null && $v !== '');
    }
}
