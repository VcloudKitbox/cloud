<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractDocument extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['customer_visible' => 'boolean'];

    public function contract() { return $this->belongsTo(Contract::class); }
    public function uploader() { return $this->belongsTo(User::class, 'uploaded_by'); }
    public function previewable(): bool { return in_array($this->mime, ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp']); }
}
