<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Modules\Broadcasting\Jobs\DispatchCampaignChunkJob;
use App\Modules\Broadcasting\Jobs\FinalizeCampaignJob;
use App\Modules\Broadcasting\Jobs\LaunchCampaignJob;
use App\Modules\Broadcasting\Models\Campaign;
use App\Modules\Shared\Models\Contact;
use App\Modules\Shared\Models\ContactTag;
use App\Modules\Shared\Models\Segment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContactsBulkImportTest extends TestCase
{
    use RefreshDatabase;

    private function inertiaHeaders(): array
    {
        $version = file_exists(public_path('build/manifest.json'))
            ? hash_file('xxh128', public_path('build/manifest.json'))
            : '';

        return ['X-Inertia' => 'true', 'X-Inertia-Version' => $version];
    }

    public function test_bulk_import_creates_contact_with_tag_and_static_segment(): void
    {
        ['user' => $user, 'workspace' => $workspace] = $this->createWorkspaceContext();
        $tag = ContactTag::create(['workspace_id' => $workspace->id, 'name' => 'VIP', 'color' => '#6366f1']);
        $segment = Segment::create([
            'workspace_id' => $workspace->id,
            'name' => 'Newsletter',
            'type' => 'static',
            'contact_count' => 0,
        ]);

        $this->actingAs($user)
            ->from(route('client.contacts.bulk-import'))
            ->withHeaders($this->inertiaHeaders())
            ->post(route('client.contacts.bulk-store'), [
                'rows' => [
                    [
                        'name' => 'Ada Lovelace',
                        'phone_e164' => '+447700900123',
                        'tag_id' => $tag->id,
                        'segment_id' => $segment->id,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('component', 'Contacts/BulkImport');

        $this->assertDatabaseHas('contacts', [
            'workspace_id' => $workspace->id,
            'phone_e164' => '+447700900123',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
        ]);

        $contact = Contact::where('workspace_id', $workspace->id)->where('phone_e164', '+447700900123')->first();
        $this->assertNotNull($contact);
        $this->assertTrue($contact->tags->contains('id', $tag->id));
        $this->assertTrue($contact->segments->contains('id', $segment->id));
        $segment->refresh();
        $this->assertSame(1, (int) $segment->contact_count);
    }

    public function test_bulk_import_rejects_dynamic_segment_id(): void
    {
        ['user' => $user, 'workspace' => $workspace] = $this->createWorkspaceContext();
        $segment = Segment::create([
            'workspace_id' => $workspace->id,
            'name' => 'Dynamic',
            'type' => 'dynamic',
            'rules_json' => ['combinator' => 'AND', 'conditions' => []],
            'contact_count' => 0,
        ]);

        $this->actingAs($user)
            ->from(route('client.contacts.bulk-import'))
            ->withHeaders($this->inertiaHeaders())
            ->post(route('client.contacts.bulk-store'), [
                'rows' => [
                    [
                        'name' => 'Test',
                        'phone_e164' => '+12025550199',
                        'segment_id' => $segment->id,
                    ],
                ],
            ])
            ->assertInvalid(['rows.0.segment_id']);
    }

    public function test_bulk_import_requires_at_least_one_phone_row(): void
    {
        ['user' => $user] = $this->createWorkspaceContext();

        $this->actingAs($user)
            ->from(route('client.contacts.bulk-import'))
            ->withHeaders($this->inertiaHeaders())
            ->post(route('client.contacts.bulk-store'), [
                'rows' => [
                    ['name' => 'Only Name', 'phone_e164' => null],
                ],
            ])
            ->assertInvalid(['rows']);
    }

    public function test_bulk_import_normalizes_egyptian_local_excel_truncated_and_arabic_digits(): void
    {
        ['user' => $user, 'workspace' => $workspace] = $this->createWorkspaceContext();

        $this->actingAs($user)
            ->from(route('client.contacts.bulk-import'))
            ->withHeaders($this->inertiaHeaders())
            ->post(route('client.contacts.bulk-store'), [
                'rows' => [
                    ['name' => 'Local Mobile', 'phone_e164' => '01012345678'],
                    ['name' => 'Excel Stripped', 'phone_e164' => '1112345678'],
                    ['name' => 'Arabic Digits', 'phone_e164' => '٠١٢١٢٣٤٥٦٧٨'],
                    ['name' => 'Bare Country', 'phone_e164' => '201512345678'],
                ],
            ])
            ->assertOk();

        foreach (['+201012345678', '+201112345678', '+201212345678', '+201512345678'] as $expected) {
            $this->assertDatabaseHas('contacts', [
                'workspace_id' => $workspace->id,
                'phone_e164' => $expected,
            ]);
        }
    }

    public function test_csv_import_supports_parenthetical_and_arabic_headers_with_egyptian_phones(): void
    {
        ['user' => $user, 'workspace' => $workspace] = $this->createWorkspaceContext();

        $englishCsv = "\xEF\xBB\xBFName,Phone (E.164, country code required)\nDr. Mohamed Hamed,01019396460\n";
        $this->actingAs($user)
            ->post(route('client.contacts.import'), [
                'file' => UploadedFile::fake()->createWithContent('contacts-en.csv', $englishCsv),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $arabicCsv = "\xEF\xBB\xBFالاسم,رقم الهاتف\nأحمد علي,01150989566\n";
        $this->actingAs($user)
            ->post(route('client.contacts.import'), [
                'file' => UploadedFile::fake()->createWithContent('contacts-ar.csv', $arabicCsv),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('contacts', [
            'workspace_id' => $workspace->id,
            'phone_e164' => '+201019396460',
            'first_name' => 'Dr.',
            'last_name' => 'Mohamed Hamed',
        ]);

        $this->assertDatabaseHas('contacts', [
            'workspace_id' => $workspace->id,
            'phone_e164' => '+201150989566',
            'first_name' => 'أحمد',
            'last_name' => 'علي',
        ]);
    }

    public function test_bulk_store_and_import_rows_enforce_plan_contact_capacity(): void
    {
        ['user' => $user, 'workspace' => $workspace, 'client' => $client] = $this->createWorkspaceContext();

        $plan = Plan::create([
            'name' => 'Tiny Contacts Plan',
            'slug' => 'tiny-contacts-plan',
            'price_cents' => 1000,
            'currency_code' => 'EGP',
            'interval' => 'month',
            'enabled' => true,
            'limits' => ['max_contacts' => 1],
        ]);
        $this->attachPlanToClient($client, $plan);

        // First bulk store sends 2 rows, but remaining capacity is 1 so only 1 should be created.
        $this->actingAs($user)
            ->from(route('client.contacts.bulk-import'))
            ->withHeaders($this->inertiaHeaders())
            ->post(route('client.contacts.bulk-store'), [
                'rows' => [
                    ['name' => 'First', 'phone_e164' => '01011111111'],
                    ['name' => 'Second', 'phone_e164' => '01022222222'],
                ],
            ])
            ->assertOk();

        $this->assertSame(1, Contact::where('workspace_id', $workspace->id)->count());

        // Subsequent bulkStore when capacity is 0 should return a validation error.
        $this->actingAs($user)
            ->from(route('client.contacts.bulk-import'))
            ->withHeaders($this->inertiaHeaders())
            ->post(route('client.contacts.bulk-store'), [
                'rows' => [
                    ['name' => 'Third', 'phone_e164' => '01033333333'],
                ],
            ])
            ->assertInvalid(['rows']);

        // Chunked CSV importRows when capacity is 0 should return HTTP 402 with upgrade_required.
        $this->actingAs($user)
            ->postJson(route('client.contacts.import-rows'), [
                'rows' => [
                    ['name' => 'Fourth', 'phone_e164' => '01044444444'],
                ],
            ])
            ->assertStatus(402)
            ->assertJsonPath('upgrade_required', true);
    }

    public function test_launch_campaign_csv_handles_bom_semicolon_ragged_rows_and_egyptian_phones(): void
    {
        Storage::fake();
        Queue::fake([DispatchCampaignChunkJob::class, FinalizeCampaignJob::class]);

        ['user' => $user, 'workspace' => $workspace] = $this->createWorkspaceContext();

        $csvPath = 'campaigns/audience-test.csv';
        $csvContent = "\xEF\xBB\xBFName;Phone (E.164, country code required)\nDr. Mohamed Hamed;01019396460;extra_ragged_col\n";
        Storage::put($csvPath, $csvContent);

        $campaign = Campaign::create([
            'workspace_id' => $workspace->id,
            'name' => 'Egyptian CSV Broadcast',
            'channel' => 'whatsapp',
            'audience_type' => 'csv',
            'audience_ref' => $csvPath,
            'status' => 'queued',
            'created_by' => $user->id,
        ]);

        (new LaunchCampaignJob($campaign->id))->handle();

        $contact = Contact::where('workspace_id', $workspace->id)
            ->where('phone_e164', '+201019396460')
            ->first();

        $this->assertNotNull($contact);
        $this->assertSame('Dr.', $contact->first_name);
        $this->assertSame('Mohamed Hamed', $contact->last_name);

        $this->assertDatabaseHas('campaign_recipients', [
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'status' => 'queued',
        ]);
    }
}
