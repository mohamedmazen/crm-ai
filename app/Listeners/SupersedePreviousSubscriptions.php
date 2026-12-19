<?php

namespace App\Listeners;

use App\Events\SubscriptionStarted;
use App\Models\ClientSubscription;
use App\Models\Subscription;

/**
 * Ensures a newly activated self-serve subscription cleanly replaces any prior
 * admin-assigned ClientSubscription (such as an active 60-day Unlimited plan)
 * or older Subscription/trial for the same client/user.
 *
 * Without this, Client::effectivePlan() gives ClientSubscription precedence,
 * leaving a customer stuck on their old admin-assigned plan even after paying
 * for an upgrade via Checkout.
 */
class SupersedePreviousSubscriptions
{
    public function handle(SubscriptionStarted $event): void
    {
        $subscription = $event->subscription;
        $user = $event->user;

        // Only supersede when a real active subscription starts (not an auto-trial).
        if ($subscription->gateway === 'trial' || $subscription->status !== 'active') {
            return;
        }

        if ($user->client_id) {
            ClientSubscription::query()
                ->where('client_id', $user->client_id)
                ->where('status', ClientSubscription::STATUS_ACTIVE)
                ->update([
                    'status' => ClientSubscription::STATUS_CANCELLED,
                    'ends_at' => now(),
                ]);

            $clientUserIds = $user->client?->users()->pluck('id') ?? collect([$user->id]);

            Subscription::query()
                ->whereIn('user_id', $clientUserIds)
                ->where('id', '!=', $subscription->id)
                ->whereIn('status', ['active', 'trialing'])
                ->update([
                    'status' => 'canceled',
                    'ends_at' => now(),
                ]);

            return;
        }

        Subscription::query()
            ->where('user_id', $user->id)
            ->where('id', '!=', $subscription->id)
            ->whereIn('status', ['active', 'trialing'])
            ->update([
                'status' => 'canceled',
                'ends_at' => now(),
            ]);
    }
}
