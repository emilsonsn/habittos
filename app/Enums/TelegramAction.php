<?php

namespace App\Enums;

/** Ações dos botões do bot. O valor vai em callback_data, que o Telegram limita a 64 bytes. */
enum TelegramAction: string
{
    case Show = 'show';
    case ChooseCategory = 'cats';
    case SetCategory = 'cat';
    case ChooseDate = 'dates';
    case SetDate = 'date';
    case AskDate = 'askdate';
    case SetPaid = 'paid';
    case Delete = 'del';
    case Confirm = 'ok';
    case Cancel = 'no';
    case SetWorkspace = 'ws';

    public function button(string $label, int ...$arguments): array
    {
        return ['text' => $label, 'callback_data' => implode(':', [$this->value, ...$arguments])];
    }
}
