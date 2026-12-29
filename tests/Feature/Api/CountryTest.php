<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CashPayment;
use App\Models\CollectionCenter;
use App\Models\CollectionRequest;
use App\Models\Concerns\CountryScope;
use App\Models\Country;
use App\Models\Donation;
use App\Models\LedgerEntry;
use App\Models\Mosque;
use App\Models\NisabRate;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Models\ZakatCalculation;
use App\Exceptions\DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Two countries side by side: nothing may cross from one to the other. */
class CountryTest extends TestCase
{
    use RefreshDatabase;

    private const SN = ['country_code' => 'SN'];

    protected function setUp(): void
    {
        parent::setUp();
        // Mali shares the CFA franc with Senegal: same currency, separate country.
        foreach (['SN' => ['Senegal', '+221'], 'ML' => ['Mali', '+223']] as $code => [$name, $prefix]) {
            Country::create(['code' => $code, 'name' => $name, 'currency' => 'XOF', 'phone_prefix' => $prefix, 'status' => 'open']);
        }
        // As if a provider that takes cards had been connected in Senegal.
        config(['zakat.countries.SN.payment_methods' => ['card']]);
    }

    private function countryAdmin(string $code): User
    {
        return User::factory()->create(['role' => User::ROLE_COUNTRY_ADMIN, 'country_code' => $code]);
    }

    private function owner(): User
    {
        return User::factory()->superAdmin()->create();
    }

    private function campaign(string $code, array $attributes = []): Campaign
    {
        return Campaign::factory()->create($attributes + [
            'type' => Campaign::TYPE_INDIVIDUAL, 'mosque_id' => null, 'status' => Campaign::STATUS_ACTIVE, 'accepts_zakat' => true,
            'owner_id' => User::factory()->create(['role' => User::ROLE_INDIVIDUAL_SEEKER, 'country_code' => $code])->id,
        ]);
    }

    private function council(string $code): Organization
    {
        return Organization::factory()->create(['country_code' => $code, 'is_default_recipient' => true, 'status' => 'active']);
    }

    private function give(array $data = [], array $headers = [])
    {
        return $this->postJson('/api/v1/donations/initiate', $data + [
            'donation_type' => 'sadaqah', 'recipient_type' => 'council', 'amount' => 500, 'payment_method' => 'card',
        ], $headers);
    }

    #[Test]
    public function every_table_with_a_country_hides_other_countries(): void
    {
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            /** @var Model $model */
            $model = new $class;
            if ($class === User::class || ! Schema::hasColumn($model->getTable(), 'country_code')) {
                continue;
            }
            $this->assertTrue($class::hasGlobalScope(CountryScope::class), "{$class} is not limited to one country.");
        }
    }

    #[Test]
    public function existing_and_undeclared_records_are_gambian(): void
    {
        $this->assertSame('GM', User::factory()->create()->country_code);
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Awa', 'email' => 'awa@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('user.country_code', 'GM');
    }

    #[Test]
    public function a_guest_registers_in_the_country_they_chose(): void
    {
        $body = ['name' => 'Fatou', 'email' => 'fatou@example.com', 'password' => 'password123', 'password_confirmation' => 'password123', 'country_code' => 'ML'];

        // Only the header counts; the body cannot choose.
        $this->postJson('/api/v1/auth/register', $body, ['X-Country' => 'sn'])->assertCreated()->assertJsonPath('user.country_code', 'SN');
        $this->postJson('/api/v1/auth/register', ['email' => 'b@example.com'] + $body, ['X-Country' => 'ZZ'])->assertStatus(422);
    }

    #[Test]
    public function guests_only_see_the_country_they_chose(): void
    {
        $here = $this->campaign('GM');
        $there = $this->campaign('SN');

        $this->getJson('/api/v1/campaigns')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $here->id);
        $this->getJson('/api/v1/campaigns', ['X-Country' => 'SN'])->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $there->id);
        $this->getJson("/api/v1/campaigns/{$there->id}")->assertNotFound();
    }

    #[Test]
    public function a_signed_in_person_cannot_switch_country_with_the_header(): void
    {
        $there = $this->campaign('SN');
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/campaigns', ['X-Country' => 'SN'])->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/campaigns/{$there->id}", ['X-Country' => 'SN'])->assertNotFound();
    }

    #[Test]
    public function a_country_admin_sees_only_their_country(): void
    {
        $campaign = $this->campaign('SN', ['status' => Campaign::STATUS_PENDING]);
        $this->campaign('GM', ['status' => Campaign::STATUS_PENDING]);
        $this->council('SN');
        $this->council('GM');
        $owner = $this->owner();
        Sanctum::actingAs($admin = $this->countryAdmin('SN'));

        foreach (['campaigns', 'organizations'] as $list) {
            $this->getJson("/api/v1/admin/{$list}", ['X-Country' => 'GM'])->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.country_code', 'SN');
        }
        $people = collect($this->getJson('/api/v1/admin/users')->assertOk()->json('data'));
        $this->assertEqualsCanonicalizing([$admin->id, $campaign->owner_id], $people->pluck('id')->all());
        $this->assertNotContains($owner->id, $people->pluck('id'));
        $this->getJson('/api/v1/admin/countries')->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'SN');
    }

    #[Test]
    public function a_country_admin_cannot_open_or_change_anything_elsewhere(): void
    {
        $campaign = $this->campaign('GM', ['status' => Campaign::STATUS_PENDING]);
        $document = $campaign->documents()->create([
            'type' => 'identity', 'path' => 'campaign-documents/x/id.jpg', 'original_name' => 'id.jpg', 'mime_type' => 'image/jpeg', 'size' => 10,
            'uploaded_by' => $campaign->owner_id,
        ]);
        $org = $this->council('GM');
        $center = CollectionCenter::factory()->create(['organization_id' => $org->id]);
        $mosque = Mosque::factory()->create(['country_code' => 'GM']);
        $collection = CollectionRequest::factory()->create(['organization_id' => $org->id]);
        $rate = NisabRate::factory()->create(['country_code' => 'GM', 'status' => 'pending_review']);
        $account = PayoutAccount::create([
            'payee_type' => 'organization', 'payee_id' => $org->id, 'method' => 'wave', 'account_name' => 'Council', 'phone' => '7000000',
            'status' => 'pending', 'created_by' => $campaign->owner_id,
        ]);
        $donation = Donation::factory()->create(['country_code' => 'GM', 'status' => 'completed']);
        Sanctum::actingAs($this->countryAdmin('SN'));

        $calls = [
            ['get', "admin/campaigns/{$campaign->id}"], ['post', "admin/campaigns/{$campaign->id}/approve"],
            ['get', "campaigns/{$campaign->id}/documents/{$document->id}"], ['patch', "campaigns/{$campaign->id}", ['title' => 'Changed']],
            ['get', "admin/organizations/{$org->id}"], ['post', "admin/organizations/{$org->id}/suspend"],
            ['patch', "organizations/{$org->id}", ['name' => 'Changed']], ['delete', "collection-centers/{$center->id}"],
            ['post', "admin/mosques/{$mosque->id}/verify"], ['get', "org/collections/{$collection->reference}"],
            ['post', "admin/nisab/{$rate->id}/approve"], ['post', "admin/payout-accounts/{$account->id}/verify"],
            ['get', "admin/beneficiaries/organization/{$org->id}"], ['get', "admin/beneficiaries/user/{$campaign->owner_id}"],
            ['post', "admin/donations/{$donation->id}/refund", ['reason' => 'Not mine to refund']],
            ['patch', "admin/users/{$campaign->owner_id}/status", ['role' => 'donor']],
            ['get', "org/collectors?organization_id={$org->id}"],
        ];
        foreach ($calls as $call) {
            $response = $this->json($call[0], "/api/v1/{$call[1]}", $call[2] ?? [], ['X-Country' => 'GM']);
            $this->assertSame(404, $response->status(), "{$call[0]} {$call[1]} answered {$response->status()}");
        }

        // These are found by an id in the body rather than in the address.
        $payee = ['payee_type' => 'organization', 'payee_id' => $org->id];
        $this->postJson('/api/v1/admin/payouts', $payee + ['amount' => 100])->assertForbidden();
        $this->postJson('/api/v1/admin/payout-accounts', $payee + ['method' => 'wave', 'account_name' => 'Me', 'phone' => '7000000'])->assertForbidden();
        $this->postJson('/api/v1/org/cash-payments', [
            'organization_id' => $org->id, 'donation_type' => 'sadaqah', 'recipient_type' => 'council', 'amount' => 100,
        ])->assertNotFound();
        $this->assertSame(0, CashPayment::acrossCountries()->count());
    }

    #[Test]
    public function money_lists_reports_and_the_audit_log_are_separate(): void
    {
        $this->council('GM');
        $this->council('SN');
        $this->give()->assertSuccessful();
        $this->give(['amount' => 9000], ['X-Country' => 'SN'])->assertSuccessful()->assertJsonPath('data.currency', 'XOF');

        Sanctum::actingAs($this->countryAdmin('SN'));
        foreach (['donations', 'ledger', 'beneficiaries'] as $list) {
            $this->getJson("/api/v1/admin/{$list}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.currency', 'XOF');
        }
        $this->getJson('/api/v1/admin/reports/summary')->assertJsonPath('data.totals.completed_count', 1)->assertJsonCount(1, 'data.by_country');
        $this->assertStringNotContainsString('GMD', $this->get('/api/v1/admin/reports/export')->streamedContent());
        $this->assertSame(['SN'], collect($this->getJson('/api/v1/admin/audit-logs')->json('data'))->pluck('country_code')->unique()->values()->all());
    }

    #[Test]
    public function undirected_gifts_go_to_the_main_organization_of_the_same_country(): void
    {
        $gambia = $this->council('GM');
        $senegal = $this->council('SN');

        $this->give([], ['X-Country' => 'SN'])->assertSuccessful();

        $entry = LedgerEntry::query()->sole();
        $this->assertSame($senegal->id, $entry->payee_id);
        $this->assertNotSame($gambia->id, $entry->payee_id);
        $this->assertSame('SN', $entry->country_code);
    }

    #[Test]
    public function a_gift_cannot_cross_a_border(): void
    {
        $there = $this->campaign('SN');
        $sn = ['X-Country' => 'SN'];

        $this->give(['recipient_type' => 'seeker', 'campaign_id' => $there->id])->assertStatus(422);
        $this->give(['recipient_type' => 'split', 'splits' => [['target_type' => 'seeker', 'target_id' => $there->id, 'amount' => 500]]])->assertStatus(422);
        $this->give(['currency' => 'GMD'], $sn)->assertStatus(422);
        // Wave is only connected in The Gambia.
        $this->give(['payment_method' => 'wave'], $sn)->assertStatus(422);
        $calculation = ZakatCalculation::factory()->create(['nisab_rate_id' => NisabRate::factory()->create(['country_code' => 'GM'])->id]);
        $this->give(['donation_type' => 'zakat', 'zakat_calculation_id' => $calculation->id], $sn)->assertStatus(422);
        $this->assertSame(0, Donation::query()->count());
    }

    #[Test]
    public function a_split_gift_cannot_use_a_closed_or_sadaqah_only_request(): void
    {
        $split = fn (Campaign $c) => ['donation_type' => 'zakat', 'recipient_type' => 'split', 'splits' => [['target_type' => 'seeker', 'target_id' => $c->id, 'amount' => 500]]];

        $this->give($split($this->campaign('GM', ['status' => Campaign::STATUS_PENDING])))->assertStatus(422);
        $this->give($split($this->campaign('GM', ['accepts_zakat' => false])))->assertStatus(422);
        $this->give($split($this->campaign('GM')))->assertSuccessful();
    }

    #[Test]
    public function countries_with_the_same_currency_keep_their_own_nisab(): void
    {
        $senegal = NisabRate::factory()->create(['country_code' => 'SN', 'currency' => 'XOF', 'status' => 'active']);
        Sanctum::actingAs($this->countryAdmin('ML'));

        $this->postJson('/api/v1/admin/nisab', ['currency' => 'XOF', 'gold_price_per_gram' => 50000, 'silver_price_per_gram' => 500])
            ->assertCreated()->assertJsonPath('data.country_code', 'ML');

        $this->assertSame('active', $senegal->fresh()->status);
        $this->getJson('/api/v1/zakat/nisab-current')->assertJsonPath('data.currency', 'XOF')->assertJsonPath('data.country_code', 'ML');
    }

    #[Test]
    public function records_cannot_be_joined_or_moved_across_countries(): void
    {
        $gambian = $this->council('GM');
        try {
            CollectionCenter::factory()->create(['organization_id' => $gambian->id, 'country_code' => 'SN']);
            $this->fail('A centre was created in another country than its organization.');
        } catch (DomainException) {
        }
        $this->expectException(\LogicException::class);
        $gambian->update(self::SN);
    }

    #[Test]
    public function only_the_owner_can_appoint_or_change_admins(): void
    {
        $person = User::factory()->create(self::SN);
        $colleague = $this->countryAdmin('SN');
        $owner = User::factory()->superAdmin()->create(self::SN);

        Sanctum::actingAs($this->countryAdmin('SN'));
        foreach (['country_admin', 'super_admin'] as $role) {
            $this->patchJson("/api/v1/admin/users/{$person->id}/status", ['role' => $role])->assertStatus(422);
        }
        foreach ([$colleague, $owner] as $admin) {
            $this->patchJson("/api/v1/admin/users/{$admin->id}/status", ['role' => 'donor'])->assertForbidden();
        }
        $this->patchJson("/api/v1/admin/users/{$person->id}/status", ['role' => 'mosque_admin'])->assertOk();

        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/admin/users/{$person->id}/status", ['role' => 'country_admin'])->assertOk()->assertJsonPath('data.country_code', 'SN');
    }

    #[Test]
    public function country_admins_cannot_manage_countries_or_shared_lessons(): void
    {
        $org = Organization::factory()->create(self::SN + ['status' => 'active']);
        Sanctum::actingAs($this->countryAdmin('SN'));

        $this->postJson('/api/v1/admin/countries', ['code' => 'GH'])->assertForbidden();
        $this->postJson('/api/v1/admin/countries/SN/status', ['status' => 'paused'])->assertForbidden();
        $this->postJson('/api/v1/admin/countries/SN/admins', ['name' => 'A', 'email' => 'a@example.com'])->assertForbidden();
        $this->postJson("/api/v1/admin/organizations/{$org->id}/make-main")->assertForbidden();
        $this->getJson('/api/v1/admin/lessons')->assertForbidden();
    }

    #[Test]
    public function the_owner_sees_everything_or_one_chosen_country(): void
    {
        $this->campaign('GM');
        $this->campaign('SN');
        Sanctum::actingAs($this->owner());

        $this->getJson('/api/v1/admin/campaigns')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/campaigns', ['X-Country' => 'SN'])->assertJsonCount(1, 'data')->assertJsonPath('data.0.country_code', 'SN');
    }

    #[Test]
    public function the_owner_must_choose_a_country_before_adding_anything(): void
    {
        Sanctum::actingAs($this->owner());
        $rate = ['currency' => 'XOF', 'gold_price_per_gram' => 50000, 'silver_price_per_gram' => 500];

        $this->postJson('/api/v1/admin/nisab', $rate)->assertStatus(422)->assertJsonPath('message', 'Choose a country first.');
        $this->postJson('/api/v1/organizations', ['name' => 'Council'])->assertStatus(422);
        $this->postJson('/api/v1/organizations', ['name' => 'Council'], ['X-Country' => 'SN'])->assertCreated()->assertJsonPath('data.country_code', 'SN');
    }

    #[Test]
    public function the_owner_opens_a_country_once_it_is_ready(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->owner());
        $gh = ['X-Country' => 'GH'];

        $this->postJson('/api/v1/admin/countries', ['code' => 'gh', 'name' => 'Ghana', 'currency' => 'ghs', 'phone_prefix' => '+233'])
            ->assertCreated()->assertJsonPath('data.status', 'preparing')->assertJsonPath('data.checklist.can_open', false);
        $this->postJson('/api/v1/admin/countries/GH/status', ['status' => 'open'])->assertStatus(422);
        $this->assertNotContains('GH', collect($this->getJson('/api/v1/countries')->json('data'))->pluck('code'));

        $this->postJson('/api/v1/admin/countries/GH/admins', ['name' => 'Kofi', 'email' => 'kofi@example.com'])
            ->assertCreated()->assertJsonPath('data.role', 'country_admin')->assertJsonPath('data.country_code', 'GH');
        Notification::assertSentTo(User::query()->where('email', 'kofi@example.com')->sole(), \Illuminate\Auth\Notifications\ResetPassword::class);

        $org = Organization::factory()->create(['country_code' => 'GH', 'status' => 'active', 'is_default_recipient' => false]);
        $this->postJson("/api/v1/admin/organizations/{$org->id}/make-main", [], $gh)->assertOk();
        $this->postJson('/api/v1/admin/nisab', ['currency' => 'GHS', 'gold_price_per_gram' => 900, 'silver_price_per_gram' => 12], $gh)->assertCreated();
        $this->postJson('/api/v1/admin/countries/GH/status', ['status' => 'open'])->assertOk()->assertJsonPath('data.status', 'open');
        $this->assertContains('GH', collect($this->getJson('/api/v1/countries')->json('data'))->pluck('code'));
        $this->assertTrue(AuditLog::query()->where('action', 'country.status_changed')->where('country_code', 'GH')->exists());
    }

    #[Test]
    public function no_money_moves_until_a_country_is_open(): void
    {
        Country::query()->whereKey('SN')->update(['status' => 'preparing']);
        $this->council('SN');

        $this->give([], ['X-Country' => 'SN'])->assertStatus(422)->assertJsonPath('message', 'Giving in Senegal is not open yet.');
    }

    #[Test]
    public function making_an_organization_main_only_replaces_the_one_in_its_country(): void
    {
        $gambian = $this->council('GM');
        $old = $this->council('SN');
        $new = Organization::factory()->create(self::SN + ['status' => 'active', 'is_default_recipient' => false]);
        Sanctum::actingAs($this->owner());

        $this->postJson("/api/v1/admin/organizations/{$new->id}/make-main")->assertOk();

        $this->assertTrue($gambian->fresh()->is_default_recipient);
        $this->assertFalse($old->fresh()->is_default_recipient);
        $this->assertTrue($new->fresh()->is_default_recipient);
        $this->postJson("/api/v1/admin/organizations/{$new->id}/suspend")->assertStatus(422);
    }

    #[Test]
    public function two_people_with_the_same_phone_number_reach_their_own_account(): void
    {
        User::factory()->create(['phone' => '7000001', 'password' => Hash::make('gambia-pass')]);
        $there = User::factory()->create(self::SN + ['phone' => '7000001', 'password' => Hash::make('senegal-pass')]);

        $this->postJson('/api/v1/auth/login', ['phone' => '7000001', 'password' => 'senegal-pass'])->assertOk()->assertJsonPath('user.id', $there->id);
        $this->postJson('/api/v1/auth/login', ['phone' => '7000001', 'password' => 'wrong'])->assertStatus(422);
    }

    #[Test]
    public function wallet_payouts_outside_the_gambia_wait_for_a_manual_transfer(): void
    {
        $council = $this->council('SN');
        $this->give(['amount' => 5000], ['X-Country' => 'SN'])->assertSuccessful();
        PayoutAccount::create([
            'payee_type' => 'organization', 'payee_id' => $council->id, 'method' => 'wave', 'account_name' => 'Council', 'phone' => '770000000',
            'status' => 'verified', 'created_by' => $this->countryAdmin('SN')->id,
        ]);

        Sanctum::actingAs($this->countryAdmin('SN'));
        $id = $this->postJson('/api/v1/admin/payouts', ['payee_type' => 'organization', 'payee_id' => $council->id, 'amount' => 1000])
            ->assertSuccessful()->assertJsonPath('data.currency', 'XOF')->json('data.id');
        Sanctum::actingAs($this->countryAdmin('SN'));
        $this->postJson("/api/v1/admin/payouts/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'awaiting_transfer');
    }
}
