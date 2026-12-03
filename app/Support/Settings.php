<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class Settings
{
    public const DEFAULTS = [
        'company.name' => 'Vcloud-Kitbox Nigeria Ltd',
        'company.email' => '',            // e.g. accounts@kitbox.cloud
        'company.phone' => '+44 (0) 7311 671724',
        'company.address' => "10 Anuoluwapo Close\nOff Opebi Road, Ikeja\nLagos 100212",
        'company.rc' => 'RC 7027774',
        'contracts.prefix' => 'VCK-CTR-', 'counter.contract' => '1',
        'contracts.reminder_days' => '60',          // tell staff this many days before a contract ends
        'contracts.notify_customer' => '1',         // also tell the customer's billing contact
        'currencies' => 'USD,NGN',
        'billing.lead_days' => '0',                 // invoice advance-billed periods this many days early
        'billing.run_time' => '06:00',
        'billing.auto_issue' => '1',                // issue in Books (post to the ledger) on creation; off = drafts for review
        'billing.auto_email' => '1',                // ask Books to email each new invoice to the client's contacts
        'billing.create_clients' => '1',            // create the client in Books when a customer is not linked yet
        'billing.show_identifier' => '0',           // print the kit / SIM / serial under each line
        'autopay.enabled' => '1',
        'autopay.timing' => 'due',                  // issue (on the invoice date) or due (on the due date)
        'autopay.max_attempts' => '3',
        'autopay.retry_days' => '2',
        'paystack.currencies' => 'NGN,USD',
        'paystack.card_setup_amount' => '50',       // NGN charged and refunded to authorise a card without paying an invoice
        'store.enabled' => '1',                     // the public hosting store at /store
        'store.currency' => 'NGN',                  // must match the selling currency of the ResellerClub account
        'store.products' => 'hosting,wordpress,email,ssl,vps',
        'store.tlds' => 'com,com.ng,ng,net,org,co,online,info',
        'store.default_ns' => '',                   // nameservers for new domains, comma-separated (RC panel → Settings → Default Name Servers)
        'store.privacy' => '1',                     // switch on privacy protection for new domains where the registry allows it
        'store.order_prefix' => 'ORD-', 'counter.store_order' => '1000',
        'store.reminder_days' => '30',              // remind customers this many days before a domain or service expires
    ];

    public static function get(string $key, $default = null)
    {
        $all = rescue(fn () => Cache::rememberForever('settings', fn () => Setting::pluck('value', 'key')->all()), [], false);
        return $all[$key] ?? self::DEFAULTS[$key] ?? $default;
    }

    public static function set(string $key, $value): void
    {
        $old = Setting::where('key', $key)->value('value');
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings');
        if ((string) $old === (string) $value || str_starts_with($key, 'counter.')) return;
        \App\Services\Activity::log('changed setting ' . $key, null, \Illuminate\Support\Str::limit((string) ($old ?? '(none)'), 120) . ' → ' . \Illuminate\Support\Str::limit((string) ($value ?? '(none)'), 120));
    }

    public static function currencies(): array { return array_values(array_filter(array_map('trim', explode(',', (string) self::get('currencies'))))); }
    public static function bool(string $key): bool { return (string) self::get($key) === '1'; }
}
