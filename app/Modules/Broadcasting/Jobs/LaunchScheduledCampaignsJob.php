<?php

namespace App\Modules\Broadcasting\Jobs;

use App\Models\Workspace;
use App\Modules\Broadcasting\Models\Campaign;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class LaunchScheduledCampaignsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        Campaign::where('status', 'queued')
            ->whereNotNull('schedule_at')
            ->where('schedule_at', '<=', now())
            ->get()
            ->each(function (Campaign $c): void {
                if (Workspace::isSubscriptionExpired((int) $c->workspace_id)) {
                    return;
                }

                LaunchCampaignJob::dispatch($c->id)->onQueue('broadcast');
            });
    }
}
