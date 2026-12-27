<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreditCardInstallment extends Model
{
    protected $fillable = ['invoice_month', 'number', 'amount_cents'];
}
