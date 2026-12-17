<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = ['name', 'type'];

    protected function casts(): array
    {
        return [];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }
}
