<?php

namespace Tests\Feature\Plan;

use App\Models\Client;
use App\Models\ClientSubscription;
use App\Models\Plan;
use App\Models\Workspace;
use App\Modules\Broadcasting\Jobs\LaunchCampaignJob;
use App\Modules\Broadcasting\Jobs\LaunchScheduledCampaignsJob;
use App\Modules\Broadcasting\Models\Campaign;
use App\Modules\Social\Jobs\DispatchScheduledPostsJob;
use App\Modules\Social\Jobs\PublishSocialPostJob;
use App\Modules\Social\Models\SocialPost;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpiredSubscriptionLockoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
    }

    /**
     * @return array{user: \App\Models\User, workspace: Workspace, client: Client, subscription: ClientSubscription}
     */
    private function createExpiredUnlimitedWorkspace(): array
    {
        $ctx = $this->createWorkspaceContext();
        $unlimited = Plan::where('slug', 'unlimited')->firstOrFail();

        $sub = ClientSubscription::create([
            'client_id' => $ctx['client']->id,
            'plan_id' => $unlimited->id,
            'billing_cycle' => ClientSubscription::BILLING_MONTHLY,
            'starts_at' => now()->subDays(61),
            'ends_at' => now()->subDay(),
            'status' => ClientSubscription::STATUS_ACTIVE,
        ]);

        return [...$ctx, 'subscription' => $sub];
    }

    public function test_active_unlimited_plan_allows_services_and_blocks_expired_screen(): void
    {
        $ctx = $this->createWorkspaceContext();
        $unlimited = Plan::where('slug', 'unlimited')->firstOrFail();

        ClientSubscription::create([
            'client_id' => $ctx['client']->id,
            'plan_id' => $unlimited->id,
            'billing_cycle' => ClientSubscription::BILLING_MONTHLY,
            'starts_at' => now(),
            'ends_at' => now()->addDays(60),
            'status' => ClientSubscription::STATUS_ACTIVE,
        ]);

        $this->assertFalse($ctx['client']->hasExpiredSubscription());
        $this->assertTrue($ctx['client']->hasAvailableSeat());

        $this->actingAs($ctx['user'])
            ->get(route('client.dashboard'))
            ->assertOk();

        $this->actingAs($ctx['user'])
            ->get(route('client.subscription.expired'))
            ->assertRedirect(route('client.dashboard'));
    }

    public function test_expired_unlimited_plan_locks_out_web_and_module_routes_and_shows_expired_page(): void
    {
        ['user' => $user, 'client' => $client] = $this->createExpiredUnlimitedWorkspace();

        $this->assertTrue($client->hasExpiredSubscription());
        $this->assertFalse($client->hasAvailableSeat());

        // Main client app & module routes redirect to the Subscription Expired screen
        $this->actingAs($user)
            ->get(route('client.dashboard'))
            ->assertRedirect(route('client.subscription.expired'));

        $this->actingAs($user)
            ->get(route('client.leads.index'))
            ->assertRedirect(route('client.subscription.expired'));

        $this->actingAs($user)
            ->get(route('client.team.index'))
            ->assertRedirect(route('client.subscription.expired'));

        // EnforceLimit fails closed instead of treating null plan as unlimited
        $this->actingAs($user)
            ->postJson(route('client.team.store'), [
                'name' => 'Blocked Seat',
                'email' => 'blocked@example.com',
                'password' => 'Password123!',
                'client_role' => 'staff',
            ])
            ->assertStatus(402)
            ->assertJsonPath('subscription_expired', true);

        // The dedicated expired screen renders cleanly with plan info
        $this->actingAs($user)
            ->get(route('client.subscription.expired'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('client/Subscription/Expired')
                ->where('expiredPlan.name', 'Unlimited')
                ->where('canManageBilling', true)
            );

        // Renewal / billing / pricing routes remain accessible
        $this->actingAs($user)
            ->get(route('client.pricing'))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('client.subscription.show'))
            ->assertOk();
    }

    public function test_expired_unlimited_plan_blocks_rest_and_mobile_apis_with_402(): void
    {
        ['user' => $user] = $this->createExpiredUnlimitedWorkspace();

        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/v1/contacts')
            ->assertStatus(402)
            ->assertJsonPath('subscription_expired', true);

        $this->getJson('/api/v1/mobile/conversations')
            ->assertStatus(402)
            ->assertJsonPath('subscription_expired', true);
    }

    public function test_expired_unlimited_plan_pauses_background_scheduled_jobs(): void
    {
        Queue::fake();

        ['workspace' => $workspace] = $this->createExpiredUnlimitedWorkspace();

        $this->assertTrue(Workspace::isSubscriptionExpired($workspace->id));

        $campaign = Campaign::create([
            'workspace_id' => $workspace->id,
            'name' => 'Scheduled After Expiry',
            'channel' => 'whatsapp',
            'status' => 'queued',
            'schedule_at' => now()->subMinute(),
            'audience_type' => 'segment',
        ]);

        (new LaunchScheduledCampaignsJob)->handle();
        Queue::assertNotPushed(LaunchCampaignJob::class);

        // Direct LaunchCampaignJob invocation also fails closed
        (new LaunchCampaignJob($campaign->id))->handle();
        $this->assertSame('failed', $campaign->fresh()->status);

        $post = SocialPost::create([
            'workspace_id' => $workspace->id,
            'content' => 'Post after expiry',
            'status' => 'scheduled',
            'scheduled_at' => now()->subMinute(),
        ]);

        (new DispatchScheduledPostsJob)->handle();
        Queue::assertNotPushed(PublishSocialPostJob::class);
        $this->assertSame('scheduled', $post->fresh()->status);
    }

    public function test_renewing_to_an_active_plan_immediately_restores_access(): void
    {
        ['user' => $user, 'client' => $client] = $this->createExpiredUnlimitedWorkspace();

        $this->actingAs($user)
            ->get(route('client.dashboard'))
            ->assertRedirect(route('client.subscription.expired'));

        $pro = Plan::where('slug', 'pro')->firstOrFail();
        $this->attachPlanToClient($client, $pro);
        $client->unsetRelation('activeSubscription');

        $this->assertFalse($client->fresh()->hasExpiredSubscription());

        $this->actingAs($user->fresh())
            ->get(route('client.dashboard'))
            ->assertOk();
    }
}
