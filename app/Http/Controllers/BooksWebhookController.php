<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\WebhookReceipt;
use App\Services\Activity;
use App\Services\BooksClient;
use App\Services\InvoiceSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Events from Vcloud-Kitbox Books (Settings → API & Webhooks there): keeps invoice status and balances current. */
class BooksWebhookController extends Controller
{
    public function __invoke(Request $r, InvoiceSync $sync, BooksClient $books)
    {
        $secret = (string) config('services.books.webhook_secret');
        if ($secret === '') return response('webhook secret not set', 503);
        $sig = (string) $r->header('X-Vcloud-Signature');
        if ($sig === '' || !hash_equals(hash_hmac('sha256', $r->getContent(), $secret), $sig)) return response('invalid signature', 401);

        $event = (string) ($r->input('event') ?: $r->header('X-Vcloud-Event'));
        $delivery = (string) ($r->header('X-Vcloud-Delivery') ?: $r->input('id'));
        if ($event === 'ping') return response('pong');
        if ($delivery !== '' && WebhookReceipt::where('delivery_id', $delivery)->exists()) return response('already handled');

        Activity::$actor = 'Books webhook';
        $data = (array) $r->input('data', []);
        try {
            if (str_starts_with($event, 'invoice.') && !empty($data['id'])) {
                $sync->store($event === 'invoice.deleted' ? ['deleted' => true] + $data : $data);
            } elseif (str_starts_with($event, 'payment.')) {
                foreach ($data['allocations'] ?? [] as $a) {
                    if (($a['type'] ?? 'invoice') !== 'invoice' || empty($a['document_id'])) continue;
                    $inv = Invoice::where('books_id', $a['document_id'])->first();
                    if ($inv || \App\Models\Customer::where('books_client_id', $data['client_id'] ?? 0)->exists()) $sync->store($books->invoice((int) $a['document_id']), $inv);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Books webhook not processed', ['event' => $event, 'e' => $e->getMessage()]);
            return response('try again', 503);   // Books retries
        }
        if ($delivery !== '') WebhookReceipt::firstOrCreate(['delivery_id' => $delivery], ['event' => $event]);
        return response('ok');
    }
}
