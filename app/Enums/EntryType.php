<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum EntryType: string
{
    use HasOptions;

    case Expense = 'expense';
    case Income = 'income';
    case Investment = 'investment';

    public function label(): string
    {
        return match ($this) {
            self::Expense => 'Despesa',
            self::Income => 'Receita',
            self::Investment => 'Investimento',
        };
    }

    /** Categorias criadas em todo ambiente novo. */
    public function defaultCategories(): array
    {
        return match ($this) {
            self::Expense => ['Moradia', 'Alimentação', 'Transporte', 'Saúde', 'Lazer', 'Família', 'Assinaturas', 'Outros'],
            self::Income => ['Salário', 'Renda extra', 'Reembolsos', 'Outros'],
            self::Investment => ['Reserva de emergência', 'Renda fixa', 'Renda variável', 'Previdência', 'Outros'],
        };
    }
}
