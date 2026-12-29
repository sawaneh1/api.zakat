<?php

namespace Tests\Feature\Api;

use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrganizationDonationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $council;

    protected function setUp(): void
    {
        parent::setUp();
        $this->council = Organization::factory()->create(['is_default_recipient' => true]);
    }

    private function give(array $data)
    {
        return $this->postJson('/api/v1/donations/initiate', $data + [
            'donation_type' => 'zakat', 'recipient_type' => 'organization', 'amount' => 500, 'payment_method' => 'wave',
        ]);
    }

    #[Test]
    public function a_gift_reaches_the_organization_the_donor_chose(): void
    {
        $chosen = Organization::factory()->create(['name' => 'Bakau Zakat Group']);

        foreach (['zakat', 'sadaqah'] as $type) {
            $this->give(['organization_id' => $chosen->id, 'donation_type' => $type])->assertOk()
                ->assertJsonPath('data.organization_id', $chosen->id)
                ->assertJsonPath('data.recipient_name', 'Bakau Zakat Group');
        }

        $this->assertSame([$chosen->id], LedgerEntry::query()->distinct()->pluck('payee_id')->all());
        $this->assertSame(1000.0, (float) LedgerEntry::query()->sum('amount'));
    }

    #[Test]
    public function only_approved_organizations_in_the_country_can_receive(): void
    {
        $this->give([])->assertStatus(422)->assertJsonValidationErrors('organization_id');
        foreach (['pending', 'suspended'] as $state) {
            $this->give(['organization_id' => Organization::factory()->{$state}()->create()->id])->assertStatus(422);
        }
        \App\Models\Country::create(['code' => 'SN', 'name' => 'Senegal', 'currency' => 'XOF', 'phone_prefix' => '+221', 'status' => 'open']);
        $this->give(['organization_id' => Organization::factory()->create(['country_code' => 'SN'])->id])->assertStatus(422);
        $this->assertDatabaseCount('donations', 0);
    }

    #[Test]
    public function an_organization_id_is_ignored_for_other_recipients(): void
    {
        $other = Organization::factory()->create();

        $this->give(['recipient_type' => 'council', 'organization_id' => $other->id])->assertOk()->assertJsonPath('data.organization_id', null);

        $this->assertSame($this->council->id, LedgerEntry::query()->sole()->payee_id);
    }

    #[Test]
    public function cash_stays_with_the_organization_that_took_it_and_is_never_paid_out_again(): void
    {
        $taker = Organization::factory()->create();
        Sanctum::actingAs(User::factory()->orgAdmin($taker->id)->create());

        foreach (['council', 'general_fund'] as $recipient) {
            $this->postJson('/api/v1/org/cash-payments', [
                'organization_id' => $taker->id, 'donation_type' => 'sadaqah', 'recipient_type' => $recipient, 'amount' => 300,
            ])->assertCreated()->assertJsonPath('data.donation.organization_id', $taker->id);
        }

        $this->assertSame(0, LedgerEntry::query()->count());
    }

    #[Test]
    public function cash_zakat_still_cannot_go_to_the_general_fund(): void
    {
        Sanctum::actingAs(User::factory()->orgAdmin($this->council->id)->create());

        $this->postJson('/api/v1/org/cash-payments', [
            'organization_id' => $this->council->id, 'donation_type' => 'zakat', 'recipient_type' => 'general_fund', 'amount' => 300,
        ])->assertStatus(422);
    }
}
