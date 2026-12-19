<?php

namespace App\Agent;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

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

    public function createCampaignDraft(
        User $admin,
        string $name,
        string $subject,
        string $message,
        array $participantIds,
    ): array {
        Validator::make(compact('name', 'subject', 'message', 'participantIds'), [
            'name' => ['required', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string'],
            'participantIds' => ['required', 'array', 'list', 'min:1'],
            'participantIds.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])->validate();

        return DB::transaction(function () use ($admin, $name, $subject, $message, $participantIds) {
            $brand = $admin->brand;
            $ids = $brand->participants()->whereKey($participantIds)->pluck('id');

            if ($ids->count() !== count($participantIds)) {
                throw ValidationException::withMessages([
                    'participantIds' => 'One or more recipients are unavailable for this brand.',
                ]);
            }

            $campaign = $brand->campaigns()->create(compact('name', 'subject', 'message'));

            foreach ($ids as $id) {
                $campaign->recipients()->create(['participant_id' => $id]);
            }

            return [
                'campaign_id' => $campaign->id,
                'status' => $campaign->refresh()->status,
                'recipient_count' => $ids->count(),
            ];
        });
    }
    public function sendCampaign(User $admin, int $campaignId): array
    {
        $campaign = $admin->brand->campaigns()->findOrFail($campaignId);

        if ($campaign->status !== 'approved') {
            throw ValidationException::withMessages([
                'campaign' => 'Only an approved campaign can be sent.',
            ]);
        }

        SendCampaign::dispatch($campaign->id, $campaign->brand_id);

        return ['campaign_id' => $campaign->id, 'queued' => true];
    }

}