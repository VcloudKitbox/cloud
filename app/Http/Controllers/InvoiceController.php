<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Services\Activity;
use App\Services\Autopay;
use App\Services\BooksClient;
use App\Services\InvoiceSync;
use Illuminate\Http\Request;

/** Invoices as held in Books (this portal keeps a copy for lists, the customer area and automatic payments). */
class InvoiceController extends Controller
{
    public function index(Request $r)
    {
        $q = Invoice::with(['customer', 'contract'])->whereNotNull('books_id');
        if ($r->filled('q')) $q->where(fn ($w) => $w->where('number', 'like', "%{$r->q}%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$r->q}%")));
        match ($r->status) {
            'open' => $q->open(), 'overdue' => $q->open()->whereDate('due_date', '<', today()), 'paid' => $q->where('status', 'paid'),
            'draft' => $q->where('status', 'draft'), 'cancelled' => $q->where('status', 'cancelled'), default => null,
        };
        if ($r->filled('source')) $q->where('source', $r->source);
        if ($r->filled('customer')) $q->where('customer_id', $r->customer);
        $invoices = $q->latest('date')->latest('id')->paginate(per_page())->withQueryString();
        $sum = Invoice::open()->selectRaw('currency, sum(balance) as t')->groupBy('currency')->pluck('t', 'currency')->all();
        return view('invoices.index', compact('invoices', 'sum'));
    }

    public function show(Invoice $invoice)
    {
        $invoice->load(['customer', 'contract', 'run', 'attempts.card', 'attempts.user', 'charges']);
        return view('invoices.show', ['invoice' => $invoice, 'card' => $invoice->customer->autopayCard(), 'cards' => $invoice->customer->cards]);
    }

    public function pdf(Invoice $invoice, BooksClient $books) { return self::pdfResponse($invoice, $books); }

    public static function pdfResponse(Invoice $invoice, BooksClient $books)
    {
        abort_unless($invoice->books_id, 404);
        return response($books->invoicePdf($invoice->books_id), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => download_disposition('Invoice ' . $invoice->number . '.pdf', !request()->boolean('download'))]);
    }

    public function refresh(Invoice $invoice, InvoiceSync $sync)
    {
        $sync->refresh($invoice);
        return back()->with('ok', 'Invoice updated from Books.');
    }

    public function sync(InvoiceSync $sync)
    {
        $n = $sync->pull(now()->subDays(60));
        return back()->with('ok', "$n invoice(s) updated from Books.");
    }

    public function email(Invoice $invoice, BooksClient $books)
    {
        $books->emailInvoice($invoice->books_id);
        Activity::log('asked Books to email invoice ' . $invoice->number, $invoice);
        return back()->with('ok', 'Books is emailing invoice ' . $invoice->number . ' to the client\'s contacts.');
    }

    /** Staff charge the customer's saved card now (the customer agreed to it when saving the card). */
    public function charge(Request $r, Invoice $invoice, Autopay $autopay)
    {
        $card = $r->filled('card') ? $invoice->customer->cards()->findOrFail($r->card) : null;
        $a = $autopay->charge($invoice, 'staff_charge', $card, $r->user()->id);
        return back()->with($a->status === 'success' ? 'ok' : 'warn', $a->status === 'success'
            ? 'Card charged ' . money($a->amount, $a->currency) . '. Books records the payment from Paystack.'
            : 'The card was not charged: ' . ($a->message ?: $a->status) . '.');
    }

    public function payments(Request $r)
    {
        $q = PaymentAttempt::with(['customer', 'invoice', 'card', 'user'])->where('kind', '!=', 'card_setup');
        if ($r->status === 'unconfirmed') $q->where('status', 'success')->whereNull('books_confirmed_at');
        elseif ($r->filled('status')) $q->where('status', $r->status);
        if ($r->filled('kind')) $q->where('kind', $r->kind);
        return view('invoices.payments', ['attempts' => $q->latest('id')->paginate(per_page())->withQueryString()]);
    }
}
