<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\Country;
use App\Models\Donation;
use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FitrDonationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Organization::factory()->create(['is_default_recipient' => true]);
    }

    private function give(array $data)
    {
        return $this->postJson('/api/v1/donations/initiate', $data + [
            'donation_type' => 'fitr', 'recipient_type' => 'council', 'amount' => 400, 'payment_method' => 'wave', 'fitr_people' => 2,
        ]);
    }

    #[Test]
    public function fitr_is_recorded_as_its_own_type_and_never_repeats(): void
    {
        $this->give(['is_recurring' => true])->assertOk()
            ->assertJsonPath('data.donation_type', 'fitr')
            ->assertJsonPath('data.is_recurring', false);

        $this->assertSame('Zakat al-Fitr donation', LedgerEntry::query()->value('description'));
    }

    #[Test]
    public function the_money_must_cover_everyone_and_keeps_the_food_owed(): void
    {
        $this->give(['fitr_people' => 5, 'amount' => 999])->assertStatus(422);
        $this->give(['fitr_people' => null])->assertStatus(422)->assertJsonValidationErrors('fitr_people');
        $this->give(['fitr_people' => 5, 'amount' => 1000])->assertOk()
            ->assertJsonPath('data.fitr_people', 5)
            ->assertJsonPath('data.fitr_food_kg', '12.5');

        Country::query()->whereKey('GM')->update(['fitr_kg_per_person' => 3, 'fitr_price_per_person' => null]);
        $this->assertSame('12.50', Donation::query()->value('fitr_food_kg'));
        $this->give([])->assertStatus(422); // money no longer accepted
    }

    #[Test]
    public function each_country_sets_its_own_terms(): void
    {
        Country::create(['code' => 'SN', 'name' => 'Senegal', 'currency' => 'XOF', 'phone_prefix' => '+221', 'status' => 'open']);
        $terms = ['food' => 'millet', 'kg_per_person' => 3, 'price_per_person' => 1500];

        Sanctum::actingAs(User::factory()->create(['role' => User::ROLE_COUNTRY_ADMIN, 'country_code' => 'SN']));
        $this->patchJson('/api/v1/admin/countries/SN/fitr', $terms)->assertOk()->assertJsonPath('data.fitr.food', 'millet');
        $this->patchJson('/api/v1/admin/countries/GM/fitr', $terms)->assertForbidden();
        $this->getJson('/api/v1/zakat/fitr?people=2')->assertJsonPath('data.cash_value', '3000.00');

        Sanctum::actingAs(User::factory()->create(['role' => User::ROLE_DONOR, 'country_code' => 'GM']));
        $this->patchJson('/api/v1/admin/countries/GM/fitr', $terms)->assertForbidden();
        $this->getJson('/api/v1/zakat/fitr?people=2')->assertJsonPath('data.cash_value', '400.00');
        $this->assertDatabaseHas('audit_logs', ['action' => 'country.fitr_terms_changed', 'country_code' => 'SN']);
    }

    #[Test]
    public function an_organization_sees_only_the_food_it_must_give(): void
    {
        $main = Organization::query()->first();
        $other = Organization::factory()->create();
        $this->give(['fitr_people' => 5, 'amount' => 1000])->assertOk();
        $this->give(['recipient_type' => 'organization', 'organization_id' => $other->id])->assertOk();
        Donation::factory()->completed()->create(['donation_type' => 'sadaqah', 'organization_id' => $other->id]);

        $see = function (Organization $organization) {
            Sanctum::actingAs(User::factory()->create(['role' => User::ROLE_ORG_ADMIN, 'organization_id' => $organization->id]));

            return $this->getJson('/api/v1/org/fitr')->assertOk();
        };
        $see($main)->assertJsonPath('data.people', 5)->assertJsonPath('data.food_kg', '12.5')->assertJsonPath('data.amount', '1000.00');
        $see($other)->assertJsonPath('data.people', 2)->assertJsonPath('data.food_kg', '5');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/org/fitr')->assertForbidden();
    }

    #[Test]
    public function fitr_reaches_only_people_checked_as_poor_or_needy(): void
    {
        $to = fn (?string $category) => $this->give([
            'recipient_type' => 'seeker',
            'campaign_id' => Campaign::factory()->active()->create(['zakat_category' => $category])->id,
        ]);

        $to('poor')->assertOk();
        $to('needy')->assertOk();
        $to('debtors')->assertStatus(422);
        $to(null)->assertStatus(422);
    }

    #[Test]
    public function fitr_cannot_fund_a_mosque_or_the_general_fund(): void
    {
        $mosque = Campaign::factory()->mosque()->active()->create();

        $this->give(['recipient_type' => 'mosque_campaign', 'campaign_id' => $mosque->id])->assertStatus(422);
        $this->give(['recipient_type' => 'general_fund'])->assertStatus(422);
        $this->give(['recipient_type' => 'split', 'splits' => [
            ['target_type' => 'mosque_campaign', 'target_id' => $mosque->id, 'amount' => 400],
        ]])->assertStatus(422);
        $this->assertDatabaseCount('donations', 0);
    }
}
