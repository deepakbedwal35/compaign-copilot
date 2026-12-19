<?php

namespace App\Jobs;

use App\Models\Campaign;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SendCampaign implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $campaignId, public int $brandId) {}

    public function failed(\Throwable $exception): void
    {
        Campaign::whereKey($this->campaignId)->where('brand_id', $this->brandId)
            ->where('status', 'approved')->update(['queued_at' => null]);
    }

    public function handle(): void
    {
        DB::transaction(function () {
            $claimed = Campaign::query()
                ->whereKey($this->campaignId)
                ->where('brand_id', $this->brandId)
                ->where('status', 'approved')
                ->update(['status' => 'sent']);

            if ($claimed === 0) {
                return;
            }

            DB::table('campaign_recipients')
                ->where('campaign_id', $this->campaignId)
                ->whereNull('sent_at')
                ->update(['sent_at' => now(), 'updated_at' => now()]);
        });
    }
}
