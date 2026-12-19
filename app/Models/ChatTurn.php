<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ChatTurn extends Model
{
    protected $fillable = ['question', 'reply'];

    public static function forAdmin(User $admin): Builder
    {
        return static::query()->where('user_id', $admin->id)->where('brand_id', $admin->brand_id);
    }
}
