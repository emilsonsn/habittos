<?php

namespace App\Console\Commands;

use App\Services\HandleTelegramUpdate;
use App\Services\TelegramClient;
use Illuminate\Console\Command;
use RuntimeException;

class TelegramPoll extends Command
{
    protected $signature = 'telegram:poll';

    protected $description = 'Busca mensagens do bot continuamente, para desenvolver sem um endereço público';

    public function handle(TelegramClient $client): int
    {
        if (! TelegramClient::configured()) {
            $this->error('Configure TELEGRAM_BOT_TOKEN e TELEGRAM_BOT_USERNAME.');

            return self::FAILURE;
        }
        $this->info('Aguardando mensagens. Use Ctrl+C para encerrar.');
        $offset = 0;
        while (true) {
            try {
                $updates = $client->call('getUpdates', ['offset' => $offset, 'timeout' => 25, 'allowed_updates' => ['message', 'callback_query']], timeout: 35);
            } catch (RuntimeException $exception) {
                $this->warn($exception->getMessage());
                sleep(5);

                continue;
            }
            foreach ($updates as $update) {
                app(HandleTelegramUpdate::class)->handle($update);
                $offset = $update['update_id'] + 1;
            }
        }
    }
}
