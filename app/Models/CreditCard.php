<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditCard extends Model
{
    public const COLORS = [
        '#820ad1' => 'Roxo · Nubank',
        '#ff7a00' => 'Laranja · Inter',
        '#ec7000' => 'Laranja · Itaú',
        '#cc092f' => 'Vermelho · Bradesco',
        '#f3c600' => 'Amarelo · Banco do Brasil',
        '#d61822' => 'Vermelho · Santander',
        '#1268ad' => 'Azul · CAIXA',
        '#59a328' => 'Verde · Sicredi',
        '#006b5b' => 'Verde · Sicoob',
        '#252525' => 'Preto · C6 Bank e XP',
        '#087daf' => 'Azul · Porto Bank',
        '#188751' => 'Verde · PicPay',
        '#ffe600' => 'Amarelo · Mercado Pago',
        '#5b57aa' => 'Lavanda',
        '#315f9a' => 'Azul',
        '#087b74' => 'Verde',
        '#a44c62' => 'Rosa',
        '#a56831' => 'Terracota',
        '#354052' => 'Grafite',
    ];

    public const NETWORKS = [
        'visa' => 'Visa',
        'mastercard' => 'Mastercard',
        'elo' => 'Elo',
        'amex' => 'American Express',
        'hipercard' => 'Hipercard',
    ];

    public const LIGHT_COLORS = ['#ff7a00', '#ec7000', '#f3c600', '#ffe600', '#59a328'];

    protected $fillable = ['name', 'limit_cents', 'closing_day', 'due_day', 'color', 'network'];

    protected function casts(): array
    {
        return ['limit_cents' => 'integer', 'closing_day' => 'integer', 'due_day' => 'integer'];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(CreditCardPurchase::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(CreditCardInvoice::class);
    }
}
