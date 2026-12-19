<?php

namespace Tests\Feature\Plan;

use App\Models\Client;
use App\Models\ClientSubscription;
use App\Models\Plan;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
    }

    public function test_starter_only_includes_the_entry_level_features(): void
    {
        $starter = Plan::where('slug', 'starter')->firstOrFail();

        // Starter v2: a single pipeline cap, but the small-team modules are in.
        $this->assertTrue($starter->hasFeature('multi_pipeline'));
        $this->assertSame(2, $starter->featureLimit('multi_pipeline'));
        $this->assertTrue($starter->hasFeature('tasks'));
        $this->assertTrue($starter->hasFeature('companies'));
        $this->assertTrue($starter->hasFeature('lead_import'));
        $this->assertTrue($starter->hasFeature('duplicates'));
        $this->assertFalse($starter->hasFeature('booking'));
        $this->assertTrue($starter->hasFeature('sales_reports'));
        $this->assertTrue($starter->hasFeature('quotes'));
        $this->assertFalse($starter->hasFeature('api_access'));
        $this->assertFalse($starter->hasFeature('white_label'));

        $this->assertTrue($starter->hasFeature('custom_fields'));
        $this->assertSame(10, $starter->featureLimit('custom_fields'));

        $this->assertTrue($starter->hasFeature('forms'));
        $this->assertSame(3, $starter->featureLimit('forms'));

        $this->assertSame(300, $starter->featureLimit('form_submissions'));
        $this->assertSame(0, $starter->featureLimit('sequences'));

        $this->assertFalse($starter->hasFeature('whatsapp_coexistence'));
    }

    public function test_pro_unlocks_the_core_crm_and_sales_modules(): void
    {
        $pro = Plan::where('slug', 'pro')->firstOrFail();

        foreach (['multi_pipeline', 'tasks', 'companies', 'lead_import', 'duplicates', 'booking', 'sales_reports', 'quotes', 'api_access'] as $feature) {
            $this->assertTrue($pro->hasFeature($feature), "Pro should include {$feature}.");
        }

        $this->assertFalse($pro->hasFeature('white_label'));

        $this->assertSame(20, $pro->featureLimit('custom_fields'));
        $this->assertSame(10, $pro->featureLimit('forms'));
        $this->assertSame(5000, $pro->featureLimit('form_submissions'));
        $this->assertSame(5, $pro->featureLimit('sequences'));
        $this->assertTrue($pro->hasFeature('whatsapp_coexistence'));
    }

    public function test_business_unlocks_everything_without_caps_where_advertised(): void
    {
        $business = Plan::where('slug', 'business')->firstOrFail();

        foreach (array_keys(config('features.labels')) as $feature) {
            $this->assertTrue($business->hasFeature($feature), "Business should include {$feature}.");
        }

        foreach (['custom_fields', 'forms', 'form_submissions', 'sequences'] as $feature) {
            $this->assertNull($business->featureLimit($feature));
        }
    }

    public function test_unlimited_plan_is_hidden_from_public_and_unlocks_everything_without_caps(): void
    {
        $unlimited = Plan::where('slug', 'unlimited')->firstOrFail();

        $this->assertFalse($unlimited->enabled);
        $this->assertTrue($unlimited->isFree());
        $this->assertSame(60, $unlimited->trial_days);
        $this->assertTrue($unlimited->white_label_enabled);

        foreach (array_keys(config('features.labels')) as $feature) {
            $this->assertTrue($unlimited->hasFeature($feature), "Unlimited should include {$feature}.");
            $this->assertNull($unlimited->featureLimit($feature), "Unlimited should have no cap on {$feature}.");
        }

        foreach (array_keys($unlimited->limits ?? []) as $limitKey) {
            $this->assertNull($unlimited->limitValue($limitKey), "Unlimited should have null limit for {$limitKey}.");
        }

        $publicPlans = Plan::where('enabled', true)->pluck('slug')->all();
        $this->assertNotContains('unlimited', $publicPlans);

        $admin = $this->createSuperAdmin();
        $this->actingAs($admin, 'admin')
            ->get(route('admin.clients.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('plans', fn ($plans) => collect($plans)->contains('slug', 'unlimited'))
            );
    }

    public function test_assigning_unlimited_plan_expires_automatically_after_60_days(): void
    {
        $admin = $this->createSuperAdmin();
        $client = Client::create(['name' => 'Evaluation Co', 'status' => Client::STATUS_ACTIVE]);
        $unlimited = Plan::where('slug', 'unlimited')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.clients.assign-plan', $client), [
                'plan_id' => $unlimited->id,
                'billing_cycle' => 'monthly',
            ])
            ->assertRedirect();

        $sub = $client->clientSubscriptions()->latest('id')->firstOrFail();
        $this->assertNotNull($sub->ends_at);
        $this->assertTrue($sub->isActive());
        $this->assertEqualsWithDelta(60, $sub->starts_at->diffInDays($sub->ends_at), 1);
        $this->assertSame('unlimited', $client->fresh()->effectivePlan()?->slug);

        // Once 60 days elapse, activeSubscription/effectivePlan stop granting access immediately
        $sub->update(['ends_at' => now()->subMinute()]);
        $client->unsetRelation('activeSubscription');
        $this->assertFalse($sub->fresh()->isActive());
        $this->assertNull($client->fresh()->effectivePlan());

        // Hourly expire command marks the elapsed ClientSubscription as expired
        $this->artisan('billing:expire-trials')->assertSuccessful();
        $this->assertSame(ClientSubscription::STATUS_EXPIRED, $sub->fresh()->status);
    }
}
