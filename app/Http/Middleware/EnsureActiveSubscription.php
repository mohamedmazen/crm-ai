<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks client services (web app, modules, reports, and REST/mobile APIs)
 * immediately once the client's subscription (such as a 60-day Unlimited plan
 * or trial) has expired with no active replacement plan.
 *
 * Billing, pricing, checkout, subscription, support, and logout routes stay
 * reachable so the client can renew or sign out without hitting a redirect loop.
 */
class EnsureActiveSubscription
{
    /**
     * Route name patterns that stay accessible even after subscription expiry.
     *
     * @var list<string>
     */
    private const ALLOWED_ROUTES = [
        'client.subscription.*',
        'client.billing.*',
        'client.pricing',
        'client.checkout.*',
        'client.coupon.check',
        'client.support.*',
        'client.notifications.*',
        'logout',
        'admin.impersonation.stop',
        'theme.update',
        'locale.update',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasExpiredSubscription()) {
            return $next($request);
        }

        foreach (self::ALLOWED_ROUTES as $pattern) {
            if ($request->routeIs($pattern)) {
                return $next($request);
            }
        }

        // Allow API clients to inspect their subscription status even when expired.
        if ($request->is('api/v1/subscription')) {
            return $next($request);
        }

        $message = __('Your subscription has expired. Please renew or upgrade your plan to continue using the platform.');

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'error' => $message,
                'subscription_expired' => true,
                'upgrade_required' => true,
            ], 402);
        }

        return redirect()->route('client.subscription.expired');
    }
}
