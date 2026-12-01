<?php

namespace Tests\Feature\Contacts;

use App\Models\ClientRole;
use App\Models\Plan;
use App\Models\User;
use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Models\LeadActivity;
use App\Modules\Leads\Models\LeadAssignmentConfig;
use App\Modules\Leads\Services\ContactLeadConversionService;
use App\Modules\Leads\Services\PipelineManager;
use App\Modules\Shared\Models\Contact;
use App\Notifications\BulkLeadsAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Turning address-book contacts into sales leads, including the bulk form the
 * contacts list uses to distribute an imported book to the sales team.
 */
class ContactLeadConversionTest extends TestCase
{
    use RefreshDatabase;

    private array $ctx;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ctx = $this->actor();
    }

    /**
     * @return array{user: User, client: \App\Models\Client, workspace: \App\Models\Workspace}
     */
    private function actor(): array
    {
        $ctx = $this->createWorkspaceContext();

        $plan = Plan::factory()->create();

        $this->attachPlanToClient($ctx['client'], $plan);

        return $ctx;
    }

    private function workspaceId(): int
    {
        return (int) $this->ctx['workspace']->id;
    }

    private function contact(array $attributes = []): Contact
    {
        return Contact::factory()->create([
            'workspace_id' => $this->workspaceId(),
            ...$attributes,
        ]);
    }

    #[Test]
    public function converting_a_contact_creates_a_linked_lead_and_logs_it(): void
    {
        $contact = $this->contact([
            'first_name' => 'Nadia',
            'last_name' => 'Rahman',
            'email' => 'nadia@example.com',
            'phone_e164' => '+14155550111',
        ]);

        $this->actingAs($this->ctx['user'])
            ->post(route('client.contacts.convert-to-lead', $contact->uuid))
            ->assertRedirect()
            ->assertSessionHas('success');

        $lead = Lead::where('workspace_id', $this->workspaceId())->sole();

        $this->assertSame('Nadia Rahman', $lead->name);
        $this->assertSame('nadia@example.com', $lead->email);
        $this->assertSame($lead->id, (int) $contact->fresh()->lead_id);

        $activity = LeadActivity::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame('contacts', $activity->meta['source']);
    }

    #[Test]
    public function converting_the_same_contact_twice_is_idempotent(): void
    {
        $contact = $this->contact();

        $this->actingAs($this->ctx['user'])
            ->post(route('client.contacts.convert-to-lead', $contact->uuid));
        $this->actingAs($this->ctx['user'])
            ->post(route('client.contacts.convert-to-lead', $contact->uuid))
            ->assertSessionHas('success');

        $this->assertSame(1, Lead::where('workspace_id', $this->workspaceId())->count());
    }

    #[Test]
    public function an_existing_lead_matching_the_phone_is_linked_instead_of_created(): void
    {
        $existing = Lead::factory()->create([
            'workspace_id' => $this->workspaceId(),
            'phone' => '+14155550222',
            'email' => null,
        ]);
        $contact = $this->contact(['phone_e164' => '+14155550222', 'email' => null]);

        $this->actingAs($this->ctx['user'])
            ->post(route('client.contacts.convert-to-lead', $contact->uuid));

        $this->assertSame(1, Lead::where('workspace_id', $this->workspaceId())->count());
        $this->assertSame($existing->id, (int) $contact->fresh()->lead_id);
    }

    #[Test]
    public function conversion_honours_a_chosen_pipeline_and_stage(): void
    {
        $pipelines = app(PipelineManager::class);
        $default = $pipelines->defaultPipelineFor($this->workspaceId());
        $stages = $pipelines->stagesFor($this->workspaceId(), $default->id);
        $chosen = $stages->last();

        $contact = $this->contact();

        $this->actingAs($this->ctx['user'])->post(route('client.contacts.convert-to-lead', $contact->uuid), [
            'pipeline_id' => $default->id,
            'stage_id' => $chosen->id,
        ]);

        $lead = Lead::where('workspace_id', $this->workspaceId())->sole();
        $this->assertSame($default->id, (int) $lead->pipeline_id);
        $this->assertSame($chosen->id, (int) $lead->stage_id);
    }

    #[Test]
    public function a_pipeline_from_another_workspace_is_rejected(): void
    {
        $other = $this->actor();
        $foreign = app(PipelineManager::class)->defaultPipelineFor((int) $other['workspace']->id);
        $contact = $this->contact();

        $this->actingAs($this->ctx['user'])
            ->post(route('client.contacts.convert-to-lead', $contact->uuid), [
                'pipeline_id' => $foreign->id,
            ])
            ->assertSessionHasErrors('pipeline_id');

        $this->assertSame(0, Lead::where('workspace_id', $this->workspaceId())->count());
    }

    #[Test]
    public function bulk_conversion_only_touches_the_selected_contacts(): void
    {
        $selected = $this->contact();
        $untouched = $this->contact();

        $this->actingAs($this->ctx['user'])
            ->post(route('client.contacts.bulk-convert-to-lead'), [
                'uuids' => [$selected->uuid],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotNull($selected->fresh()->lead_id);
        $this->assertNull($untouched->fresh()->lead_id);
        $this->assertSame(1, Lead::where('workspace_id', $this->workspaceId())->count());
    }

    #[Test]
    public function bulk_conversion_can_convert_every_filtered_result(): void
    {
        $this->contact(['first_name' => 'Match', 'last_name' => 'One']);
        $this->contact(['first_name' => 'Match', 'last_name' => 'Two']);
        $this->contact(['first_name' => 'Other', 'last_name' => 'Three']);

        $this->actingAs($this->ctx['user'])
            ->post(route('client.contacts.bulk-convert-to-lead'), [
                'all' => true,
                'search' => 'Match',
            ])
            ->assertRedirect();

        $this->assertSame(2, Lead::where('workspace_id', $this->workspaceId())->count());
        $this->assertSame(
            2,
            Contact::where('workspace_id', $this->workspaceId())->whereNotNull('lead_id')->count(),
        );
    }

    #[Test]
    public function bulk_conversion_requires_a_selection_or_the_all_flag(): void
    {
        $this->actingAs($this->ctx['user'])
            ->post(route('client.contacts.bulk-convert-to-lead'), [])
            ->assertSessionHasErrors('uuids');

        $this->assertSame(0, Lead::where('workspace_id', $this->workspaceId())->count());
    }

    #[Test]
    public function a_contact_from_another_workspace_cannot_be_converted(): void
    {
        $other = $this->actor();
        $foreign = Contact::factory()->create(['workspace_id' => $other['workspace']->id]);

        $this->actingAs($this->ctx['user'])
            ->post(route('client.contacts.convert-to-lead', $foreign->uuid))
            ->assertForbidden();

        $this->assertNull($foreign->fresh()->lead_id);
        $this->assertSame(0, Lead::where('workspace_id', (int) $other['workspace']->id)->count());
    }

    #[Test]
    public function new_leads_are_distributed_by_the_pipelines_routing_mode(): void
    {
        $pipeline = app(PipelineManager::class)->defaultPipelineFor($this->workspaceId());

        $member = User::factory()->create([
            'client_id' => $this->ctx['client']->id,
            'workspace_id' => $this->workspaceId(),
            'status' => User::STATUS_ACTIVE,
            'name' => 'Sales Rep',
        ]);

        LeadAssignmentConfig::create([
            'pipeline_id' => $pipeline->id,
            'mode' => LeadAssignmentConfig::MODE_ROUND_ROBIN,
        ]);

        $first = $this->contact();
        $second = $this->contact();

        $this->actingAs($this->ctx['user'])->post(route('client.contacts.bulk-convert-to-lead'), [
            'uuids' => [$first->uuid, $second->uuid],
        ]);

        $assignees = Lead::where('workspace_id', $this->workspaceId())
            ->orderBy('id')
            ->pluck('assigned_user_id')
            ->all();

        $this->assertContains($member->id, $assignees);
        $this->assertNotNull($assignees[0]);
        $this->assertNotNull($assignees[1]);
        $this->assertNotSame($assignees[0], $assignees[1], 'Round robin should alternate between the two reps.');
    }

    #[Test]
    public function the_contacts_page_exposes_pipelines_and_stages_for_the_dialog(): void
    {
        $this->actingAs($this->ctx['user'])
            ->get(route('client.contacts.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contacts/Index')
                ->where('pipelines', fn ($pipelines) => count($pipelines) > 0)
                ->where('leadStages', fn ($stages) => count($stages) > 0));
    }

    #[Test]
    public function a_role_without_leads_write_cannot_convert_contacts(): void
    {
        $user = $this->userWithRole('contact-editor', [
            'contacts.view',
            'contacts.write',
        ]);
        $contact = $this->contact();

        $this->actingAs($user)
            ->post(route('client.contacts.convert-to-lead', $contact->uuid))
            ->assertForbidden();

        $this->assertNull($contact->fresh()->lead_id);
        $this->assertSame(0, Lead::where('workspace_id', $this->workspaceId())->count());
    }

    #[Test]
    public function a_role_without_leads_write_is_not_offered_the_conversion_dialog(): void
    {
        $user = $this->userWithRole('contact-editor', [
            'contacts.view',
            'contacts.write',
        ]);

        $this->actingAs($user)
            ->get(route('client.contacts.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contacts/Index')
                ->where('pipelines', [])
                ->where('leadStages', []));
    }

    #[Test]
    public function bulk_conversion_can_split_leads_evenly_when_routing_is_manual(): void
    {
        $pipeline = app(PipelineManager::class)->defaultPipelineFor($this->workspaceId());

        // No LeadAssignmentConfig row: the pipeline is on manual routing.
        $this->assertNull(LeadAssignmentConfig::where('pipeline_id', $pipeline->id)->first());

        $member = User::factory()->create([
            'client_id' => $this->ctx['client']->id,
            'workspace_id' => $this->workspaceId(),
            'status' => User::STATUS_ACTIVE,
            'name' => 'Sales Rep',
        ]);

        $contacts = [$this->contact(), $this->contact(), $this->contact()];

        $this->actingAs($this->ctx['user'])->post(route('client.contacts.bulk-convert-to-lead'), [
            'uuids' => array_map(fn (Contact $contact) => $contact->uuid, $contacts),
            'distribution' => ContactLeadConversionService::DISTRIBUTION_ROUND_ROBIN,
        ]);

        $assignees = Lead::where('workspace_id', $this->workspaceId())
            ->orderBy('id')
            ->pluck('assigned_user_id')
            ->all();

        $this->assertCount(3, array_filter($assignees));
        $this->assertContains($member->id, $assignees);
        $this->assertContains((int) $this->ctx['user']->id, $assignees);
        $this->assertSame(2, count(array_unique($assignees)));
        $this->assertSame(
            [$assignees[0], $assignees[1], $assignees[0]],
            $assignees,
            'Three leads rotating between two reps should alternate.',
        );
    }

    #[Test]
    public function bulk_conversion_can_leave_leads_without_an_owner(): void
    {
        $contacts = [$this->contact(), $this->contact()];

        $this->actingAs($this->ctx['user'])->post(route('client.contacts.bulk-convert-to-lead'), [
            'uuids' => array_map(fn (Contact $contact) => $contact->uuid, $contacts),
            'distribution' => ContactLeadConversionService::DISTRIBUTION_NONE,
        ]);

        $this->assertSame(
            2,
            Lead::where('workspace_id', $this->workspaceId())->whereNull('assigned_user_id')->count(),
        );
    }

    #[Test]
    public function bulk_distribution_sends_one_summary_notification_per_rep(): void
    {
        Notification::fake();

        $pipeline = app(PipelineManager::class)->defaultPipelineFor($this->workspaceId());

        $member = User::factory()->create([
            'client_id' => $this->ctx['client']->id,
            'workspace_id' => $this->workspaceId(),
            'status' => User::STATUS_ACTIVE,
            'name' => 'Sales Rep',
        ]);

        $contacts = [$this->contact(), $this->contact(), $this->contact(), $this->contact()];

        $this->actingAs($this->ctx['user'])->post(route('client.contacts.bulk-convert-to-lead'), [
            'uuids' => array_map(fn (Contact $contact) => $contact->uuid, $contacts),
            'distribution' => ContactLeadConversionService::DISTRIBUTION_ROUND_ROBIN,
        ]);

        // The actor should not be told about their own bulk action.
        Notification::assertNotSentTo($this->ctx['user'], BulkLeadsAssignedNotification::class);

        Notification::assertSentToTimes($member, BulkLeadsAssignedNotification::class, 1);
        Notification::assertSentTo(
            $member,
            BulkLeadsAssignedNotification::class,
            fn (BulkLeadsAssignedNotification $notification) => $notification->count === 2,
        );
    }

    private function userWithRole(string $slug, array $permissions): User
    {
        ClientRole::create([
            'client_id' => $this->ctx['client']->id,
            'name' => $slug,
            'slug' => $slug,
            'permissions' => $permissions,
        ]);

        return User::factory()->create([
            'role' => User::ROLE_CLIENT,
            'client_id' => $this->ctx['client']->id,
            'client_role' => $slug,
            'status' => User::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ]);
    }
}
