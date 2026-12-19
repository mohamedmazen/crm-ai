<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Client extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'status',
        'base_currency',
        'currency_symbol',
        'currency_position',
        'logo_path',
        'logo_disk',
        'primary_color',
        'tagline',
        'custom_domain',
        'subdomain',
        'support_email',
    ];

    public function logoUrl(): ?string
    {
        if (empty($this->logo_path)) {
            return null;
        }

        $disk = $this->logo_disk ?? 'public';

        return Storage::disk($disk)->url($this->logo_path);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function workspaces(): HasMany
    {
        return $this->hasMany(Workspace::class);
    }

    public function clientSubscriptions(): HasMany
    {
        return $this->hasMany(ClientSubscription::class);
    }

    public function activeSubscription(): HasOne
    {
        return $this->hasOne(ClientSubscription::class)
            ->where('status', ClientSubscription::STATUS_ACTIVE)
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->latestOfMany();
    }

    public function activePlan(): ?Plan
    {
        return $this->activeSubscription?->plan;
    }

    /**
     * The plan actually in effect for this client, mirroring
     * User::effectiveSubscription(): an admin-assigned ClientSubscription takes
     * precedence, otherwise fall back to the plan from any of the client's users'
     * active/trialing Subscriptions (e.g. a self-serve Stripe plan). The admin client
     * list must use this — not just activeSubscription — otherwise clients on a normal
     * user Subscription show as "No Plan" even though their dashboard shows the plan.
     */
    public function effectivePlan(): ?Plan
    {
        if ($this->activeSubscription?->plan) {
            return $this->activeSubscription->plan;
        }

        $sub = Subscription::whereIn('user_id', $this->users()->select('id'))
            ->whereIn('status', ['active', 'trialing'])
            ->with('plan')
            ->orderByDesc('id')
            ->first();

        return $sub?->plan;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Whether this client previously had a subscription (admin-assigned or
     * self-serve) that is no longer active/valid. Used to lock out services
     * immediately once a time-limited plan (such as the 60-day Unlimited plan)
     * or trial/paid subscription ends.
     */
    public function hasExpiredSubscription(): bool
    {
        if ($this->effectivePlan() !== null) {
            return false;
        }

        if ($this->clientSubscriptions()->exists()) {
            return true;
        }

        return Subscription::whereIn('user_id', $this->users()->select('id'))->exists();
    }

    /**
     * The most recently ended subscription (for display on the expired screen).
     */
    public function latestEndedSubscription(): ClientSubscription|Subscription|null
    {
        $clientSub = $this->clientSubscriptions()
            ->with('plan')
            ->orderByDesc('ends_at')
            ->orderByDesc('id')
            ->first();

        if ($clientSub) {
            return $clientSub;
        }

        return Subscription::whereIn('user_id', $this->users()->select('id'))
            ->with('plan')
            ->orderByDesc('ends_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Seats currently reserved: real users plus invitations that are still
     * pending. Counting invites stops a client from oversubscribing the plan
     * between sending an invite and the invitee accepting it.
     */
    public function seatUsage(): int
    {
        $pendingInvitations = Invitation::query()
            ->where('client_id', $this->id)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->count();

        return $this->users()->count() + $pendingInvitations;
    }

    /**
     * Whether another person can be added under the plan's `users` cap.
     * A null limit means unlimited. Pass $reservedSeats when the caller is
     * about to consume a reservation that seatUsage() already counted (for
     * example accepting a pending invitation).
     */
    public function hasAvailableSeat(int $reservedSeats = 0): bool
    {
        if ($this->hasExpiredSubscription()) {
            return false;
        }

        $limit = $this->effectivePlan()?->limitValue('users');

        return $limit === null || ($this->seatUsage() - $reservedSeats) < (int) $limit;
    }
}
