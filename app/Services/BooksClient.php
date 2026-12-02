<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Vcloud-Kitbox Books REST API v1 (docs: https://books.kitbox.cloud/api/docs). Books is the record for every invoice and payment. */
class BooksClient
{
    public function configured(): bool { return filled(config('services.books.url')) && filled(config('services.books.token')); }

    private function http(): PendingRequest
    {
        if (!$this->configured()) throw new BooksException('Vcloud-Kitbox Books is not connected: set VCLOUD_BOOKS_URL and VCLOUD_BOOKS_TOKEN in .env.');
        return Http::withToken((string) config('services.books.token'))
            ->baseUrl(rtrim((string) config('services.books.url'), '/') . '/api/v1')
            ->acceptJson()->asJson()->timeout(40)->connectTimeout(10);
    }

    private function send(string $method, string $path, array $data = [], ?string $idempotencyKey = null): Response
    {
        $req = $this->http();
        if ($idempotencyKey) $req = $req->withHeaders(['Idempotency-Key' => $idempotencyKey]);
        try {
            $res = $method === 'get' ? $req->get($path, $data) : $req->{$method}($path, $data);
        } catch (ConnectionException $e) {
            throw new BooksException('Could not reach Vcloud-Kitbox Books: ' . $e->getMessage(), 0, true);
        }
        if ($res->failed()) {
            $msg = $res->json('message') ?: ('HTTP ' . $res->status());
            if ($errs = $res->json('errors')) $msg .= ' — ' . collect($errs)->flatten()->take(4)->join(' ');
            throw new BooksException('Books: ' . $msg, $res->status(), $res->serverError() || $res->status() === 429);
        }
        return $res;
    }

    public function me(): array { return $this->send('get', '/me')->json(); }

    /** Every page of a list endpoint. */
    public function all(string $path, array $query = [], int $maxPages = 50): array
    {
        $out = []; $page = 1;
        do {
            $res = $this->send('get', $path, $query + ['page' => $page, 'per_page' => 200])->json();
            $out = array_merge($out, $res['data'] ?? []);
            $last = (int) ($res['meta']['last_page'] ?? 1);
        } while ($page++ < $last && $page <= $maxPages);
        return $out;
    }

    public function clients(?string $q = null): array { return $this->all('/clients', array_filter(['q' => $q])); }
    public function client(int $id): array { return $this->send('get', "/clients/$id")->json('data'); }
    public function createClient(array $data, string $key): array { return $this->send('post', '/clients', $data, $key)->json('data'); }
    public function products(): array { return $this->all('/products'); }
    public function bankAccounts(): array { return $this->send('get', '/accounts', ['banks' => 1])->json('data') ?? []; }
    public function taxRates(): array { return $this->send('get', '/tax-rates')->json('data') ?? []; }

    public function invoice(int $id): array { return $this->send('get', "/invoices/$id")->json('data'); }
    public function invoices(array $query): array { return $this->all('/invoices', $query); }

    public function findInvoiceByRef(string $externalRef): ?array
    {
        $res = $this->send('get', '/invoices', ['external_ref' => $externalRef, 'per_page' => 5])->json('data') ?? [];
        return collect($res)->first(fn ($d) => ($d['external_ref'] ?? null) === $externalRef && empty($d['deleted']));
    }

    public function createInvoice(array $payload, string $key): array { return $this->send('post', '/invoices', $payload, $key)->json('data'); }
    public function issueInvoice(int $id): array { return $this->send('post', "/invoices/$id/issue")->json('data'); }
    public function emailInvoice(int $id, array $data = []): void { $this->send('post', "/invoices/$id/email", $data); }

    public function invoicePdf(int $id): string
    {
        $res = $this->http()->accept('application/pdf')->get("/invoices/$id/pdf");
        if ($res->failed()) throw new BooksException('Books could not produce the PDF (HTTP ' . $res->status() . ').', $res->status());
        return $res->body();
    }

    public function statement(int $clientId, string $currency, string $from, string $to): array
    {
        return $this->send('get', "/clients/$clientId/statement", compact('currency', 'from', 'to'))->json('data') ?? [];
    }
}
