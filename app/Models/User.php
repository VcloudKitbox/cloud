<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'password', 'role', 'customer_id', 'is_billing_contact', 'active'];
    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /** Staff roles; customer contacts have role "customer". */
    public const ROLES = [
        'admin' => 'Administrator',
        'manager' => 'Contracts Manager',
        'billing' => 'Billing Officer',
        'viewer' => 'Read Only',
        'customer' => 'Customer Contact',
    ];

    public const ABILITIES = [
        'admin' => ['*'],
        'manager' => ['view', 'contracts', 'customers', 'billing', 'requests'],
        'billing' => ['view', 'billing', 'requests'],
        'viewer' => ['view'],
        'customer' => [],
    ];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean', 'is_billing_contact' => 'boolean', 'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted', 'two_factor_confirmed_at' => 'datetime', 'invited_at' => 'datetime', 'last_login_at' => 'datetime'];
    }

    public function customer() { return $this->belongsTo(Customer::class); }

    public function isCustomer(): bool { return $this->role === 'customer'; }
    public function isStaff(): bool { return !$this->isCustomer(); }

    public function hasTwoFactor(): bool { return $this->two_factor_confirmed_at !== null && !blank($this->two_factor_secret); }

    /** Staff must use two-factor sign-in; customer contacts may switch it on. */
    public function requiresTwoFactor(): bool { return $this->isStaff() && (bool) config('security.two_factor.required', true); }

    public function canDo(string $ability): bool
    {
        $a = self::ABILITIES[$this->role] ?? [];
        return in_array('*', $a) || in_array($ability, $a);
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    }
}
