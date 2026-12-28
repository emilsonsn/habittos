<?php

namespace App\Services;

use App\Enums\EntryType;
use App\Enums\TelegramEntryProblem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Transforma o texto da mensagem em dados do lançamento, sem acessar banco ou rede. */
class TelegramEntryParser
{
    private const TYPE_WORDS = [
        'inv' => EntryType::Investment,
        'investi' => EntryType::Investment,
        'investimento' => EntryType::Investment,
        'recebi' => EntryType::Income,
        'receita' => EntryType::Income,
        'gastei' => EntryType::Expense,
        'paguei' => EntryType::Expense,
        'despesa' => EntryType::Expense,
    ];

    private const RELATIVE_DAYS = ['hoje' => 0, 'ontem' => 1, 'anteontem' => 2];

    private const CONNECTORS = ['de', 'do', 'da', 'dos', 'das', 'no', 'na', 'nos', 'nas', 'com', 'em'];

    public function parse(string $text, CarbonImmutable $today): TelegramEntry
    {
        $card = preg_match('/(?<![\p{L}\d])(\d{1,3}\s?x|parcelad[oa]s?|em \d{1,3} vezes|(no|cart[aã]o de) cr[eé]dito|no cart[aã]o)(?![\p{L}\d])/iu', $text) === 1;
        $problem = null;

        // "R$ 45,90", "+ 3500" e "45 reais" viram uma única palavra; "2 mil" é recusado para não virar R$ 2,00.
        $text = preg_replace('/([+-])\s+(?=(R\$\s*)?\d)/iu', '$1', $text);
        $text = preg_replace('/R\$\s*([+-]?)\s*(?=\d)/iu', '$1R\$', $text);
        $text = preg_replace('/(?<=\d)\s+(reais|real)(?!\p{L})/iu', '', $text);
        if (preg_match('/\d\s*mil(?!\p{L})/iu', $text)) {
            $problem = TelegramEntryProblem::InvalidAmount;
        }

        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $type = self::TYPE_WORDS[$this->plain($words[0] ?? '')] ?? null;
        if ($type) {
            array_shift($words);
        }

        $amounts = [];
        $dates = [];
        $category = null;
        $paid = true;
        $rest = [];
        foreach ($words as $word) {
            $clean = trim($word, ',;:.!?()');
            $plain = $this->plain($clean);
            if ($category === null && preg_match('/^#(?=.*[\p{L}\d])[\p{L}\d_-]+$/u', $clean)) {
                $category = Str::substr($clean, 1);
            } elseif ($plain === 'pendente') {
                $paid = false;
            } elseif (isset(self::RELATIVE_DAYS[$plain])) {
                $dates[] = $today->subDays(self::RELATIVE_DAYS[$plain])->toDateString();
            } elseif (preg_match('#^\d{1,2}/\d{1,2}(/(\d{4}|\d{2}))?$#', $clean)) {
                $dates[] = $this->date($clean, $today);
            } elseif (preg_match('/^([+-]?)(R\$)?([\d.,]+)$/iu', $clean, $match)) {
                $amounts[] = [
                    'value' => $this->decimal($match[3]),
                    'sign' => $match[1],
                    'explicit' => $match[1] !== '' || $match[2] !== '' || str_contains($match[3], ','),
                    'word' => $word,
                ];
                // Guarda a posição: um número que não for o valor volta para a descrição.
                $rest[] = array_key_last($amounts);
            } else {
                $rest[] = $word;
            }
        }

        $chosen = $this->chooseAmount($amounts);
        $sign = $chosen === null ? '' : $amounts[$chosen]['sign'];
        $amount = $chosen === null ? null : $amounts[$chosen]['value'];
        $type ??= $sign === '+' ? EntryType::Income : EntryType::Expense;
        if ($amount !== null && $sign === '-' && $type === EntryType::Investment) {
            $amount = '-'.$amount;
        }

        $problem ??= match (true) {
            in_array(null, $dates, true) => TelegramEntryProblem::InvalidDate,
            count($dates) > 1 => TelegramEntryProblem::ManyDates,
            $amounts === [] => TelegramEntryProblem::MissingAmount,
            $chosen === null => TelegramEntryProblem::ManyAmounts,
            $amount === null => TelegramEntryProblem::InvalidAmount,
            default => null,
        };

        $description = collect($rest)
            ->reject(fn ($word) => $word === $chosen && $chosen !== null)
            ->map(fn ($word) => is_int($word) ? $amounts[$word]['word'] : $word)
            ->values()->all();

        return new TelegramEntry(
            type: $type,
            description: $this->description($description),
            amount: $amount,
            date: $dates[0] ?? $today->toDateString(),
            paid: $paid,
            category: $category,
            looksLikeCreditCard: $card && $type === EntryType::Expense,
            problem: $problem,
        );
    }

    /** Lê uma mensagem que contém somente uma data; qualquer outro texto retorna null. */
    public function onlyDate(string $text, CarbonImmutable $today): ?string
    {
        $text = trim($text);
        $plain = $this->plain($text);
        if (isset(self::RELATIVE_DAYS[$plain])) {
            return $today->subDays(self::RELATIVE_DAYS[$plain])->toDateString();
        }

        return preg_match('#^\d{1,2}/\d{1,2}(/(\d{4}|\d{2}))?$#', $text) ? $this->date($text, $today) : null;
    }

    private function plain(string $word): string
    {
        return Str::lower(Str::ascii(trim($word, ',;:.!?()')));
    }

    /** Com vários números, vale o único escrito como dinheiro (R$, sinal ou vírgula). */
    private function chooseAmount(array $amounts): ?int
    {
        if (count($amounts) === 1) {
            return 0;
        }
        $explicit = array_keys(array_filter($amounts, fn ($amount) => $amount['explicit']));

        return count($explicit) === 1 ? $explicit[0] : null;
    }

    private function decimal(string $number): ?string
    {
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $number) || preg_match('/^\d+(,\d{1,2})?$/', $number)) {
            return str_replace(['.', ','], ['', '.'], $number);
        }

        return preg_match('/^\d+\.\d{1,2}$/', $number) ? $number : null;
    }

    /** Sem o ano, escolhe o mais próximo de hoje: em dezembro, 10/01 é do ano seguinte. */
    private function date(string $value, CarbonImmutable $today): ?string
    {
        [$day, $month, $year] = array_pad(array_map('intval', explode('/', $value)), 3, null);
        $years = $year !== null ? [$year < 100 ? 2000 + $year : $year] : [$today->year - 1, $today->year, $today->year + 1];

        return collect($years)
            ->filter(fn ($year) => checkdate($month, $day, $year))
            ->map(fn ($year) => CarbonImmutable::create($year, $month, $day, 0, 0, 0, $today->timezone))
            ->sortBy(fn ($date) => abs($date->diffInDays($today->startOfDay())))
            ->first()?->toDateString();
    }

    private function description(array $words): string
    {
        while ($words !== [] && in_array($this->plain($words[0]), [...self::CONNECTORS, ''], true)) {
            array_shift($words);
        }
        while ($words !== [] && in_array($this->plain(end($words)), [...self::CONNECTORS, ''], true)) {
            array_pop($words);
        }

        return Str::ucfirst(trim(implode(' ', $words), " \t,;:.-"));
    }
}
