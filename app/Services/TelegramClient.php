<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramClient
{
    public static function configured(): bool
    {
        return filled(config('services.telegram.token')) && filled(config('services.telegram.username'));
    }

    public function call(string $method, array $parameters = [], int $timeout = 10): mixed
    {
        try {
            $response = Http::timeout($timeout)->asJson()
                ->post('https://api.telegram.org/bot'.config('services.telegram.token').'/'.$method, $parameters);
        } catch (ConnectionException) {
            // A mensagem original traz a URL com o token do bot e não pode chegar aos logs.
            throw new RuntimeException("Sem resposta do Telegram em {$method}.");
        }
        if ($response->json('ok') === true) {
            return $response->json('result');
        }
        $description = (string) $response->json('description');
        // Tocar duas vezes no mesmo botão gera uma edição idêntica, que o Telegram recusa.
        if (str_contains($description, 'message is not modified')) {
            return null;
        }

        throw new RuntimeException("O Telegram recusou {$method}: {$response->status()} {$description}");
    }
}
