<?php

namespace Database\Seeders;

use App\Models\Contract;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Fictional customers for trying the portal out:  php artisan db:seed --class=DemoSeeder  (never on the live server). */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(['email' => 'admin@example.com'], ['name' => 'Demo Administrator', 'role' => 'admin', 'password' => 'Password123', 'active' => true]);

        $p = fn ($type, $name, $code, $price, $cycle = 'monthly', $allow = null, $cur = 'USD') => Plan::firstOrCreate(['code' => $code],
            ['service_type' => $type, 'name' => $name, 'currency' => $cur, 'price' => $price, 'billing_cycle' => $cycle, 'allowance' => $allow, 'active' => true]);
        $gp50 = $p('starlink', '50GB GLOBAL PRIORITY', 'STL-GP50', 275, 'monthly', '50 GB');
        $gp1t = $p('starlink', '1TB GLOBAL PRIORITY', 'STL-GP1TB', 1500, 'monthly', '1 TB');
        $fbb = $p('inmarsat', 'FLEETBROADBAND 250 — 1GB', 'INM-FBB1G', 980, 'monthly', '1 GB');
        $fx = $p('inmarsat', 'FLEET XPRESS 4/1 MBPS', 'INM-FX4', 2650, 'monthly', '4/1 Mbps MIR');
        $vsat = $p('vsat', 'C-BAND VSAT 2/1 MBPS CIR', 'VSAT-C21', 4200, 'monthly', '2/1 Mbps CIR');
        $vps = $p('hosting', 'CLOUD VPS — 4 vCPU / 8 GB', 'HOST-VPS4', 85000, 'monthly', '4 vCPU, 8 GB, 160 GB SSD', 'NGN');
        $web = $p('hosting', 'WEB HOSTING & EMAIL', 'HOST-WEB', 180000, 'annual', '20 GB, 25 mailboxes', 'NGN');

        $mk = function (array $c) { return Customer::firstOrCreate(['code' => $c['code']], $c + ['status' => 'active', 'consolidate_billing' => true]); };
        $a = $mk(['name' => 'ATLANTIC OFFSHORE VESSELS LIMITED', 'code' => 'ATLOFF', 'email' => 'accounts@example.com', 'phone' => '+234 800 000 0001', 'address' => "12 HARBOUR ROAD\nPORT HARCOURT, RIVERS STATE", 'currency' => 'USD', 'payment_terms' => 4]);
        $b = $mk(['name' => 'DELTA RIG SERVICES LIMITED', 'code' => 'DELRIG', 'email' => 'finance@example.com', 'address' => "SUITE 2, 5 CREEK ROAD\nWARRI, DELTA STATE", 'currency' => 'USD', 'payment_terms' => 14]);
        $c = $mk(['name' => 'LAGOS FREIGHT HUB LIMITED', 'code' => 'LFHUB', 'email' => 'it@example.com', 'address' => "3 WHARF STREET\nAPAPA, LAGOS", 'currency' => 'NGN', 'payment_terms' => 7]);

        $start = today()->startOfMonth()->subMonthsNoOverflow(1);
        $con = fn ($cu, $title, $cur, $extra = []) => Contract::firstOrCreate(['customer_id' => $cu->id, 'title' => $title], $extra + [
            'number' => Contract::nextNumber(), 'status' => 'active', 'start_date' => $start, 'end_date' => $start->copy()->addYear()->subDay(), 'term_months' => 12,
            'auto_renew' => true, 'renewal_term_months' => 12, 'notice_days' => 30, 'currency' => $cur, 'period_anchor' => 'calendar', 'prorate' => true]);
        $line = fn ($ct, $plan, $label, $ident, $details = [], $extra = []) => Subscription::firstOrCreate(['contract_id' => $ct->id, 'label' => $label], $extra + [
            'customer_id' => $ct->customer_id, 'plan_id' => $plan->id, 'service_type' => $plan->service_type, 'identifier' => $ident, 'details' => $details ?: null,
            'quantity' => 1, 'unit_price' => $plan->price, 'billing_cycle' => $plan->billing_cycle, 'billing_timing' => 'advance', 'start_date' => $start,
            'next_period_start' => today()->startOfMonth(), 'last_billed_at' => $start, 'status' => 'active']);

        $c1 = $con($a, 'Starlink Maritime Data — Supply Vessels', 'USD');
        foreach (['MV OCEAN STAR' => 'KIT301234567', 'MV DELTA PRIDE' => 'KIT301234568', 'MV BONNY SPIRIT' => 'KIT301234569', 'MV ATLANTIC 7' => 'KIT301234570'] as $v => $k) $line($c1, $gp50, $v, $k, ['service_line' => 'SL-' . substr($k, -4)]);
        $c2 = $con($b, 'Rig Communications — VSAT and Inmarsat Backup', 'USD', ['tax_rate' => null, 'auto_renew' => false, 'end_date' => today()->addDays(45)]);
        $line($c2, $vsat, 'RIG DELTA-1', 'IDR-X7-88213', ['satellite' => 'Intelsat 37e', 'band' => 'C', 'cir' => '2/1 Mbps']);
        $line($c2, $fbb, 'RIG DELTA-1 BACKUP', '8987016000123456789', ['msisdn' => '+870 772 000 111', 'terminal' => 'FBB 250']);
        $l = $line($c2, $gp1t, 'RIG DELTA-1 CREW', 'KIT402998877', [], ['start_date' => today()->startOfMonth()->addDays(14), 'next_period_start' => today()->startOfMonth()->addDays(14), 'last_billed_at' => null]);
        $c3 = $con($c, 'Cloud Hosting', 'NGN');
        $line($c3, $vps, 'ERP SERVER', 'erp.lfhub.example', ['ip' => '203.0.113.10', 'location' => 'Lagos']);
        $line($c3, $web, 'LFHUB.EXAMPLE', 'lfhub.example', [], ['next_period_start' => $start->copy()->addYear()]);

        User::updateOrCreate(['email' => 'customer@example.com'], ['name' => 'Ada Customer', 'role' => 'customer', 'customer_id' => $a->id, 'password' => 'Password123', 'active' => true, 'is_billing_contact' => true]);
    }
}
