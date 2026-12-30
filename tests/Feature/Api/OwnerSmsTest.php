<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OwnerSmsTest extends TestCase
{
    use RefreshDatabase;

    private SmsSender $sms;

    private User $owner;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sms = new class implements SmsSender
        {
            /** @var array<int, array{0: string, 1: string}> */
            public array $sent = [];

            public bool $works = true;

            public function send(string $phone, string $message): bool
            {
                $this->sent[] = [$phone, $message];

                return $this->works;
            }
        };
        $this->app->instance(SmsSender::class, $this->sms);
        $this->owner = User::factory()->seeker()->create(['phone' => '712 3456']);
        $this->campaign = Campaign::factory()->create(['owner_id' => $this->owner->id, 'status' => 'pending']);
    }

    private function admin(string $step, array $data = [])
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        return $this->postJson("/api/v1/admin/campaigns/{$this->campaign->id}/{$step}", $data);
    }

    #[Test]
    public function unread_messages_give_one_sms_and_a_reminder_the_next_day(): void
    {
        $this->admin('messages', ['body' => 'Which hospital?', 'needs_answer' => true])->assertOk();
        $this->admin('messages', ['body' => 'And which doctor?', 'needs_answer' => true])->assertOk();

        $this->assertCount(1, $this->sms->sent);
        [$phone, $text] = $this->sms->sent[0];
        $this->assertSame('+2207123456', $phone);
        $this->assertStringNotContainsString('hospital', $text);
        $this->assertLessThanOrEqual(160, strlen($text));

        $this->travel(25)->hours();
        $this->admin('messages', ['body' => 'Are you there?', 'needs_answer' => false])->assertOk();
        $this->assertCount(2, $this->sms->sent);

        Sanctum::actingAs($this->owner);
        $this->postJson("/api/v1/campaigns/{$this->campaign->id}/messages/read")->assertSuccessful();
        $this->admin('messages', ['body' => 'Thank you.', 'needs_answer' => false])->assertOk();
        $this->assertCount(3, $this->sms->sent);
    }

    #[Test]
    public function the_owner_hears_about_the_decision(): void
    {
        $this->campaign->update(['status' => 'verified', 'checked_by' => User::factory()->superAdmin()->create()->id]);
        $this->admin('approve')->assertOk();
        $this->assertCount(1, $this->sms->sent);
        $this->assertStringContainsString('approved', $this->sms->sent[0][1]);

        $this->campaign->update(['status' => 'pending']);
        $this->admin('reject', ['reason' => 'The hospital does not know them.'])->assertOk();
        $this->assertCount(2, $this->sms->sent);
        $this->assertStringNotContainsString('hospital', $this->sms->sent[1][1]);
    }

    #[Test]
    public function a_refused_step_sends_nothing(): void
    {
        $this->admin('approve')->assertStatus(422);
        $this->assertSame([], $this->sms->sent);
    }

    #[Test]
    public function a_failed_sms_or_a_missing_number_does_not_stop_the_review(): void
    {
        $this->sms->works = false;
        $this->admin('messages', ['body' => 'Which school?', 'needs_answer' => true])->assertOk();
        $this->assertFalse(AuditLog::query()->where('action', 'campaign.owner_sms')->sole()->new_values['sent']);

        $this->owner->update(['phone' => null]);
        $this->admin('reject', ['reason' => 'No answer came back.'])->assertOk();
        $this->assertCount(1, $this->sms->sent);
    }

    #[Test]
    public function people_can_add_change_and_remove_their_number(): void
    {
        $this->patchJson('/api/v1/auth/phone', ['phone' => '7000001'])->assertUnauthorized();

        Sanctum::actingAs($this->owner);
        $this->patchJson('/api/v1/auth/phone', ['phone' => '700 0001'])->assertOk()->assertJsonPath('data.phone', '700 0001');
        $this->patchJson('/api/v1/auth/phone', ['phone' => 'call me'])->assertStatus(422);
        $this->patchJson('/api/v1/auth/phone', ['phone' => null])->assertOk()->assertJsonPath('data.phone', null);

        // They would have no way to sign in.
        Sanctum::actingAs(User::factory()->create(['email' => null, 'phone' => '7000002']));
        $this->patchJson('/api/v1/auth/phone', ['phone' => null])->assertStatus(422);
    }

    #[Test]
    #[DataProvider('numbers')]
    public function numbers_get_the_right_country_code(?string $typed, string $prefix, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::international($typed, $prefix));
    }

    public static function numbers(): array
    {
        return [
            'Gambian' => ['712 3456', '+220', '+2207123456'],
            'Gambian that starts like the prefix' => ['2201234', '+220', '+2202201234'],
            'prefix without plus' => ['2207123456', '+220', '+2207123456'],
            'two zeros' => ['00220 7123456', '+220', '+2207123456'],
            'Senegalese' => ['77 123 45 67', '+221', '+221771234567'],
            'abroad' => ['+44 7700 900123', '+220', '+447700900123'],
            'abroad without plus' => ['447700900123', '+220', '+447700900123'],
            'too short' => ['12', '+220', null],
            'none' => [null, '+220', null],
        ];
    }
}
