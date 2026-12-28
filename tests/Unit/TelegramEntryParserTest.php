<?php

namespace Tests\Unit;

use App\Enums\EntryType;
use App\Enums\TelegramEntryProblem;
use App\Services\TelegramEntryParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TelegramEntryParserTest extends TestCase
{
    private function parse(string $text)
    {
        return (new TelegramEntryParser)->parse($text, CarbonImmutable::parse('2026-12-27 22:00', 'America/Fortaleza'));
    }

    public static function messages(): array
    {
        return [
            ['45,90 almoço', EntryType::Expense, '45.90', 'Almoço', '2026-12-27', true, null],
            ['mercado 230 ontem', EntryType::Expense, '230', 'Mercado', '2026-12-26', true, null],
            ['80 farmácia #saúde', EntryType::Expense, '80', 'Farmácia', '2026-12-27', true, 'saúde'],
            ['+3500 salário', EntryType::Income, '3500', 'Salário', '2026-12-27', true, null],
            ['salário + 3.500,00', EntryType::Income, '3500.00', 'Salário', '2026-12-27', true, null],
            ['inv 200 reserva', EntryType::Investment, '200', 'Reserva', '2026-12-27', true, null],
            ['inv -200 resgate', EntryType::Investment, '-200', 'Resgate', '2026-12-27', true, null],
            ['-20 lanche', EntryType::Expense, '20', 'Lanche', '2026-12-27', true, null],
            ['150 luz 10/01 pendente', EntryType::Expense, '150', 'Luz', '2027-01-10', false, null],
            ['luz 150 10/12', EntryType::Expense, '150', 'Luz', '2026-12-10', true, null],
            ['luz 150 05/03/26', EntryType::Expense, '150', 'Luz', '2026-03-05', true, null],
            ['Paguei R$ 1.234,56 de aluguel, anteontem.', EntryType::Expense, '1234.56', 'Aluguel', '2026-12-25', true, null],
            ['recebi 45.9 reais do João', EntryType::Income, '45.9', 'João', '2026-12-27', true, null],
            ['2 pizzas R$80', EntryType::Expense, '80', '2 pizzas', '2026-12-27', true, null],
            ['80 #saúde', EntryType::Expense, '80', '', '2026-12-27', true, 'saúde'],
            ['12 milho verde', EntryType::Expense, '12', 'Milho verde', '2026-12-27', true, null],
        ];
    }

    #[DataProvider('messages')]
    public function test_reads_messages(string $text, EntryType $type, string $amount, string $description, string $date, bool $paid, ?string $category): void
    {
        $entry = $this->parse($text);

        $this->assertNull($entry->problem);
        $this->assertSame([$type, $amount, $description, $date, $paid, $category], [$entry->type, $entry->amount, $entry->description, $entry->date, $entry->paid, $entry->category]);
        $this->assertFalse($entry->looksLikeCreditCard);
    }

    public static function unclearMessages(): array
    {
        return [
            ['almoço', TelegramEntryProblem::MissingAmount],
            ['', TelegramEntryProblem::MissingAmount],
            ['3,5k carro', TelegramEntryProblem::MissingAmount],
            ['2 pizzas 80', TelegramEntryProblem::ManyAmounts],
            ['10,50 café 20,00 pão', TelegramEntryProblem::ManyAmounts],
            ['2 mil carro', TelegramEntryProblem::InvalidAmount],
            ['1,234.56 carro', TelegramEntryProblem::InvalidAmount],
            ['45,905 carro', TelegramEntryProblem::InvalidAmount],
            ['50 luz 31/02', TelegramEntryProblem::InvalidDate],
            ['50 luz ontem 10/12', TelegramEntryProblem::ManyDates],
        ];
    }

    #[DataProvider('unclearMessages')]
    public function test_refuses_to_guess(string $text, TelegramEntryProblem $problem): void
    {
        $this->assertSame($problem, $this->parse($text)->problem);
    }

    public function test_recognizes_card_purchases_only_among_expenses(): void
    {
        foreach (['tênis 300 3x', 'tênis 300 em 3 vezes', '50 uber no crédito', '50 uber no cartão', 'tv 900 parcelada'] as $text) {
            $this->assertTrue($this->parse($text)->looksLikeCreditCard, $text);
        }
        foreach (['20 crédito celular', '+300 venda 3x', '30 xarope'] as $text) {
            $this->assertFalse($this->parse($text)->looksLikeCreditCard, $text);
        }
    }

    public function test_reads_a_message_that_is_only_a_date(): void
    {
        $today = CarbonImmutable::parse('2026-12-27');
        $parser = new TelegramEntryParser;

        $this->assertSame('2027-01-10', $parser->onlyDate('10/01', $today));
        $this->assertSame('2026-12-26', $parser->onlyDate('Ontem', $today));
        $this->assertNull($parser->onlyDate('31/02', $today));
        $this->assertNull($parser->onlyDate('50 luz 10/01', $today));
    }
}
