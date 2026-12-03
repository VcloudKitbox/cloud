<?php

namespace App\Http\Controllers;

use App\Models\CardAuthorization;
use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Services\Activity;
use App\Services\InvoiceSync;
use App\Services\Paystack;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Customer payments through Paystack, started from the customer area.
 * The Paystack metadata carries the Books invoice id (document_id): Books' own Paystack webhook records the payment against that invoice.
 * Here we verify it, optionally keep the card for automatic payments, and refresh the invoice.
 */
class PaymentController extends Controller
{
    public function pay(Request $r, Invoice $invoice, Paystack $paystack, InvoiceSync $sync)
    {
        $u = $r->user();
        abort_unless($invoice->customer_id === $u->customer_id && $invoice->books_id, 404);
        try { $invoice = $sync->refresh($invoice); } catch (\Throwable) {}
        if (!$invoice->isOpen()) return back()->with('ok', 'This invoice is already paid.');
        if (!$paystack->configured() || !$paystack->currencyAllowed($invoice->currency)) return back()->withErrors(['general' => 'Online payment is not available for ' . $invoice->currency . ' invoices. Please use the bank details on the invoice.']);
        $a = PaymentAttempt::create(['invoice_id' => $invoice->id, 'customer_id' => $u->customer_id, 'user_id' => $u->id, 'kind' => 'pay_now',
            'reference' => 'VCKP-PN-' . $invoice->id . '-' . Str::upper(Str::random(8)), 'amount' => $invoice->balance, 'currency' => $invoice->currency,
            'status' => 'pending', 'save_card' => $r->boolean('save_card')]);
        $data = $paystack->initialize([
            'email' => $u->email, 'amount' => Paystack::minor((float) $invoice->balance), 'currency' => $invoice->currency, 'reference' => $a->reference,
            'callback_url' => route('pay.callback'),
            'metadata' => ['document_id' => $invoice->books_id, 'invoice' => $invoice->number, 'client' => $invoice->customer->name, 'source' => 'vck-contracts-portal', 'kind' => 'pay_now'],
        ] + ($a->save_card ? ['channels' => ['card']] : []));
        return redirect()->away($data['authorization_url']);
    }

    /** Authorise a card for automatic payments without paying an invoice: a small charge that is refunded straight away. */
    public function addCard(Request $r, Paystack $paystack)
    {
        $u = $r->user();
        $r->validate(['consent' => 'accepted'], ['consent.accepted' => 'Please confirm that Vcloud-Kitbox may charge this card for your invoices.']);
        $amount = max(50, (int) setting('paystack.card_setup_amount', 50));
        $a = PaymentAttempt::create(['customer_id' => $u->customer_id, 'user_id' => $u->id, 'kind' => 'card_setup', 'reference' => 'VCKP-CS-' . $u->customer_id . '-' . Str::upper(Str::random(8)),
            'amount' => $amount, 'currency' => 'NGN', 'status' => 'pending', 'save_card' => true]);
        $data = $paystack->initialize(['email' => $u->email, 'amount' => Paystack::minor($amount), 'currency' => 'NGN', 'reference' => $a->reference,
            'callback_url' => route('pay.callback'), 'channels' => ['card'], 'metadata' => ['purpose' => 'card_setup', 'source' => 'vck-contracts-portal', 'customer' => $u->customer->name]]);
        return redirect()->away($data['authorization_url']);
    }

    public function callback(Request $r, Paystack $paystack, InvoiceSync $sync)
    {
        $a = PaymentAttempt::where('reference', (string) $r->query('reference'))->first();
        if (!$a) return redirect()->route('login');
        if ($a->status === 'pending') {
            $data = $paystack->verify($a->reference);
            $ok = $data && ($data['status'] ?? '') === 'success' && strtoupper($data['currency'] ?? '') === $a->currency && (int) ($data['amount'] ?? 0) === Paystack::minor((float) $a->amount);
            $a->update(['status' => $ok ? 'success' : (($data['status'] ?? '') === 'abandoned' ? 'abandoned' : 'failed'), 'message' => $data['gateway_response'] ?? null,
                'response' => \Illuminate\Support\Arr::only($data ?? [], ['status', 'gateway_response', 'amount', 'currency', 'fees', 'paid_at', 'channel', 'id'])]);
            Activity::$actor = $a->user?->name ?? 'customer';
            if ($ok) {
                if ($a->save_card && ($auth = $data['authorization'] ?? null) && !empty($auth['reusable'])) $this->keepCard($a, $auth, $data['customer']['email'] ?? $a->user?->email);
                if ($a->kind === 'card_setup') { try { $paystack->refund($a->reference); $a->update(['status' => 'refunded']); } catch (\Throwable) {} }
                if ($a->invoice) { try { $sync->refresh($a->invoice); } catch (\Throwable) {} }
                Activity::log($a->kind === 'card_setup' ? 'saved a card for automatic payments' : 'paid online ' . money($a->amount, $a->currency), $a->invoice ?? $a->customer);
            }
        }
        // a paid store order is set up at ResellerClub straight away (store:reconcile catches any callback that never arrives)
        if ($a->kind === 'store' && $a->status === 'success' && $a->storeOrder) {
            try { app(\App\Services\StoreProvisioner::class)->paid($a); } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::error('Store provisioning crashed', ['attempt' => $a->id, 'e' => $e->getMessage()]); }
        }
        $user = $r->user();
        if (!$user || $user->customer_id !== $a->customer_id) return response('Payment ' . ($a->status === 'success' || $a->status === 'refunded' ? 'received. Thank you.' : 'not completed.'));
        $ok = in_array($a->status, ['success', 'refunded']);
        if ($a->kind === 'store') {
            app(\App\Services\StoreCart::class)->clear();
            return redirect()->route('customer.orders.show', $a->store_order_id)->with($ok ? 'ok' : 'warn', $ok
                ? 'Payment received — thank you. Your order is being set up; this page shows each item as it completes.'
                : 'The payment was not completed' . ($a->message ? ': ' . $a->message : '') . '. You can try again from this page.');
        }
        if ($a->kind === 'card_setup') return redirect()->route('customer.cards')->with($ok ? 'ok' : 'warn', $ok ? 'Card saved for automatic payments. The ₦' . number_format($a->amount) . ' check charge has been refunded.' : 'The card was not saved: ' . ($a->message ?: 'payment not completed') . '.');
        return redirect()->route('customer.invoices.show', $a->invoice_id)->with($ok ? 'ok' : 'warn', $ok
            ? 'Payment received — thank you.' . ($a->save_card ? ' Your card is saved for automatic payments.' : '') . ' It shows as paid once our accounts system records it, usually within a minute.'
            : 'The payment was not completed' . ($a->message ? ': ' . $a->message : '') . '.');
    }

    private function keepCard(PaymentAttempt $a, array $auth, ?string $email): void
    {
        $existing = $auth['signature'] ?? null ? CardAuthorization::where('customer_id', $a->customer_id)->where('signature', $auth['signature'])->where('status', 'active')->first() : null;
        $fields = ['authorization_code' => $auth['authorization_code'], 'email' => $email ?: $a->user?->email, 'card_type' => trim($auth['card_type'] ?? ''), 'brand' => $auth['brand'] ?? null,
            'last4' => $auth['last4'] ?? null, 'exp_month' => $auth['exp_month'] ?? null, 'exp_year' => $auth['exp_year'] ?? null, 'bank' => $auth['bank'] ?? null,
            'currency' => $a->currency, 'autopay' => true, 'status' => 'active', 'consented_at' => now(), 'user_id' => $a->user_id];
        $card = $existing ? tap($existing)->update($fields) : CardAuthorization::create($fields + ['customer_id' => $a->customer_id, 'signature' => $auth['signature'] ?? null]);
        // one card pays automatically
        CardAuthorization::where('customer_id', $a->customer_id)->where('id', '!=', $card->id)->update(['autopay' => false]);
        $a->update(['card_authorization_id' => $card->id]);
    }
}
