<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public function rememberToolResult(string $tool, array $arguments, array $result): void
    {
        if (isset($result['error'])) {
            return;
        }

        $context = $this->context ?? [];
        if ($tool === 'search_participants' && isset($arguments['eventId'], $arguments['attended'])) {
            $context['audience'] = [
                'eventId' => (int) $arguments['eventId'],
                'attended' => (bool) $arguments['attended'],
            ];
            if (isset($arguments['reviewed'])) {
                $context['audience']['reviewed'] = (bool) $arguments['reviewed'];
            }
        }
        if (isset($result['campaign_id'])) {
            $context['campaignId'] = $result['campaign_id'];
        }

        $this->context = $context;
    }

    public static function forAdmin(User $admin): Builder
    {
        return static::query()->where('user_id', $admin->id)->where('brand_id', $admin->brand_id);
    }

    public function turns(): HasMany
    {
        return $this->hasMany(ChatTurn::class)->orderBy('id');
    }
}
