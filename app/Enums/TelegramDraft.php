<?php

namespace App\Enums;

/** O que o bot está esperando da próxima mensagem ou toque. */
enum TelegramDraft: string
{
    case Amount = 'amount';
    case Description = 'description';
    case Date = 'date';
    case Confirmation = 'confirmation';
}
