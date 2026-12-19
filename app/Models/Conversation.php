<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    public static function forAdmin(User $admin): Builder
    {
        return static::query()->where('user_id', $admin->id)->where('brand_id', $admin->brand_id);
    }

    public function turns(): HasMany
    {
        return $this->hasMany(ChatTurn::class)->orderBy('id');
    }
}
