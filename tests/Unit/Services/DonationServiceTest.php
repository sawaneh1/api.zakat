<?php

namespace Tests\Unit\Services;

use App\Exceptions\InvalidDonationException;
use App\Models\Campaign;
use App\Models\Donation;
use App\Models\User;
use App\Services\DonationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DonationServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): DonationService
    {
        return app(DonationService::class);
    }

    #[Test]
    public function zakat_cannot_be_sent_to_the_general_fund(): void
    {
        $this->expectException(InvalidDonationException::class);

        $this->service()->initiate([
            'donation_type' => Donation::TYPE_ZAKAT,
            'recipient_type' => Donation::RECIPIENT_GENERAL_FUND,
            'amount' => '500',
            'payment_method' => 'qmoney',
        ]);
    }

    #[Test]
    public function sadaqah_may_be_sent_to_the_general_fund(): void
    {
        $donation = $this->service()->initiate([
            'donation_type' => Donation::TYPE_SADAQAH,
            'recipient_type' => Donation::RECIPIENT_GENERAL_FUND,
            'amount' => '500',
            'payment_method' => 'qmoney',
        ]);

        // Fake gateway completes immediately.
        $this->assertSame(Donation::STATUS_COMPLETED, $donation->status);
        $this->assertNotNull($donation->payment_provider_ref);
    }

    #[Test]
    public function completing_a_campaign_donation_updates_raised_amount(): void
    {
        $campaign = Campaign::factory()->active()->create(['raised_amount' => '0.00']);

        $this->service()->initiate([
            'donation_type' => Donation::TYPE_SADAQAH,
            'recipient_type' => Donation::RECIPIENT_SEEKER,
            'campaign_id' => $campaign->id,
            'amount' => '750.00',
            'payment_method' => 'wave',
        ]);

        $this->assertSame('750.00', $campaign->fresh()->raised_amount);
    }

    #[Test]
    public function confirming_an_already_completed_donation_does_not_double_count(): void
    {
        $campaign = Campaign::factory()->active()->create(['raised_amount' => '0.00']);

        $donation = $this->service()->initiate([
            'donation_type' => Donation::TYPE_SADAQAH,
            'recipient_type' => Donation::RECIPIENT_SEEKER,
            'campaign_id' => $campaign->id,
            'amount' => '750.00',
            'payment_method' => 'wave',
        ]);

        // Simulate a duplicate webhook.
        $this->service()->confirm($donation->fresh());

        $this->assertSame('750.00', $campaign->fresh()->raised_amount);
    }

    #[Test]
    public function anonymous_flag_overrides_any_supplied_guest_name(): void
    {
        $donation = $this->service()->initiate([
            'donation_type' => Donation::TYPE_SADAQAH,
            'recipient_type' => Donation::RECIPIENT_GENERAL_FUND,
            'amount' => '500',
            'payment_method' => 'qmoney',
            'is_anonymous' => true,
            'guest_name' => 'Should Be Ignored',
        ]);

        $this->assertNull($donation->guest_name);
        $this->assertTrue($donation->is_anonymous);
        $this->assertSame('Anonymous', $donation->displayName());
    }

    #[Test]
    public function authenticated_user_donation_ignores_guest_name(): void
    {
        $user = User::factory()->create();

        $donation = $this->service()->initiate([
            'donation_type' => Donation::TYPE_SADAQAH,
            'recipient_type' => Donation::RECIPIENT_GENERAL_FUND,
            'amount' => '500',
            'payment_method' => 'qmoney',
            'guest_name' => 'Ignored',
        ], $user);

        $this->assertSame($user->id, $donation->user_id);
        $this->assertNull($donation->guest_name);
    }

    #[Test]
    public function split_allocations_must_sum_to_the_donation_amount(): void
    {
        $this->expectException(InvalidDonationException::class);

        $this->service()->initiate([
            'donation_type' => Donation::TYPE_SADAQAH,
            'recipient_type' => Donation::RECIPIENT_SPLIT,
            'amount' => '1000',
            'payment_method' => 'qmoney',
            'splits' => [
                ['target_type' => 'council', 'amount' => '400'],
                ['target_type' => 'general_fund', 'amount' => '400'],
            ],
        ]);
    }

    #[Test]
    public function zakat_to_a_campaign_that_refuses_zakat_is_rejected(): void
    {
        $campaign = Campaign::factory()->active()->sadaqahOnly()->create();

        $this->expectException(InvalidDonationException::class);

        $this->service()->initiate([
            'donation_type' => Donation::TYPE_ZAKAT,
            'recipient_type' => Donation::RECIPIENT_SEEKER,
            'campaign_id' => $campaign->id,
            'amount' => '500',
            'payment_method' => 'qmoney',
        ]);
    }
}
