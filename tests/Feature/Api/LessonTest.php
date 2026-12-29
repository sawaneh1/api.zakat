<?php

namespace Tests\Feature\Api;

use App\Models\Lesson;
use App\Models\LessonFaq;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LessonTest extends TestCase
{
    use RefreshDatabase;

    // ---- Public read ----------------------------------------------------------

    #[Test]
    public function anyone_can_list_published_lessons_only(): void
    {
        Lesson::factory()->create(['title' => 'Published']);
        Lesson::factory()->draft()->create(['title' => 'Draft']);

        $this->getJson('/api/v1/lessons')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Published');
    }

    #[Test]
    public function anyone_can_read_a_published_lesson_by_slug_with_its_faqs(): void
    {
        $lesson = Lesson::factory()->create(['slug' => 'what-is-zakat']);
        LessonFaq::factory()->for($lesson)->create(['question' => 'Q1?']);
        LessonFaq::factory()->for($lesson)->create(['is_published' => false]);

        $this->getJson('/api/v1/lessons/what-is-zakat')
            ->assertOk()
            ->assertJsonPath('data.slug', 'what-is-zakat')
            ->assertJsonCount(1, 'data.faqs')          // unpublished FAQ hidden
            ->assertJsonPath('data.faqs.0.question', 'Q1?');
    }

    #[Test]
    public function a_draft_lesson_is_not_publicly_visible(): void
    {
        $lesson = Lesson::factory()->draft()->create(['slug' => 'secret']);

        $this->getJson('/api/v1/lessons/secret')->assertNotFound();
    }

    #[Test]
    public function the_public_faq_feed_returns_published_questions(): void
    {
        LessonFaq::query()->create(['question' => 'Guest?', 'answer' => 'Yes', 'is_published' => true]);
        LessonFaq::query()->create(['question' => 'Hidden?', 'answer' => 'No', 'is_published' => false]);

        $this->getJson('/api/v1/faqs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.question', 'Guest?');
    }

    // ---- Admin management -----------------------------------------------------

    #[Test]
    public function an_admin_can_create_a_lesson_with_faqs(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $response = $this->postJson('/api/v1/admin/lessons', [
            'title' => 'Understanding the Nisab',
            'category' => 'nisab',
            'excerpt' => 'The threshold that makes Zakat due.',
            'body' => 'The Nisab is the minimum wealth...',
            'is_published' => true,
            'faqs' => [
                ['question' => 'What is Nisab?', 'answer' => 'The minimum threshold.'],
                ['question' => 'Gold or silver?', 'answer' => 'The lower value.'],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.slug', 'understanding-the-nisab')
            ->assertJsonPath('data.is_published', true)
            ->assertJsonCount(2, 'data.faqs');

        $this->assertNotNull(Lesson::first()->published_at);
        $this->assertDatabaseCount('lesson_faqs', 2);
    }

    #[Test]
    public function slugs_are_made_unique_automatically(): void
    {
        $admin = User::factory()->superAdmin()->create();
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/lessons', ['title' => 'Zakat Basics', 'body' => 'x'])->assertCreated();
        $second = $this->postJson('/api/v1/admin/lessons', ['title' => 'Zakat Basics', 'body' => 'y'])->assertCreated();

        $this->assertSame('zakat-basics-2', $second->json('data.slug'));
    }

    #[Test]
    public function updating_faqs_replaces_the_set(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $lesson = Lesson::factory()->create();
        LessonFaq::factory()->for($lesson)->count(3)->create();

        $this->patchJson("/api/v1/admin/lessons/{$lesson->id}", [
            'faqs' => [['question' => 'Only one now?', 'answer' => 'Yes.']],
        ])->assertOk()->assertJsonCount(1, 'data.faqs');

        $this->assertDatabaseCount('lesson_faqs', 1);
    }

    #[Test]
    public function an_admin_can_delete_a_lesson_and_its_faqs_cascade(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $lesson = Lesson::factory()->create();
        LessonFaq::factory()->for($lesson)->count(2)->create();

        $this->deleteJson("/api/v1/admin/lessons/{$lesson->id}")->assertOk();

        $this->assertDatabaseMissing('lessons', ['id' => $lesson->id]);
        $this->assertDatabaseCount('lesson_faqs', 0);
    }

    #[Test]
    public function admin_lesson_list_includes_drafts(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        Lesson::factory()->create();
        Lesson::factory()->draft()->create();

        $this->getJson('/api/v1/admin/lessons')->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function creating_a_lesson_requires_a_title_and_body(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->postJson('/api/v1/admin/lessons', ['category' => 'basics'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'body']);
    }

    #[Test]
    public function non_admins_cannot_manage_lessons(): void
    {
        Sanctum::actingAs(User::factory()->create()); // donor

        $this->postJson('/api/v1/admin/lessons', ['title' => 'X', 'body' => 'Y'])->assertForbidden();
        $this->getJson('/api/v1/admin/lessons')->assertForbidden();
    }
}
