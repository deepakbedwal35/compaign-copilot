<?php

namespace App\Agent;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CampaignTools
{
    public function searchParticipants(
        User $admin,
        int $eventId,
        bool $attended,
        bool $reviewed,
    ): array {
        $brand = $admin->brand;
        $event = $brand->events()->findOrFail($eventId);

        return $brand->participants()
            ->whereHas('attendances', function (Builder $query) use ($event, $attended, $reviewed) {
                $query->where('event_id', $event->id)
                    ->where('attended', $attended);

                if ($reviewed) {
                    $query->whereNotNull('reviewed_at');
                } else {
                    $query->whereNull('reviewed_at');
                }
            })
            ->orderBy('id')
            ->get(['id', 'name'])
            ->toArray();
    }
}