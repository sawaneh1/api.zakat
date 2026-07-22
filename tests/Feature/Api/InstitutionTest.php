<?php

namespace Tests\Feature\Api;

use App\Models\Institution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InstitutionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function anyone_can_list_institutions_default_first(): void
    {
        Institution::factory()->create(['name' => 'Regular']);
        Institution::factory()->default()->create(['name' => 'The Council']);

        $this->getJson('/api/v1/institutions')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'The Council')
            ->assertJsonPath('data.0.is_default_zakat_recipient', true);
    }
}
