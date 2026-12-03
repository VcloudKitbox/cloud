<?php

namespace App\Services;

use App\Models\CardAuthorization;
use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Support\Settings;
use Illuminate\Support\Str;

/** Charges the customer's saved card for an open invoice (automatic recurring payment, or a staff-initiated charge). */
class Autopay
{
    public function __construct(private Paystack $paystack, private InvoiceSync $sync) {}

    /** Invoices whose automatic payment should be tried today. */
    public function dueInvoices()
    {
        $timing = setting('autopay.timing', 'due');
        $retry = max(1, (int) setting('autopay.retry_days', 2));
        $max = max(1, (int) setting('autopay.max_attempts', 3));
        return Invoice::with('customer')->open()->whereNotNull('books_id')
            ->where('source', '!=', 'store')   // store orders are paid at checkout, never by saved card
            ->when($timing === 'due', fn ($q) => $q->where(fn ($w) => $w->whereDate('due_date', '<=', today())->orWhereNull('due_date')))
            ->when($timing !== 'due', fn ($q) => $q->whereDate('date', '<=', today()))
            ->whereHas('customer.cards', fn ($q) => $q->where('autopay', true))
            ->get()
            ->filter(function (Invoice $inv) use ($retry, $max) {
                $tries = $inv->attempts()->where('kind', 'autopay')->get();
                if ($tries->contains(fn ($a) => in_array($a->status, ['success', 'pending']))) return false;
                if ($tries->where('status', 'failed')->count() >= $max) return false;
                $last = $tries->first();
                return !$last || $last->created_at->lte(now()->subDays($retry)->addHour());
            });
    }

    public function charge(Invoice $inv, string $kind = 'autopay', ?CardAuthorization $card = null, ?int $userId = null): PaymentAttempt
    {
        $card ??= $inv->customer->autopayCard();
        if (!$card) throw new \RuntimeException('No saved card is set up for automatic payment.');
        if ($card->customer_id !== $inv->customer_id) throw new \RuntimeException('That card belongs to another customer.');
        if ($card->expired()) throw new \RuntimeException('The saved card ' . $card->label() . ' has expired.');
        if (!$inv->books_id || !$inv->isOpen()) throw new \RuntimeException('This invoice has nothing to pay.');
        if (!$this->paystack->currencyAllowed($inv->currency)) throw new \RuntimeException($inv->currency . ' is not enabled for card payments (Settings → Payments).');

        // the latest balance from Books first: never charge for something already paid
        try { $inv = $this->sync->refresh($inv); } catch (\Throwable) {}
        if (!$inv->isOpen()) throw new \RuntimeException('Invoice ' . $inv->number . ' is already paid.');
        $amount = round((float) $inv->balance, 2);

        $attempt = PaymentAttempt::create([
            'invoice_id' => $inv->id, 'customer_id' => $inv->customer_id, 'card_authorization_id' => $card->id, 'user_id' => $userId, 'kind' => $kind,
            'reference' => 'VCKP-' . strtoupper(substr($kind, 0, 2)) . '-' . $inv->id . '-' . Str::upper(Str::random(8)), 'amount' => $amount, 'currency' => $inv->currency, 'status' => 'pending',
        ]);
        try {
            $data = $this->paystack->chargeAuthorization([
                'authorization_code' => $card->authorization_code, 'email' => $card->email, 'amount' => Paystack::minor($amount), 'currency' => $inv->currency,
                'reference' => $attempt->reference,
                'metadata' => ['document_id' => $inv->books_id, 'invoice' => $inv->number, 'client' => $inv->customer->name, 'source' => 'vck-contracts-portal', 'kind' => $kind],
            ]);
        } catch (\Throwable $e) {
            $attempt->update(['status' => 'failed', 'message' => $e->getMessage()]);
            $this->failed($attempt);
            return $attempt;
        }
        $status = $data['status'] ?? 'failed';
        $attempt->update([
            'status' => $status === 'success' ? 'success' : ($status === 'failed' ? 'failed' : 'pending'),
            'message' => $data['gateway_response'] ?? $data['_message'] ?? null,
            'response' => \Illuminate\Support\Arr::only($data, ['status', 'gateway_response', 'amount', 'currency', 'fees', 'paid_at', 'channel', 'id']),
        ]);
        Activity::log(($attempt->status === 'success' ? 'charged' : 'card charge ' . $attempt->status . ' for') . ' ' . $card->label() . ' · ' . money($amount, $inv->currency), $inv, $attempt->message);
        if ($attempt->status === 'failed') $this->failed($attempt);
        if ($attempt->status === 'success') { try { $this->sync->refresh($inv); } catch (\Throwable) {} }
        return $attempt;
    }

    private function failed(PaymentAttempt $a): void
    {
        $inv = $a->invoice; $c = $a->customer;
        if (Settings::bool('autopay.enabled') && $a->kind === 'autopay' && ($to = $c->billingEmail())) {
            Notifier::send($to, 'Card Payment Unsuccessful: Invoice ' . $inv?->number, [
                'We tried to charge your saved card for invoice ' . $inv?->number . ' (' . money($a->amount, $a->currency) . ') but the payment did not go through.',
                'Bank response: ' . ($a->message ?: 'declined') . '.',
                'Please update your card or pay the invoice online from the customer area. We will try again in ' . setting('autopay.retry_days', 2) . ' days.',
            ], route('customer.invoices.show', $inv), 'Pay Invoice');
        }
        Notifier::staff('Card Payment Failed: ' . $c->name, ['Invoice ' . $inv?->number . ' · ' . money($a->amount, $a->currency) . ' · ' . ($a->message ?: 'declined')], $inv ? route('invoices.show', $inv) : null, 'Open Invoice');
    }
}
