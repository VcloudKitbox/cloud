<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Models\StoreOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Turns a cart into an order: prices from RC (worked out again here), an invoice in Vcloud-Kitbox Books (when Books is connected)
 * and a Paystack payment whose metadata carries the Books invoice id, so Books' own Paystack webhook records the payment.
 * Nothing is ordered at ResellerClub until Paystack confirms the payment (StoreProvisioner).
 */
class StoreCheckout
{
    public function __construct(private StoreCatalog $catalog, private BooksClient $books, private BillingEngine $billing, private InvoiceSync $sync, private Paystack $paystack) {}

    public function place(Customer $customer, User $user, array $cartItems): StoreOrder
    {
        if (!$cartItems) throw new \RuntimeException('Your cart is empty.');
        $currency = $this->catalog->currency();
        if (!$this->paystack->configured() || !$this->paystack->currencyAllowed($currency)) throw new \RuntimeException("Online payment in $currency is not available at the moment. Please contact us to order.");

        $lines = [];
        foreach ($cartItems as $i) {
            $amount = $this->catalog->price($i);
            if ($amount === null || $amount <= 0) throw new \RuntimeException('We could not price ' . $i['domain'] . ' just now. Remove it from your cart or try again in a few minutes.');
            if ($i['product'] !== 'domain' && !$this->catalog->product($i['product'])) throw new \RuntimeException('That product is no longer on sale.');
            $productKey = $i['product'] === 'domain' ? ($i['classkey'] ?? null) : $this->catalog->productKey($i['product']);
            $lines[] = ['action' => $i['action'], 'product' => $i['product'], 'product_key' => $productKey, 'plan_id' => $i['plan_id'], 'plan_name' => $i['plan_name'],
                'domain' => strtolower($i['domain']), 'months' => (int) $i['months'], 'quantity' => max(1, (int) ($i['quantity'] ?? 1)), 'amount' => $amount,
                'options' => array_filter(($i['options'] ?? []) + ['service_id' => $i['service_id'] ?? null]) ?: null];
        }

        $order = DB::transaction(function () use ($customer, $user, $currency, $lines) {
            $order = StoreOrder::create(['number' => StoreOrder::nextNumber(), 'customer_id' => $customer->id, 'user_id' => $user->id, 'currency' => $currency,
                'total' => round(array_sum(array_column($lines, 'amount')), 2), 'status' => 'pending_payment']);
            foreach ($lines as $l) $order->items()->create($l);
            return $order;
        });
        Activity::log('placed store order ' . $order->number, $order, money($order->total, $order->currency));

        if ($this->books->configured()) $this->invoice($order);
        return $order->fresh(['items', 'invoice']);
    }

    /** One Books invoice per order, issued straight away (the customer pays it now). Idempotent by external_ref. */
    public function invoice(StoreOrder $order): Invoice
    {
        if ($order->invoice) return $order->invoice;
        $ref = 'VCKP-STORE-' . $order->id;
        $clientId = $this->billing->ensureClient($order->customer, true);
        $payload = [
            'client_id' => $clientId, 'date' => today()->toDateString(), 'due_date' => today()->toDateString(), 'currency' => $order->currency, 'external_ref' => $ref,
            'issue' => true, 'private_notes' => 'Online store order ' . $order->number . ' (ResellerClub)',
            'lines' => $order->items->map(fn ($i) => ['description' => mb_strtoupper($i->title()), 'quantity' => 1, 'unit_cost' => (float) $i->amount])->values()->all(),
        ];
        try {
            $data = $this->books->findInvoiceByRef($ref) ?? $this->books->createInvoice($payload, $ref);
            if (($data['status'] ?? '') === 'draft') $data = $this->books->issueInvoice($data['id']);
        } catch (\Throwable $e) {
            Log::warning('Store invoice not created in Books', ['order' => $order->id, 'e' => $e->getMessage()]);
            throw new \RuntimeException('We could not prepare your invoice just now. Please try again in a minute.');
        }
        $inv = $this->sync->store($data, Invoice::firstOrNew(['external_ref' => $ref], ['customer_id' => $order->customer_id, 'source' => 'store', 'currency' => $order->currency]));
        $order->update(['invoice_id' => $inv->id]);
        return $inv;
    }

    /** Start the Paystack payment for the order; returns the Paystack checkout URL. */
    public function pay(StoreOrder $order, User $user): string
    {
        if ($order->isPaid()) throw new \RuntimeException('This order is already paid.');
        $a = PaymentAttempt::create(['invoice_id' => $order->invoice_id, 'store_order_id' => $order->id, 'customer_id' => $order->customer_id, 'user_id' => $user->id,
            'kind' => 'store', 'reference' => 'VCKP-SO-' . $order->id . '-' . Str::upper(Str::random(8)), 'amount' => $order->total, 'currency' => $order->currency, 'status' => 'pending']);
        $data = $this->paystack->initialize([
            'email' => $user->email, 'amount' => Paystack::minor((float) $order->total), 'currency' => $order->currency, 'reference' => $a->reference,
            'callback_url' => route('pay.callback'),
            'metadata' => array_filter(['document_id' => $order->invoice?->books_id, 'invoice' => $order->invoice?->number, 'order' => $order->number,
                'client' => $order->customer->name, 'source' => 'vck-contracts-portal', 'kind' => 'store']),
        ]);
        $order->update(['payment_reference' => $a->reference]);
        return $data['authorization_url'];
    }
}
