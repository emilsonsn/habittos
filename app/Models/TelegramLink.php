<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramLink extends Model
{
    protected $fillable = ['user_id', 'workspace_id', 'chat_id', 'draft'];

    protected function casts(): array
    {
        return ['chat_id' => 'integer', 'draft' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** O ambiente de destino, somente enquanto a pessoa ainda participa dele. */
    public function destination(): ?Workspace
    {
        return $this->workspace_id ? $this->user->workspaces()->find($this->workspace_id) : null;
    }
}
