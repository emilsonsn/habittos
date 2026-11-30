<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalComment extends Model
{
    protected $fillable = ['body'];

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
