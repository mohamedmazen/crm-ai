<?php

namespace App\Http\Middleware;

use App\Modules\Broadcasting\Models\UsageMeter;
use App\Services\PlanUsage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to enforce plan-based feature limits.
 *
 * Usage in routes:
 *   Route::post('/...')->middleware('limit:campaigns_per_month,campaigns');
 *
 * Parameters:
 *   $limitKey  – key in Plan.limits JSON (e.g. 'campaigns_per_month')
 *   $countKey  – usage_meters meter_key (e.g. 'campaigns')
 *
 * The `users` key is special-cased: it counts real team seats (users plus
 * pending invitations) instead of a monthly usage meter.
 *
 * The middleware checks whether the workspace has reached its plan limit for the
 * given meter. If so, it aborts with HTTP 402 or redirects back with an error.
 */
class EnforceLimit
{
    public function handle(Request $request, Closure $next, string $limitKey, string $countKey = ''): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($user->hasExpiredSubscription()) {
            $message = __('Your subscription has expired. Please renew or upgrade your plan to continue.');

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'error' => $message,
                    'subscription_expired' => true,
                    'upgrade_required' => true,
                    'key' => $limitKey,
                ], 402);
            }

            return redirect()->route('client.subscription.expired');
        }

        $plan = $user->effectivePlan();
        $limit = $plan?->limitValue($limitKey);

        // null = unlimited (or the plan does not define this limit at all)
        if ($limit === null) {
            return $next($request);
        }

        $limit = (int) $limit;

        if ($limitKey === 'users') {
            if (! $user->client) {
                return $next($request);
            }

            $usage = $user->client->seatUsage();
        } else {
            $workspaceId = (int) ($user->current_workspace_id ?? $user->workspace_id);

            if (! $workspaceId) {
                return $next($request);
            }

            $meterKey = $countKey ?: $limitKey;
            $usage = $this->countCurrent($workspaceId, $meterKey);
        }

        if ($usage >= $limit) {
            $limitLabel = $limitKey === 'users' ? 'team seats' : str_replace('_', ' ', $limitKey);
            $isOver = $usage > $limit;
            $overBy = max(0, $usage - $limit);

            // A workspace can be over the cap after moving to a smaller plan.
            // Nothing is deleted: existing data stays fully usable, only new
            // creations are refused. Say so explicitly instead of reporting a
            // nonsensical 120000/50000 "reached" state.
            $message = $isOver
                ? "Your workspace is over its {$limitLabel} limit ({$usage}/{$limit}, {$overBy} over). Existing data stays usable, but you cannot add more until you are under the limit or upgrade."
                : "You've reached your {$limitLabel} limit ({$usage}/{$limit}).";

            if ($request->expectsJson()) {
                return response()->json([
                    'error' => $message,
                    'upgrade_required' => true,
                    'limit' => $limit,
                    'current' => $usage,
                    'over_by' => $overBy,
                    'is_over' => $isOver,
                    'key' => $limitKey,
                ], 402);
            }

            return redirect('/billing')->with('upgrade_required', true)
                ->with('upgrade_reason', $message);
        }

        return $next($request);
    }

    /**
     * Count-based limits (rows that exist right now) versus monthly meters
     * (events that accumulate per period). Keys not listed here fall back to
     * UsageMeter, which is what WhatsApp messages, campaigns and AI tokens use.
     */
    private function countCurrent(int $workspaceId, string $meterKey): int
    {
        return PlanUsage::countedRows($workspaceId, $meterKey)
            ?? UsageMeter::current($workspaceId, $meterKey);
    }
}
