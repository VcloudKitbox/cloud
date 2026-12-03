<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentAttempt;
use Illuminate\Support\Carbon;

/** Keeps this portal's copy of Books invoices up to date (after a push, from Books webhooks, and on a schedule). */
class InvoiceSync
{
    public function __construct(private BooksClient $books) {}

    /** Create or update the local copy from a Books invoice payload. Returns null for clients not linked to a customer. */
    public function store(array $d, ?Invoice $inv = null): ?Invoice
    {
        $inv ??= Invoice::where('books_id', $d['id'])->first()
            ?? (!empty($d['external_ref']) ? Invoice::where('external_ref', $d['external_ref'])->first() : null);
        if (!$inv) {
            $customer = Customer::where('books_client_id', $d['client_id'] ?? 0)->first();
            if (!$customer) return null;
            $inv = new Invoice(['customer_id' => $customer->id, 'source' => 'books', 'external_ref' => $d['external_ref'] ?? null]);
        }
        if (!empty($d['deleted'])) { $d['status'] = 'cancelled'; }
        $inv->fill([
            'books_id' => $d['id'], 'number' => $d['number'] ?? $inv->number, 'date' => $d['date'] ?? null, 'due_date' => $d['due_date'] ?? null,
            'currency' => $d['currency'] ?? $inv->currency ?? 'USD', 'subtotal' => $d['subtotal'] ?? 0, 'tax_total' => $d['tax_total'] ?? 0,
            'total' => $d['total'] ?? 0, 'paid_to_date' => $d['paid_to_date'] ?? 0, 'balance' => $d['balance'] ?? 0,
            'status' => $d['status'] ?? 'sent', 'portal_url' => $d['portal_url'] ?? $inv->portal_url, 'error' => null, 'synced_at' => now(),
            'lines' => collect($d['lines'] ?? [])->map(fn ($l) => ['description' => $l['description'] ?? '', 'quantity' => (float) ($l['quantity'] ?? 1),
                'unit_cost' => (float) ($l['unit_cost'] ?? 0), 'line_total' => (float) ($l['line_total'] ?? 0), 'tax_rate' => (float) ($l['tax_rate'] ?? 0)])->all(),
        ]);
        $wasPaid = $inv->getOriginal('status') === 'paid';
        $inv->save();
        // an online payment we started has now reached the books
        if (!$wasPaid && (float) $inv->balance <= 0 && $inv->status === 'paid') {
            PaymentAttempt::where('invoice_id', $inv->id)->where('status', 'success')->whereNull('books_confirmed_at')->update(['books_confirmed_at' => now()]);
            // a store order paid another way (from the invoice, or by bank transfer recorded in Books): store:reconcile sets it up within minutes
            \App\Models\StoreOrder::where('invoice_id', $inv->id)->whereNull('paid_at')->where('status', 'pending_payment')
                ->update(['paid_at' => now(), 'status' => 'paid', 'error' => null]);
        }
        return $inv;
    }

    public function refresh(Invoice $inv): Invoice
    {
        if (!$inv->books_id) return $inv;
        return $this->store($this->books->invoice($inv->books_id), $inv) ?? $inv;
    }

    /** Pull every invoice changed in Books since $since for linked customers (also brings in invoices raised directly in Books). */
    public function pull(?Carbon $since = null): int
    {
        $n = 0;
        $ids = Customer::whereNotNull('books_client_id')->pluck('books_client_id')->flip();
        $query = $since ? ['updated_since' => $since->toIso8601String()] : [];
        foreach ($this->books->invoices($query) as $d) {
            if (!isset($ids[$d['client_id'] ?? 0])) continue;
            if ($this->store($d)) $n++;
        }
        return $n;
    }
}
