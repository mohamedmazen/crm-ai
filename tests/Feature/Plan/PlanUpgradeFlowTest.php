<?php

namespace Tests\Feature\Plan;

use App\Events\PlanChanged;
use App\Events\SubscriptionStarted;
use App\Models\ClientSubscription;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\BillingGatewayRegistry;
use App\Services\Billing\PaymobGateway;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PlanUpgradeFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
    }

    public function test_paid_self_serve_upgrade_supersedes_active_admin_client_subscription(): void
    {
        ['user' => $user, 'client' => $client] = $this->createWorkspaceContext();
        $unlimited = Plan::where('slug', 'unlimited')->firstOrFail();
        $pro = Plan::where('slug', 'pro')->firstOrFail();

        $adminSub = ClientSubscription::create([
            'client_id' => $client->id,
            'plan_id' => $unlimited->id,
            'billing_cycle' => ClientSubscription::BILLING_MONTHLY,
            'starts_at' => now(),
            'ends_at' => now()->addDays(60),
            'status' => ClientSubscription::STATUS_ACTIVE,
        ]);

        $this->assertSame('unlimited', $user->fresh()->effectivePlan()?->slug);

        // Simulate gateway webhook completing paid Pro checkout
        $paidSub = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $pro->id,
            'billing_cycle' => 'month',
            'status' => 'active',
            'starts_at' => now(),
            'renews_at' => now()->addMonth(),
            'gateway' => 'stripe',
            'gateway_subscription_id' => 'sub_test_upgrade_1',
        ]);

        SubscriptionStarted::dispatch($user, $paidSub, $pro);

        $this->assertSame(ClientSubscription::STATUS_CANCELLED, $adminSub->fresh()->status);
        $this->assertSame('pro', $client->fresh()->effectivePlan()?->slug);
        $this->assertSame('pro', $user->fresh()->effectivePlan()?->slug);
    }

    public function test_expired_unlimited_client_can_switch_to_free_via_checkout_and_unlock_access(): void
    {
        ['user' => $user, 'client' => $client] = $this->createWorkspaceContext();
        $unlimited = Plan::where('slug', 'unlimited')->firstOrFail();
        $free = Plan::where('slug', 'free')->firstOrFail();

        ClientSubscription::create([
            'client_id' => $client->id,
            'plan_id' => $unlimited->id,
            'billing_cycle' => ClientSubscription::BILLING_MONTHLY,
            'starts_at' => now()->subDays(61),
            'ends_at' => now()->subDay(),
            'status' => ClientSubscription::STATUS_ACTIVE,
        ]);

        $this->assertTrue($client->fresh()->hasExpiredSubscription());

        $this->actingAs($user)
            ->post(route('client.checkout.store'), [
                'plan_id' => $free->id,
                'billing_cycle' => 'month',
            ])
            ->assertRedirect(route('client.subscription.show'));

        $this->assertFalse($client->fresh()->hasExpiredSubscription());
        $this->assertSame('free', $client->fresh()->effectivePlan()?->slug);

        $this->actingAs($user->fresh())
            ->get(route('client.dashboard'))
            ->assertOk();
    }

    public function test_trial_user_upgrading_to_paid_plan_via_change_plan_redirects_to_pricing_instead_of_erroring(): void
    {
        ['user' => $user] = $this->createWorkspaceContext();
        $trial = Plan::where('slug', 'trial')->firstOrFail();
        $pro = Plan::where('slug', 'pro')->firstOrFail();

        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $trial->id,
            'billing_cycle' => 'month',
            'status' => 'trialing',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays(60),
            'gateway' => 'trial',
        ]);

        $this->actingAs($user)
            ->post(route('client.subscription.change-plan'), [
                'plan_id' => $pro->id,
                'billing_cycle' => 'month',
            ])
            ->assertRedirect(route('client.pricing'));

        // Trial user must NOT be granted Pro without paying
        $this->assertSame('trial', $user->fresh()->effectivePlan()?->slug);
    }

    public function test_active_gateway_subscription_upgrades_plan_and_dispatches_plan_changed(): void
    {
        Event::fake([PlanChanged::class]);

        ['user' => $user, 'client' => $client] = $this->createWorkspaceContext();
        $starter = Plan::where('slug', 'starter')->firstOrFail();
        $pro = Plan::where('slug', 'pro')->firstOrFail();

        $sub = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $starter->id,
            'billing_cycle' => 'month',
            'status' => 'active',
            'starts_at' => now(),
            'renews_at' => now()->addMonth(),
            'gateway' => 'paymob',
            'gateway_subscription_id' => 'pm_sub_123',
        ]);

        $registry = $this->createMock(BillingGatewayRegistry::class);
        $registry->method('get')
            ->with('paymob')
            ->willReturn(new PaymobGateway('test-key', 'test-hmac', 1, 'iframe', 'http://localhost', 'http://localhost'));
        $this->app->instance(BillingGatewayRegistry::class, $registry);

        $this->actingAs($user)
            ->post(route('client.subscription.change-plan'), [
                'plan_id' => $pro->id,
                'billing_cycle' => 'year',
            ])
            ->assertRedirect(route('client.subscription.show'));

        $sub->refresh();
        $this->assertSame($pro->id, $sub->plan_id);
        $this->assertSame('year', $sub->billing_cycle);
        $this->assertSame('pro', $client->fresh()->effectivePlan()?->slug);
        $this->assertSame(10, $client->fresh()->effectivePlan()?->limitValue('users'));

        Event::assertDispatched(PlanChanged::class, fn (PlanChanged $e) => $e->oldPlan->id === $starter->id && $e->newPlan->id === $pro->id);
    }

    public function test_admin_upgrade_from_unlimited_to_paid_plan_replaces_subscription_and_clears_60_day_cap(): void
    {
        $admin = $this->createSuperAdmin();
        ['client' => $client] = $this->createWorkspaceContext();
        $unlimited = Plan::where('slug', 'unlimited')->firstOrFail();
        $pro = Plan::where('slug', 'pro')->firstOrFail();
        $business = Plan::where('slug', 'business')->firstOrFail();

        // Assign 60-day Unlimited
        $this->actingAs($admin, 'admin')
            ->post(route('admin.clients.assign-plan', $client), [
                'plan_id' => $unlimited->id,
                'billing_cycle' => 'monthly',
            ])
            ->assertRedirect();

        $unlimitedSub = $client->clientSubscriptions()->latest('id')->firstOrFail();
        $this->assertNotNull($unlimitedSub->ends_at);

        // Upgrade to Pro via Admin
        $this->actingAs($admin, 'admin')
            ->post(route('admin.clients.assign-plan', $client), [
                'plan_id' => $pro->id,
                'billing_cycle' => 'yearly',
            ])
            ->assertRedirect();

        $this->assertSame(ClientSubscription::STATUS_CANCELLED, $unlimitedSub->fresh()->status);
        $proSub = $client->clientSubscriptions()->latest('id')->firstOrFail();
        $this->assertSame($pro->id, $proSub->plan_id);
        $this->assertNull($proSub->ends_at);
        $this->assertSame('pro', $client->fresh()->effectivePlan()?->slug);

        // Upgrade Pro -> Business via Admin
        $this->actingAs($admin, 'admin')
            ->post(route('admin.clients.assign-plan', $client), [
                'plan_id' => $business->id,
                'billing_cycle' => 'monthly',
            ])
            ->assertRedirect();

        $this->assertSame(ClientSubscription::STATUS_CANCELLED, $proSub->fresh()->status);
        $this->assertSame('business', $client->fresh()->effectivePlan()?->slug);
        $this->assertSame(30, $client->fresh()->effectivePlan()?->limitValue('users'));
    }
}
