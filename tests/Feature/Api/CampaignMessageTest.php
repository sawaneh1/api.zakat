<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CampaignMessageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->seeker()->create();
        $this->admin = User::factory()->superAdmin()->create();
        $this->campaign = Campaign::factory()->create(['owner_id' => $this->owner->id, 'status' => 'pending']);
    }

    private function ask(string $body, ?string $paper = null)
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson("/api/v1/admin/campaigns/{$this->campaign->id}/messages", [
            'body' => $body, 'needs_answer' => true, 'document_type' => $paper,
        ]);
    }

    private function reply(array $data)
    {
        Sanctum::actingAs($this->owner);

        return $this->post("/api/v1/campaigns/{$this->campaign->id}/messages", $data, ['Accept' => 'application/json']);
    }

    #[Test]
    public function the_request_returns_to_the_reviewers_when_every_question_is_answered(): void
    {
        $this->ask('How did you pay before?')->assertOk()->assertJsonPath('data.status', 'needs_info');
        $questions = $this->ask('Send your fee letter.', 'school')->assertOk()->json('data.messages');
        $this->assertCount(2, $questions);

        // The paper answers the second question and is filed as the kind asked for.
        $this->reply(['file' => UploadedFile::fake()->image('fee.jpg'), 'reply_to_id' => $questions[1]['id']])
            ->assertCreated()
            ->assertJsonPath('data.status', 'needs_info')
            ->assertJsonPath('data.documents.0.type', 'school')
            ->assertJsonPath('data.messages.2.reply_to_id', $questions[1]['id'])
            ->assertJsonPath('data.messages.2.document.type', 'school')
            ->assertJsonPath('data.messages.0.answered_at', null);

        // Without saying which one, it answers the question still open.
        $this->reply(['body' => 'My uncle paid.'])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.messages.3.reply_to_id', $questions[0]['id']);
    }

    #[Test]
    public function asking_after_the_check_sends_it_back_but_a_plain_message_does_not(): void
    {
        $this->campaign->update(['status' => 'verified', 'checked_by' => $this->admin->id]);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/campaigns/{$this->campaign->id}/messages", ['body' => 'Thank you.', 'needs_answer' => false])
            ->assertOk()->assertJsonPath('data.status', 'verified');
        $this->ask('One more thing?')->assertOk()->assertJsonPath('data.status', 'needs_info')->assertJsonPath('data.checked_by', null);
    }

    #[Test]
    public function papers_cannot_be_slipped_in_after_the_check(): void
    {
        $this->campaign->update(['status' => 'verified', 'checked_by' => $this->admin->id]);
        $this->reply(['file' => UploadedFile::fake()->image('new.jpg')])->assertStatus(422);
        $this->assertSame(0, $this->campaign->messages()->count());
        $this->reply(['body' => 'Any news?'])->assertCreated()->assertJsonPath('data.status', 'verified');
    }

    #[Test]
    public function an_empty_message_or_a_wrong_file_is_refused(): void
    {
        $this->reply([])->assertJsonValidationErrors('body');
        $this->reply(['file' => UploadedFile::fake()->create('virus.exe', 5)])->assertJsonValidationErrors('file');
        $this->reply(['body' => 'x', 'file' => UploadedFile::fake()->image('a.jpg')->size(9000)])->assertJsonValidationErrors('file');
    }

    #[Test]
    #[DataProvider('finished')]
    public function the_conversation_closes_with_the_final_decision(string $status): void
    {
        $this->campaign->update(['status' => $status]);
        $this->reply(['body' => 'Hello?'])->assertStatus(422);
        $this->ask('Hello?')->assertStatus(422);
    }

    public static function finished(): array
    {
        return [['active'], ['rejected'], ['closed']];
    }

    #[Test]
    public function only_the_owner_and_admins_can_read_or_write(): void
    {
        $this->ask('Private question');
        $stranger = User::factory()->seeker()->create();
        Sanctum::actingAs($stranger);
        $url = "/api/v1/campaigns/{$this->campaign->id}";
        $this->postJson("$url/messages", ['body' => 'Hi'])->assertForbidden();
        $this->postJson("$url/messages/read")->assertForbidden();
        $this->postJson("/api/v1/admin/campaigns/{$this->campaign->id}/messages", ['body' => 'Hi', 'needs_answer' => true])->assertForbidden();

        // Admins must not answer in the owner's name.
        Sanctum::actingAs($this->admin);
        $this->postJson("$url/messages", ['body' => 'Hi'])->assertForbidden();

        $this->campaign->update(['status' => 'active']);
        Sanctum::actingAs($stranger);
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.messages');
        Sanctum::actingAs($this->owner);
        $this->getJson($url)->assertOk()->assertJsonPath('data.messages.0.body', 'Private question')->assertJsonMissingPath('data.messages.0.by');
    }

    #[Test]
    public function an_answer_cannot_point_at_another_request(): void
    {
        $id = $this->ask('Question')->json('data.messages.0.id');
        $this->campaign = Campaign::factory()->create(['owner_id' => $this->owner->id, 'status' => 'pending']);
        $this->reply(['body' => 'x', 'reply_to_id' => $id])->assertNotFound();
    }

    #[Test]
    public function each_side_sees_what_is_new(): void
    {
        $this->ask('Question');
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/campaigns/mine')->assertJsonPath('data.0.has_unread', true);
        $this->postJson("/api/v1/campaigns/{$this->campaign->id}/messages/read")->assertNoContent();
        $this->getJson('/api/v1/campaigns/mine')->assertJsonPath('data.0.has_unread', false);

        $this->reply(['body' => 'Answer']);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/admin/campaigns')->assertJsonPath('data.0.has_unread', true);
        $this->postJson("/api/v1/campaigns/{$this->campaign->id}/messages/read")->assertNoContent();
        $this->getJson('/api/v1/admin/campaigns')->assertJsonPath('data.0.has_unread', false);
    }

    #[Test]
    public function sending_the_request_again_settles_open_questions(): void
    {
        $this->ask('Please fix the amount.');
        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/campaigns/{$this->campaign->id}/resubmit")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertSame(0, $this->campaign->messages()->openQuestions()->count());
    }
}
