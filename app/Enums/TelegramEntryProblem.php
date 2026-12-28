<?php

namespace App\Enums;

enum TelegramEntryProblem: string
{
    case MissingAmount = 'missing_amount';
    case InvalidAmount = 'invalid_amount';
    case ManyAmounts = 'many_amounts';
    case InvalidDate = 'invalid_date';
    case ManyDates = 'many_dates';
}
