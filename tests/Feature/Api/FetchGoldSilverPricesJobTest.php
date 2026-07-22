<?php

namespace Tests\Feature\Api;

use App\Jobs\FetchGoldSilverPricesJob;
use App\Models\NisabRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FetchGoldSilverPricesJobTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_creates_a_pending_review_row_and_never_activates(): void
    {
        $active = NisabRate::factory()->active()->create(['currency' => 'GMD']);

        FetchGoldSilverPricesJob::dispatchSync('GMD');

        // The previously active row is untouched...
        $this->assertSame(NisabRate::STATUS_ACTIVE, $active->fresh()->status);
        // ...and the new row is pending_review + auto_fetched, not active.
        $this->assertSame(1, NisabRate::forCurrency('GMD')->pendingReview()->count());
        $this->assertSame(1, NisabRate::forCurrency('GMD')->active()->count());
        $this->assertDatabaseHas('nisab_rates', [
            'status' => NisabRate::STATUS_PENDING_REVIEW,
            'source' => NisabRate::SOURCE_AUTO_FETCHED,
            'set_by' => null,
        ]);
    }
}
