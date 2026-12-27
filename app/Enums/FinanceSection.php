<?php

namespace App\Enums;

enum FinanceSection: string
{
    case Dashboard = 'dashboard';
    case FixedIncome = 'fixed-income';
    case FixedExpenses = 'fixed-expenses';
    case InstallmentExpenses = 'installment-expenses';
    case Investments = 'investments';
    case Entries = 'entries';
    case CreditCards = 'credit-cards';

    public function label(): string
    {
        return match ($this) {
            self::Dashboard => 'Dashboard',
            self::FixedIncome => 'Receitas fixas',
            self::FixedExpenses => 'Gastos fixos',
            self::InstallmentExpenses => 'Despesas parceladas',
            self::Investments => 'Investimentos',
            self::Entries => 'Lançamentos do mês',
            self::CreditCards => 'Cartões de crédito',
        };
    }

    public function routeName(): string
    {
        return $this === self::Dashboard ? 'finance.index' : 'finance.'.$this->value;
    }

    public function path(): string
    {
        return match ($this) {
            self::Dashboard => '/financeiro',
            self::FixedIncome => '/financeiro/receitas-fixas',
            self::FixedExpenses => '/financeiro/gastos-fixos',
            self::InstallmentExpenses => '/financeiro/despesas-parceladas',
            self::Investments => '/financeiro/investimentos',
            self::Entries => '/financeiro/lancamentos',
            self::CreditCards => '/financeiro/cartoes',
        };
    }
}
