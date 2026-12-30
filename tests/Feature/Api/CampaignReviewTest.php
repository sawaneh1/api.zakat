<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\CampaignDocument;
use App\Models\User;
use App\Services\CampaignDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CampaignReviewTest extends TestCase
{
    use RefreshDatabase;

    private const CHECK = [
        'method' => 'documents',
        'notes' => 'ID and hospital bill match the story.',
        'zakat_eligible' => true,
        'zakat_category' => 'needy',
    ];

    private User $owner;

    private User $checker;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->seeker()->create();
        $this->checker = User::factory()->superAdmin()->create();
        $this->approver = User::factory()->superAdmin()->create();
    }

    private function request(array $attributes = [], array $documents = ['identity', 'medical']): Campaign
    {
        $campaign = Campaign::factory()->create($attributes + ['owner_id' => $this->owner->id]);
        foreach ($documents as $type) {
            $path = UploadedFile::fake()->image('p.jpg')->store("campaign-documents/{$campaign->id}", 'local');
            $campaign->documents()->create([
                'type' => $type, 'original_name' => "$type.jpg", 'path' => $path, 'mime_type' => 'image/jpeg', 'size' => 10,
            ]);
        }

        return $campaign;
    }

    private function admin(Campaign $campaign, string $action, array $data = [])
    {
        return $this->postJson("/api/v1/admin/campaigns/{$campaign->id}/{$action}", $data);
    }

    #[Test]
    public function a_request_goes_public_only_after_two_different_admins(): void
    {
        $campaign = $this->request();

        Sanctum::actingAs($this->checker);
        $this->admin($campaign, 'approve')->assertStatus(422);
        $this->admin($campaign, 'verify', self::CHECK)->assertOk()
            ->assertJsonPath('data.status', 'verified')
            ->assertJsonPath('data.zakat_category', 'needy');
        $this->admin($campaign, 'approve')->assertStatus(422);
        $this->assertSame('verified', $campaign->fresh()->status);

        Sanctum::actingAs($this->approver);
        $this->admin($campaign, 'approve')->assertOk()->assertJsonPath('data.status', 'active');

        $fresh = $campaign->fresh();
        $this->assertSame($this->checker->id, $fresh->checked_by);
        $this->assertSame($this->approver->id, $fresh->verified_by);
        $this->assertSame(['verified', 'approved'], $fresh->checks()->reorder('created_at')->pluck('outcome')->all());
    }

    #[Test]
    #[DataProvider('missingProof')]
    public function an_individual_request_needs_identity_and_proof_of_need(array $documents): void
    {
        Sanctum::actingAs($this->checker);
        $this->admin($this->request(documents: $documents), 'verify', self::CHECK)->assertStatus(422);
    }

    public static function missingProof(): array
    {
        return ['nothing' => [[]], 'no identity' => [['medical']], 'only identity' => [['identity']]];
    }

    #[Test]
    public function a_mosque_request_needs_a_verified_mosque(): void
    {
        Sanctum::actingAs($this->checker);
        $campaign = Campaign::factory()->mosque()->create();
        $campaign->mosque->update(['verification_status' => 'pending']);
        $this->admin($campaign, 'verify', self::CHECK)->assertStatus(422);

        $campaign->mosque->update(['verification_status' => 'verified']);
        $this->admin($campaign, 'verify', self::CHECK)->assertOk();
    }

    #[Test]
    public function a_request_outside_the_eight_groups_cannot_take_zakat(): void
    {
        Sanctum::actingAs($this->checker);
        $campaign = $this->request();
        $this->admin($campaign, 'verify', ['zakat_category' => null] + self::CHECK)
            ->assertJsonValidationErrors('zakat_category');
        $this->admin($campaign, 'verify', ['zakat_eligible' => false, 'zakat_category' => null] + self::CHECK)
            ->assertOk()->assertJsonPath('data.accepts_zakat', false);
    }

    #[Test]
    public function an_admin_cannot_review_their_own_request(): void
    {
        Sanctum::actingAs($this->checker);
        $this->admin($this->request(['owner_id' => $this->checker->id]), 'verify', self::CHECK)->assertStatus(422);
    }

    #[Test]
    public function the_owner_can_answer_a_question_and_resubmit(): void
    {
        $campaign = $this->request();
        Sanctum::actingAs($this->checker);
        $this->admin($campaign, 'request-info')->assertJsonValidationErrors('message');
        $this->admin($campaign, 'request-info', ['message' => 'Please add the bill.'])->assertOk();

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/campaigns/mine')->assertOk()
            ->assertJsonPath('data.0.status', 'needs_info')
            ->assertJsonPath('data.0.review_note', 'Please add the bill.');
        $this->postJson("/api/v1/campaigns/{$campaign->id}/resubmit")->assertOk()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.review_note', null);
        $this->postJson("/api/v1/campaigns/{$campaign->id}/resubmit")->assertStatus(422);
    }

    #[Test]
    public function sending_back_a_checked_request_clears_the_check(): void
    {
        $campaign = $this->request();
        Sanctum::actingAs($this->checker);
        $this->admin($campaign, 'verify', self::CHECK)->assertOk();
        Sanctum::actingAs($this->approver);
        $this->admin($campaign, 'request-info', ['message' => 'Photo is unclear.'])->assertOk();
        $this->assertNull($campaign->fresh()->checked_by);
    }

    #[Test]
    public function nothing_can_be_edited_between_check_and_approval(): void
    {
        $campaign = $this->request();
        Sanctum::actingAs($this->checker);
        $this->admin($campaign, 'verify', self::CHECK)->assertOk();

        foreach ([$this->owner, $this->approver] as $user) {
            Sanctum::actingAs($user);
            $this->patchJson("/api/v1/campaigns/{$campaign->id}", ['goal_amount' => 999999])->assertStatus(422);
        }
        Sanctum::actingAs($this->owner);
        $this->upload($campaign)->assertStatus(422);
        $this->deleteJson("/api/v1/campaigns/{$campaign->id}/documents/{$campaign->documents->first()->id}")->assertStatus(422);
    }

    #[Test]
    public function the_owner_cannot_rewrite_a_live_request(): void
    {
        $campaign = $this->request(['status' => 'active']);
        Sanctum::actingAs($this->owner);
        $this->patchJson("/api/v1/campaigns/{$campaign->id}", ['title' => 'New story'])->assertStatus(422);
    }

    #[Test]
    #[DataProvider('privateStatuses')]
    public function unapproved_requests_are_hidden_from_everyone_else(string $status): void
    {
        $campaign = $this->request(['status' => $status]);
        $url = "/api/v1/campaigns/{$campaign->id}";

        $this->getJson($url)->assertNotFound();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertNotFound();
        Sanctum::actingAs($this->owner);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data.documents')->assertJsonMissingPath('data.checks');
    }

    public static function privateStatuses(): array
    {
        return [['pending'], ['needs_info'], ['verified'], ['rejected']];
    }

    #[Test]
    public function a_live_request_never_shows_documents_to_the_public(): void
    {
        $campaign = $this->request(['status' => 'active', 'review_note' => 'secret']);
        $this->getJson("/api/v1/campaigns/{$campaign->id}")->assertOk()
            ->assertJsonMissingPath('data.documents')->assertJsonMissingPath('data.review_note');
        $this->assertStringNotContainsString('secret', $this->getJson('/api/v1/campaigns')->getContent());
    }

    private function upload(Campaign $campaign, ?UploadedFile $file = null, string $type = 'bill')
    {
        return $this->post("/api/v1/campaigns/{$campaign->id}/documents", [
            'type' => $type, 'file' => $file ?? UploadedFile::fake()->image('bill.jpg'),
        ], ['Accept' => 'application/json']);
    }

    #[Test]
    public function the_owner_can_add_and_remove_documents(): void
    {
        $campaign = $this->request(documents: []);
        Sanctum::actingAs($this->owner);
        $response = $this->upload($campaign)->assertCreated()
            ->assertJsonPath('data.documents.0.type', 'bill')->assertJsonMissingPath('data.documents.0.path');
        $path = CampaignDocument::query()->sole()->path;
        Storage::disk('local')->assertExists($path);

        $this->deleteJson("/api/v1/campaigns/{$campaign->id}/documents/{$response->json('data.documents.0.id')}")
            ->assertOk()->assertJsonCount(0, 'data.documents');
        Storage::disk('local')->assertMissing($path);
    }

    #[Test]
    public function bad_files_and_too_many_files_are_refused(): void
    {
        $campaign = $this->request(documents: []);
        Sanctum::actingAs($this->owner);
        // An HTML page renamed to .jpg. A real file: fakes report the type of their name.
        $page = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($page, '<!DOCTYPE html><html><script>alert(1)</script></html>');
        $this->upload($campaign, new UploadedFile($page, 'x.jpg', 'image/jpeg', test: true))
            ->assertJsonValidationErrors('file');
        $this->upload($campaign, UploadedFile::fake()->image('big.jpg')->size(9000))->assertJsonValidationErrors('file');
        $this->upload($campaign, type: 'nonsense')->assertJsonValidationErrors('type');
        for ($i = 0; $i < CampaignDocumentService::MAX_DOCUMENTS; $i++) {
            $this->upload($campaign)->assertCreated();
        }
        $this->upload($campaign)->assertStatus(422);
    }

    #[Test]
    public function only_the_owner_and_admins_can_open_a_document(): void
    {
        $campaign = $this->request();
        $other = $this->request();
        $url = "/api/v1/campaigns/{$campaign->id}/documents/{$campaign->documents->first()->id}";

        $this->getJson($url)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->seeker()->create());
        $this->getJson($url)->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->upload($campaign)->assertForbidden();

        Sanctum::actingAs($this->owner);
        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        // A document can only be reached through its own request.
        $this->getJson("/api/v1/campaigns/{$other->id}/documents/{$campaign->documents->first()->id}")->assertNotFound();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'campaign.document_viewed']);

        Sanctum::actingAs($this->checker);
        $this->get($url)->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.document_viewed', 'user_id' => $this->checker->id]);
        $this->deleteJson($url)->assertForbidden();
    }

    #[Test]
    public function review_steps_are_for_super_admins_only(): void
    {
        $campaign = $this->request();
        Sanctum::actingAs($this->owner);
        $this->getJson("/api/v1/admin/campaigns/{$campaign->id}")->assertForbidden();
        $this->admin($campaign, 'verify', self::CHECK)->assertForbidden();
        $this->admin($campaign, 'request-info', ['message' => 'Hello there'])->assertForbidden();
        $this->admin($campaign, 'reject', ['reason' => 'Hello there'])->assertForbidden();
    }

    #[Test]
    public function a_donor_can_become_a_seeker_but_other_roles_cannot_change(): void
    {
        $donor = User::factory()->create();
        Sanctum::actingAs($donor);
        $this->postJson('/api/v1/auth/become-seeker')->assertOk()->assertJsonPath('data.role', 'individual_seeker');

        Sanctum::actingAs($this->checker);
        $this->postJson('/api/v1/auth/become-seeker')->assertForbidden();
    }
}
