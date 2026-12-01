<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\OneSignalChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * One summary notification for a bulk lead distribution.
 *
 * Bulk conversion can assign hundreds of leads in a single action; the
 * per-lead {@see LeadAssignedNotification} would drown the assignee, so the
 * contacts conversion sends this single "N leads assigned to you" instead.
 */
class BulkLeadsAssignedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $count,
        public readonly ?User $assignedBy = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast', OneSignalChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'leads_assigned',
            'title' => __('Leads assigned to you'),
            'message' => trans_choice(
                ':count lead was assigned to you by :by|:count leads were assigned to you by :by',
                $this->count,
                ['by' => $this->assignedBy?->name ?? __('Someone')],
            ),
            'count' => $this->count,
            'assigned_by' => $this->assignedBy?->name,
            'url' => route('client.leads.pipeline.index'),
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function toOneSignal(object $notifiable): array
    {
        return [
            'title' => __('Leads assigned to you'),
            'body' => __(':count leads were assigned to you by :by', [
                'count' => $this->count,
                'by' => $this->assignedBy?->name ?? __('Someone'),
            ]),
            'url' => route('client.leads.pipeline.index'),
        ];
    }
}
