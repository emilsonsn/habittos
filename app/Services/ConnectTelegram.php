<?php

namespace App\Services;

use App\Models\TelegramLink;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ConnectTelegram
{
    public const EXPIRATION_MINUTES = 10;

    /** Link de uso único. Só o hash do código é guardado. */
    public function url(User $user, Workspace $workspace): string
    {
        $code = Str::random(40);
        Cache::put($this->key($code), ['user_id' => $user->id, 'workspace_id' => $workspace->id], now()->addMinutes(self::EXPIRATION_MINUTES));

        return 'https://t.me/'.config('services.telegram.username').'?start='.$code;
    }

    public function connect(string $code, int $chatId): ?TelegramLink
    {
        $data = Cache::pull($this->key($code));
        $user = $data ? User::find($data['user_id']) : null;
        if (! $user) {
            return null;
        }
        // Cada conversa pertence a uma conta e cada conta usa uma conversa; a conexão nova substitui as anteriores.
        TelegramLink::where('chat_id', $chatId)->where('user_id', '!=', $user->id)->delete();

        return TelegramLink::updateOrCreate(['user_id' => $user->id], [
            'chat_id' => $chatId, 'workspace_id' => $user->workspaces()->find($data['workspace_id'])?->id, 'draft' => null,
        ]);
    }

    private function key(string $code): string
    {
        return 'telegram-connection:'.hash('sha256', $code);
    }
}
