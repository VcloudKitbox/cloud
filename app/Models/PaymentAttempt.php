<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentAttempt extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['response' => 'array', 'save_card' => 'boolean', 'books_confirmed_at' => 'datetime', 'amount' => 'decimal:2'];

    public const KINDS = ['autopay' => 'Automatic Card Payment', 'pay_now' => 'Online Payment', 'card_setup' => 'Card Authorisation', 'staff_charge' => 'Card Charged by Staff', 'store' => 'Online Store Order'];

    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function customer() { return $this->belongsTo(Customer::class); }
    public function card() { return $this->belongsTo(CardAuthorization::class, 'card_authorization_id'); }
    public function user() { return $this->belongsTo(User::class); }
    public function storeOrder() { return $this->belongsTo(StoreOrder::class); }
}
