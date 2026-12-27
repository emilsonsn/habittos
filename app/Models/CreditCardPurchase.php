<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditCardPurchase extends Model
{
    protected $fillable = ['description', 'purchased_on', 'amount_cents', 'installments'];

    protected function casts(): array
    {
        return ['purchased_on' => 'date'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(CreditCard::class, 'credit_card_id');
    }

    public function installmentItems(): HasMany
    {
        return $this->hasMany(CreditCardInstallment::class);
    }
}
