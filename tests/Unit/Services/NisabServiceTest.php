<?php

namespace Tests\Unit\Services;

use App\Exceptions\InvalidNisabTransitionException;
use App\Exceptions\NoActiveNisabException;
use App\Models\NisabRate;
use App\Models\User;
use App\Services\NisabService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NisabServiceTest extends TestCase
{
    use RefreshDatabase;

    private NisabService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(NisabService::class);
    }

    #[Test]
    public function manual_create_computes_threshold_as_min_of_gold_and_silver_value(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $rate = $this->service->createManual([
            'currency' => 'GMD',
            'gold_price_per_gram' => '4200',
            'silver_price_per_gram' => '52',
        ], $admin);

        // min(87.48*4200=367416, 612.36*52=31842.72)
        $this->assertSame('31842.72', $rate->nisab_threshold_amount);
        $this->assertSame(NisabRate::STATUS_ACTIVE, $rate->status);
        $this->assertSame(NisabRate::SOURCE_MANUAL, $rate->source);
        $this->assertSame($admin->id, $rate->set_by);
        $this->assertNotNull($rate->effective_from);
    }

    #[Test]
    public function manual_create_supersedes_the_previous_active_row(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $old = NisabRate::factory()->active()->create(['currency' => 'GMD']);

        $this->service->createManual([
            'currency' => 'GMD',
            'gold_price_per_gram' => '5000',
            'silver_price_per_gram' => '60',
        ], $admin);

        $this->assertSame(NisabRate::STATUS_SUPERSEDED, $old->fresh()->status);
        $this->assertNotNull($old->fresh()->effective_to);
        $this->assertSame(1, NisabRate::forCurrency('GMD')->active()->count());
    }

    #[Test]
    public function only_one_active_row_per_currency_is_ever_present(): void
    {
        $admin = User::factory()->superAdmin()->create();

        for ($i = 0; $i < 3; $i++) {
            $this->service->createManual([
                'currency' => 'GMD',
                'gold_price_per_gram' => (string) (4000 + $i),
                'silver_price_per_gram' => '52',
            ], $admin);
        }

        $this->assertSame(1, NisabRate::forCurrency('GMD')->active()->count());
    }

    #[Test]
    public function auto_fetched_rows_are_pending_and_never_active(): void
    {
        $rate = $this->service->proposeAutoFetched([
            'currency' => 'GMD',
            'gold_price_per_gram' => '4300',
            'silver_price_per_gram' => '53',
        ]);

        $this->assertSame(NisabRate::STATUS_PENDING_REVIEW, $rate->status);
        $this->assertSame(NisabRate::SOURCE_AUTO_FETCHED, $rate->source);
        $this->assertNull($rate->set_by);
        $this->assertNull($rate->effective_from);
    }

    #[Test]
    public function approving_a_pending_row_makes_it_active_and_supersedes_the_old_one(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $old = NisabRate::factory()->active()->create(['currency' => 'GMD']);
        $pending = NisabRate::factory()->pendingReview()->create(['currency' => 'GMD']);

        $approved = $this->service->approve($pending, $admin);

        $this->assertSame(NisabRate::STATUS_ACTIVE, $approved->status);
        $this->assertSame($admin->id, $approved->set_by);
        $this->assertSame(NisabRate::STATUS_SUPERSEDED, $old->fresh()->status);
        $this->assertSame(1, NisabRate::forCurrency('GMD')->active()->count());
    }

    #[Test]
    public function approving_a_non_pending_row_is_rejected(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $active = NisabRate::factory()->active()->create();

        $this->expectException(InvalidNisabTransitionException::class);
        $this->service->approve($active, $admin);
    }

    #[Test]
    public function rejecting_discards_the_pending_row(): void
    {
        $pending = NisabRate::factory()->pendingReview()->create();

        $this->service->reject($pending);

        $this->assertDatabaseMissing('nisab_rates', ['id' => $pending->id]);
    }

    #[Test]
    public function rejecting_a_non_pending_row_is_rejected(): void
    {
        $active = NisabRate::factory()->active()->create();

        $this->expectException(InvalidNisabTransitionException::class);
        $this->service->reject($active);
    }

    #[Test]
    public function active_rate_or_fail_throws_when_no_active_rate_exists(): void
    {
        $this->expectException(NoActiveNisabException::class);
        $this->service->activeRateOrFail('ZZZ');
    }
}
