<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\Activity;
use App\Services\BooksClient;
use App\Support\Settings;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public const TABS = ['billing' => 'Billing', 'payments' => 'Card Payments', 'books' => 'Vcloud-Kitbox Books', 'contracts' => 'Contracts', 'company' => 'Company'];

    private const FIELDS = [
        'company' => ['company.name' => 'string', 'company.email' => 'email', 'company.phone' => 'string', 'company.address' => 'text', 'company.rc' => 'string'],
        'contracts' => ['contracts.prefix' => 'string', 'contracts.reminder_days' => 'int', 'contracts.notify_customer' => 'bool', 'currencies' => 'string'],
        'billing' => ['billing.run_time' => 'time', 'billing.lead_days' => 'int', 'billing.auto_issue' => 'bool', 'billing.auto_email' => 'bool', 'billing.create_clients' => 'bool', 'billing.show_identifier' => 'bool'],
        'payments' => ['autopay.enabled' => 'bool', 'autopay.timing' => 'string', 'autopay.max_attempts' => 'int', 'autopay.retry_days' => 'int', 'paystack.currencies' => 'string', 'paystack.card_setup_amount' => 'int'],
    ];

    public function show(Request $r, BooksClient $books, string $tab = 'billing')
    {
        abort_unless(isset(self::TABS[$tab]), 404);
        $data = ['tab' => $tab, 'tabs' => self::TABS];
        if ($tab === 'books') {
            $data['configured'] = $books->configured();
            $data['me'] = session('books.me');
            $data['unlinked'] = Customer::whereNull('books_client_id')->where('status', '!=', 'archived')->orderBy('name')->get();
            $data['webhookUrl'] = route('webhooks.books');
            $data['lastSync'] = setting('books.last_sync');
        }
        if ($tab === 'payments') $data['paystack'] = app(\App\Services\Paystack::class)->configured();
        return view('settings.show', $data);
    }

    public function update(Request $r, string $tab)
    {
        abort_unless(isset(self::FIELDS[$tab]), 404);
        foreach (self::FIELDS[$tab] as $key => $type) {
            $field = str_replace('.', '_', $key);
            $v = $r->input($field);
            $v = match ($type) {
                'bool' => $r->boolean($field) ? '1' : '0',
                'int' => (string) max(0, (int) $v),
                'email' => filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : '',
                'time' => preg_match('/^\d{2}:\d{2}$/', (string) $v) ? $v : '06:00',
                default => trim((string) $v),
            };
            if ($key === 'autopay.timing' && !in_array($v, ['issue', 'due'])) $v = 'due';
            if (in_array($key, ['currencies', 'paystack.currencies'])) $v = strtoupper(preg_replace('/[^A-Za-z,]/', '', $v));
            Settings::set($key, $v);
        }
        return back()->with('ok', 'Settings saved.');
    }

    public function testBooks(BooksClient $books)
    {
        $me = $books->me();
        $banks = $books->bankAccounts();
        cache()->put('books.banks', $banks, 600);
        session()->flash('books.me', ['me' => $me, 'banks' => count($banks)]);
        return back()->with('ok', 'Connected to Vcloud-Kitbox Books.');
    }

    /** Link unlinked customers to Books clients with exactly the same name (ignoring case and punctuation), and pull their invoices. */
    public function importClients(BooksClient $books)
    {
        $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', strtolower(str_replace(['limited', 'ltd', 'nigeria', 'nig'], '', strtolower((string) $s))));
        $clients = collect($books->clients())->filter(fn ($c) => empty($c['archived']) && empty($c['merged_into_id']))->groupBy(fn ($c) => $norm($c['name']));
        $linked = 0; $created = 0;
        foreach (Customer::whereNull('books_client_id')->get() as $cu) {
            $m = $clients->get($norm($cu->name));
            if ($m && $m->count() === 1 && !Customer::where('books_client_id', $m[0]['id'])->exists()) { $cu->update(['books_client_id' => $m[0]['id']]); $linked++; }
        }
        if (request()->boolean('create_customers')) {
            foreach ($clients as $group) {
                $c = $group[0];
                if (Customer::where('books_client_id', $c['id'])->exists()) continue;
                Customer::create(['name' => $c['name'], 'books_client_id' => $c['id'], 'email' => $c['email'], 'phone' => $c['phone'], 'currency' => $c['currency'] ?: 'USD',
                    'address' => collect([$c['address1'] ?? null, $c['address2'] ?? null, $c['city'] ?? null, $c['state'] ?? null])->filter()->join("\n") ?: null,
                    'payment_terms' => $c['payment_terms'] ?? null, 'status' => 'active', 'consolidate_billing' => true]);
                $created++;
            }
        }
        $n = app(\App\Services\InvoiceSync::class)->pull();
        Activity::log("matched $linked customer(s) to Books clients" . ($created ? ", added $created customer(s) from Books" : ''));
        return back()->with('ok', "Linked $linked customer(s) by name" . ($created ? ", added $created customer(s) from Books" : '') . "; $n invoice(s) brought in.");
    }
}
