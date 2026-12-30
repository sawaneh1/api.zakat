<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\VoicePhrase;
use App\Models\VoiceRecording;
use App\Services\VoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VoiceTest extends TestCase
{
    use RefreshDatabase;

    private VoicePhrase $phrase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->phrase = VoicePhrase::where('english', 'What is Zakat?')->firstOrFail();
    }

    /** A real upload, because Laravel's fake files take their type from the name alone. */
    private function upload(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'voice');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'voice.mp3', null, null, true);
    }

    private function sound(): UploadedFile
    {
        // The frame header the admin's MP3 encoder writes.
        return $this->upload(str_repeat("\xFF\xF3\x64\xC4".str_repeat("\0", 152), 20));
    }

    private function save(array $data, string $language = 'mandinka')
    {
        return $this->post("/api/v1/admin/voice/phrases/{$this->phrase->id}/$language", $data, ['Accept' => 'application/json']);
    }

    #[Test]
    public function a_recording_reaches_the_app_only_after_it_is_put_live(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $file = $this->save(['words' => 'local words', 'audio' => $this->sound()])
            ->assertOk()->assertJsonPath('data.is_published', false)->json('data.file');

        $this->getJson('/api/v1/voice')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/voice/audio/$file")->assertNotFound();

        $this->postJson("/api/v1/admin/voice/phrases/{$this->phrase->id}/mandinka/publish", ['published' => true])->assertOk();

        $this->getJson('/api/v1/voice')->assertJsonPath('data', [['code' => 'mandinka', 'name' => 'Mandinka', 'hello' => null]]);
        $this->getJson('/api/v1/voice/mandinka')->assertJsonPath('data.0.english', 'What is Zakat?')
            ->assertJsonPath('data.0.words', 'local words')->assertJsonPath('data.0.file', $file)->assertJsonPath('unit_first', true);
        $this->getJson('/api/v1/voice/wolof')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('unit_first', false);
        // iPhones ask for a part of the file first.
        $this->get("/api/v1/voice/audio/$file", ['Range' => 'bytes=0-1'])->assertStatus(206)->assertHeader('Content-Type', 'audio/mpeg');
    }

    #[Test]
    public function each_language_can_say_hello_before_it_is_chosen(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $this->phrase = VoicePhrase::where('page', 'welcome')->firstOrFail();
        $file = $this->save(['words' => 'hello', 'audio' => $this->sound()], 'wolof')->json('data.file');
        $this->postJson("/api/v1/admin/voice/phrases/{$this->phrase->id}/wolof/publish", ['published' => true])->assertOk();

        $this->getJson('/api/v1/voice')->assertJsonPath('data', [['code' => 'wolof', 'name' => 'Wolof', 'hello' => $file]]);
    }

    #[Test]
    public function a_new_sound_must_be_checked_again_but_a_spelling_fix_stays_live(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $first = $this->save(['words' => 'one', 'audio' => $this->sound()])->json('data.file');
        $this->postJson("/api/v1/admin/voice/phrases/{$this->phrase->id}/mandinka/publish", ['published' => true]);

        $this->save(['words' => 'two'])->assertJsonPath('data.is_published', true)->assertJsonPath('data.file', $first);
        $second = $this->save(['words' => 'two', 'audio' => $this->sound()])->assertJsonPath('data.is_published', false)->json('data.file');

        Storage::disk('local')->assertMissing("voice/$first");
        Storage::disk('local')->assertExists("voice/$second");
        $this->assertSame(1, VoiceRecording::count());
    }

    #[Test]
    public function nothing_can_go_live_without_a_sound_or_in_an_unknown_language(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $this->save(['words' => 'only written'])->assertOk();
        $this->postJson("/api/v1/admin/voice/phrases/{$this->phrase->id}/mandinka/publish", ['published' => true])->assertStatus(422);
        $this->save(['words' => 'x'], 'jola')->assertNotFound();
        $this->getJson('/api/v1/voice/jola')->assertNotFound();
        $this->save(['words' => 'x', 'audio' => $this->upload('<?php echo 1;')])->assertStatus(422);
    }

    #[Test]
    public function a_button_word_can_go_live_with_only_its_writing(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $this->phrase = VoicePhrase::where('page', 'labels')->firstOrFail();
        $publish = "/api/v1/admin/voice/phrases/{$this->phrase->id}/mandinka/publish";
        $this->save(['words' => ''])->assertOk();
        $this->postJson($publish, ['published' => true])->assertStatus(422);

        $this->save(['words' => 'local'])->assertOk();
        $this->postJson($publish, ['published' => true])->assertOk();
        $this->getJson('/api/v1/voice/mandinka')->assertJsonPath('data.0.words', 'local')->assertJsonPath('data.0.file', null);
        // Nobody could hear this language yet, so it is not offered.
        $this->getJson('/api/v1/voice')->assertJsonCount(0, 'data');

        $this->save(['words' => ''])->assertJsonPath('data.is_published', false);
    }

    #[Test]
    public function only_the_platform_owner_can_change_voices(): void
    {
        $this->getJson('/api/v1/admin/voice/mandinka')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/voice/mandinka')->assertForbidden();
        $this->save(['words' => 'x'])->assertForbidden();
    }

    #[Test]
    public function admins_add_and_remove_their_own_words_but_not_the_apps_sentences(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        $id = $this->postJson('/api/v1/admin/voice/words', ['english' => 'Well', 'emoji' => '💧'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/voice/words', ['english' => 'Well'])->assertStatus(422);
        $this->deleteJson("/api/v1/admin/voice/words/{$this->phrase->id}")->assertStatus(422);

        app(VoiceService::class)->sync();
        $this->assertDatabaseHas('voice_phrases', ['id' => $id, 'is_active' => true]);
        $this->deleteJson("/api/v1/admin/voice/words/$id")->assertOk();
        $this->assertDatabaseMissing('voice_phrases', ['id' => $id]);
    }

    #[Test]
    public function a_sentence_the_app_no_longer_says_is_hidden_and_its_recording_kept(): void
    {
        $old = VoicePhrase::create(['english' => 'Old sentence', 'page' => 'home']);
        VoiceRecording::create(['voice_phrase_id' => $old->id, 'language' => 'wolof', 'file' => 'a.mp3', 'is_published' => true]);
        app(VoiceService::class)->sync();

        $this->getJson('/api/v1/voice/wolof')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('voice_recordings', ['file' => 'a.mp3']);
    }
}
