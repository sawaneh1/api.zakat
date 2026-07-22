<?php

namespace Tests\Feature\Api;

use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminReportTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function summary_reports_totals_by_dimension(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        Donation::factory()->completed()->create(['donation_type' => 'zakat', 'amount' => '100.00']);
        Donation::factory()->completed()->create(['donation_type' => 'sadaqah', 'amount' => '50.00']);
        Donation::factory()->create(['status' => 'pending', 'amount' => '999.00']); // excluded

        $this->getJson('/api/v1/admin/reports/summary')
            ->assertOk()
            ->assertJsonPath('data.totals.completed_count', 2)
            ->assertJsonStructure(['data' => ['by_donation_type', 'by_recipient_type', 'by_payment_method']]);
    }

    #[Test]
    public function export_returns_a_csv(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());
        Donation::factory()->completed()->create();

        $response = $this->get('/api/v1/admin/reports/export');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
    }

    #[Test]
    public function non_admins_cannot_read_reports(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/admin/reports/summary')->assertForbidden();
    }
}
