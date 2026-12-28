<?php

namespace App\Console\Commands;

use App\Services\TelegramClient;
use Illuminate\Console\Command;

class TelegramWebhook extends Command
{
    protected $signature = 'telegram:webhook {--remove : Remove o webhook do bot}';

    protected $description = 'Registra no Telegram o endereço deste servidor e os comandos do bot';

    public function handle(TelegramClient $client): int
    {
        if (! TelegramClient::configured()) {
            $this->error('Configure TELEGRAM_BOT_TOKEN e TELEGRAM_BOT_USERNAME.');

            return self::FAILURE;
        }
        if ($this->option('remove')) {
            $client->call('deleteWebhook');
            $this->info('Webhook removido.');

            return self::SUCCESS;
        }
        $url = route('telegram.webhook');
        if (! str_starts_with($url, 'https://')) {
            $this->error("O Telegram exige HTTPS. Ajuste APP_URL (endereço atual: {$url}).");

            return self::FAILURE;
        }
        $secret = (string) config('services.telegram.webhook_secret');
        if (! preg_match('/^[A-Za-z0-9_-]{16,256}$/', $secret)) {
            $this->error('Configure TELEGRAM_WEBHOOK_SECRET com 16 a 256 letras, números, _ ou -.');

            return self::FAILURE;
        }
        $client->call('setWebhook', ['url' => $url, 'secret_token' => $secret, 'allowed_updates' => ['message', 'callback_query']]);
        $client->call('setMyCommands', ['commands' => [
            ['command' => 'ultimos', 'description' => 'Ver os lançamentos recentes'],
            ['command' => 'ambiente', 'description' => 'Trocar o ambiente de destino'],
            ['command' => 'ajuda', 'description' => 'Ver exemplos'],
            ['command' => 'desconectar', 'description' => 'Remover a conexão com a conta'],
        ]]);
        $this->info("Webhook registrado em {$url}");

        return self::SUCCESS;
    }
}
