<?php

namespace App\Services;

use App\Enums\EntryType;
use App\Enums\TelegramEntryProblem;

/** Resultado da leitura de uma mensagem. O valor é decimal com ponto, como nos formulários. */
readonly class TelegramEntry
{
    public function __construct(
        public EntryType $type,
        public string $description,
        public ?string $amount,
        public string $date,
        public bool $paid,
        public ?string $category,
        public bool $looksLikeCreditCard,
        public ?TelegramEntryProblem $problem,
    ) {}
}
