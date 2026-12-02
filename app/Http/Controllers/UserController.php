<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use App\Services\Activity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return view('users.index', ['users' => User::where('role', '!=', 'customer')->orderBy('name')->get()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:190', 'email' => 'required|email|unique:users,email', 'role' => 'required|in:admin,manager,billing,viewer']);
        $u = User::create($d + ['email' => strtolower($d['email']), 'active' => true]);
        AuthController::mailLink($u, true);
        Activity::log('added staff user', $u, $u->email . ' · ' . User::ROLES[$u->role]);
        return back()->with('ok', $u->name . ' added and emailed a link to set a password.');
    }

    public function update(Request $r, User $user)
    {
        abort_if($user->isCustomer(), 404);
        $d = $r->validate(['name' => 'required|string|max:190', 'role' => 'required|in:admin,manager,billing,viewer']);
        $d['active'] = $r->boolean('active');
        if ($user->id === $r->user()->id && (!$d['active'] || $d['role'] !== 'admin')) return back()->withErrors(['general' => 'You cannot remove your own administrator access.']);
        $user->update($d);
        Activity::log('updated staff user', $user);
        return back()->with('ok', 'User saved.');
    }

    // ---- customer contacts (people who sign in to the customer area)
    public function storeContact(Request $r, Customer $customer)
    {
        $d = $r->validate(['name' => 'required|string|max:190', 'email' => 'required|email|unique:users,email', 'phone' => 'nullable|string|max:60'],
            ['email.unique' => 'That email already has an account.']);
        $u = User::create($d + ['email' => strtolower($d['email']), 'role' => 'customer', 'customer_id' => $customer->id, 'active' => true, 'is_billing_contact' => $r->boolean('is_billing_contact')]);
        Activity::log('added contact ' . $u->name, $customer);
        if ($r->boolean('invite')) AuthController::mailLink($u, true);
        return back()->with('ok', $u->name . ' added' . ($r->boolean('invite') ? ' and invited to the customer area.' : '.'));
    }

    public function updateContact(Request $r, User $user)
    {
        abort_unless($user->isCustomer(), 404);
        $d = $r->validate(['name' => 'required|string|max:190', 'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)], 'phone' => 'nullable|string|max:60']);
        $user->update($d + ['email' => strtolower($d['email']), 'active' => $r->boolean('active'), 'is_billing_contact' => $r->boolean('is_billing_contact')]);
        Activity::log('updated contact ' . $user->name, $user->customer);
        return back()->with('ok', 'Contact saved.');
    }

    public function invite(User $user)
    {
        AuthController::mailLink($user, true);
        Activity::log('invited ' . $user->email, $user->customer ?? $user);
        return back()->with('ok', 'Invitation sent to ' . $user->email . '.');
    }
}
