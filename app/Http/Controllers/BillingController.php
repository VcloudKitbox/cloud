<?php

namespace App\Http\Controllers;

use App\Models\BillingRun;
use App\Services\BillingEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BillingController extends Controller
{
    /** What the billing run will invoice up to a date (nothing is changed). */
    public function upcoming(Request $r, BillingEngine $engine)
    {
        $asOf = $r->filled('date') ? Carbon::parse($r->date) : today();
        $groups = $engine->preview($asOf);
        $later = $engine->preview(today()->addDays(30))->reject(fn ($g) => $groups->contains(fn ($x) => $x['key'] === $g['key'] && $x['total'] == $g['total']));
        return view('billing.upcoming', ['asOf' => $asOf, 'groups' => $groups, 'later' => $later, 'lastRun' => BillingRun::latest('id')->first(),
            'booksReady' => app(\App\Services\BooksClient::class)->configured()]);
    }

    public function run(Request $r, BillingEngine $engine)
    {
        $d = $r->validate(['date' => 'nullable|date|before_or_equal:' . today()->addDays(31)->toDateString(), 'customers' => 'nullable|array', 'customers.*' => 'integer']);
        $lock = cache()->lock('billing-run', 900);
        if (!$lock->get()) return back()->withErrors(['general' => 'A billing run is already in progress. Try again in a minute.']);
        try {
            $run = $engine->run(isset($d['date']) ? Carbon::parse($d['date']) : today(), 'manual', $r->user()->id, $d['customers'] ?? null);
        } finally { $lock->release(); }
        return redirect()->route('billing.runs.show', $run)->with($run->errors_count ? 'warn' : 'ok',
            $run->invoices_count . ' invoice(s) created in Books' . ($run->errors_count ? ', ' . $run->errors_count . ' problem(s) — see below.' : '.'));
    }

    public function runs()
    {
        return view('billing.runs', ['runs' => BillingRun::with('user')->latest('id')->paginate(per_page())]);
    }

    public function show(BillingRun $run)
    {
        $run->load(['items.customer', 'items.invoice', 'user']);
        return view('billing.run', compact('run'));
    }
}
