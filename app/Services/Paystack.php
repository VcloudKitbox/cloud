<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Paystack (https://paystack.com/docs/api/). The same Paystack account as Vcloud-Kitbox Books: Books' Paystack webhook records every
 *  successful charge whose metadata carries a Books invoice id (document_id), so payments taken here reach the books without a second posting. */
class Paystack
{
    public function configured(): bool { return filled(config('services.paystack.secret')); }

    private function http(): PendingRequest
    {
        if (!$this->configured()) throw new \RuntimeException('Paystack is not set up: add PAYSTACK_SECRET_KEY to .env.');
        return Http::withToken((string) config('services.paystack.secret'))->baseUrl((string) config('services.paystack.url'))->acceptJson()->asJson()->timeout(40);
    }

    public function currencyAllowed(string $c): bool
    {
        return in_array(strtoupper($c), array_map('trim', explode(',', strtoupper((string) setting('paystack.currencies')))), true);
    }

    public function initialize(array $data): array
    {
        $res = $this->http()->post('/transaction/initialize', $data);
        if (!$res->successful() || !$res->json('status')) throw new \RuntimeException('Paystack: ' . ($res->json('message') ?? 'could not start the payment'));
        return $res->json('data');
    }

    public function verify(string $reference): ?array
    {
        $res = $this->http()->get('/transaction/verify/' . rawurlencode($reference));
        return $res->successful() ? $res->json('data') : null;
    }

    /** Charge a saved card. Returns Paystack's data (status success / failed / pending...) or throws on a refused request. */
    public function chargeAuthorization(array $data): array
    {
        $res = $this->http()->post('/transaction/charge_authorization', $data);
        if (!$res->json('status') && !$res->json('data')) throw new \RuntimeException('Paystack: ' . ($res->json('message') ?? 'charge refused'));
        return $res->json('data') + ['_message' => $res->json('message')];
    }

    public function refund(string $reference): void
    {
        $this->http()->post('/refund', ['transaction' => $reference]);
    }

    public static function minor(float $amount): int { return (int) round($amount * 100); }
}
