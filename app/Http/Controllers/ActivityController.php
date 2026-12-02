<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function __invoke(Request $r)
    {
        $q = \App\Models\Activity::with('user')->latest('id');
        if ($r->filled('q')) $q->where(fn ($w) => $w->where('action', 'like', "%{$r->q}%")->orWhere('details', 'like', "%{$r->q}%")->orWhere('actor', 'like', "%{$r->q}%"));
        return view('settings.activity', ['items' => $q->paginate(per_page(100))->withQueryString()]);
    }
}
