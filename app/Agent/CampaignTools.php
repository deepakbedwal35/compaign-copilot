<?php

namespace App\Agent;

use App\Jobs\SendCampaign;
use App\Models\ToolCall;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CampaignTools
{
    public function searchParticipants(
        User $admin,
        int $eventId,
        bool $attended,
        ?bool $reviewed = null,
    ): array {
        $brand = $admin->brand;
        $event = $brand->events()->findOrFail($eventId);

        return $brand->participants()
            ->whereHas('attendances', function (Builder $query) use ($event, $attended, $reviewed) {
                $query->where('event_id', $event->id)
                    ->where('attended', $attended);

                if ($reviewed === true) {
                    $query->whereNotNull('reviewed_at');
                } elseif ($reviewed === false) {
                    $query->whereNull('reviewed_at');
                }
            })
            ->orderBy('id')
            ->get(['id'])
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
        return DB::transaction(function () use ($admin, $campaignId) {
            $campaign = $admin->brand->campaigns()->findOrFail($campaignId);
            $claimed = $admin->brand->campaigns()->whereKey($campaignId)
                ->where('status', 'approved')->whereNull('queued_at')
                ->update(['queued_at' => now()]);

            if (! $claimed) {
                throw ValidationException::withMessages([
                    'campaign' => 'Choose an approved campaign that is not already queued.',
                ]);
            }

            SendCampaign::dispatch($campaign->id, $campaign->brand_id);

            return ['campaign_id' => $campaign->id, 'queued' => true];
        });
    }

    public function getCampaignStats(User $admin, ?int $campaignId = null): array
    {
        $query = $admin->brand->campaigns()
            ->withCount('recipients')
            ->withCount([
                'recipients as delivered_count' => fn (Builder $query) => $query->whereNotNull('sent_at'),
            ]);

        $campaign = $campaignId === null
            ? $query->latest('created_at')->latest('id')->first()
            : $query->find($campaignId);

        if ($campaign === null) {
            return ['found' => false];
        }

        return [
            'found' => true,
            'campaign_id' => $campaign->id,
            'name' => $campaign->name,
            'status' => $campaign->status,
            'recipients' => $campaign->recipients_count,
            'delivered' => $campaign->delivered_count,
        ];
    }

    public function run(User $admin, string $tool, array $arguments = []): array
    {
        try {
            $result = match ($tool) {
                'search_participants' => $this->searchParticipants($admin, ...$arguments),
                'create_campaign_draft' => $this->createCampaignDraft($admin, ...$arguments),
                'get_campaign_stats' => $this->getCampaignStats($admin, ...$arguments),
                'send_campaign' => $this->sendCampaign($admin, ...$arguments),
                'list_events' => $this->listEvents($admin),
                default => ['error' => 'Unknown tool.'],
            };
        } catch (ValidationException $e) {
            $result = ['error' => 'Validation failed.', 'details' => $e->errors()];
        } catch (ModelNotFoundException) {
            $result = ['error' => 'Record unavailable for this brand.'];
        } catch (\Throwable $e) {
            report($e);
            $result = ['error' => 'Tool call failed.'];
        }

        $log = new ToolCall;
        $log->user_id = $admin->id;
        $log->brand_id = $admin->brand_id;
        $log->tool = $tool;
        $log->arguments = $arguments;
        $log->result = $result;
        $log->save();

        return $result;
    }

    public function listEvents(User $admin): array
    {
        return $admin->brand->events()
            ->orderByDesc('date')
            ->orderBy('id')
            ->get(['id', 'title', 'date'])
            ->toArray();
    }
}
