<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Entry extends Model
{
    protected $fillable = ['category_id', 'description', 'type', 'amount_cents', 'date', 'paid', 'is_fixed', 'is_installment', 'counts_toward_weekly_spending', 'notes'];

    protected function casts(): array
    {
        return ['date' => 'date', 'paid' => 'boolean', 'is_fixed' => 'boolean', 'is_installment' => 'boolean', 'counts_toward_weekly_spending' => 'boolean', 'amount_cents' => 'integer'];
    }

    public function creditCardPayment(): HasOne
    {
        return $this->hasOne(CreditCardInvoice::class, 'entry_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
