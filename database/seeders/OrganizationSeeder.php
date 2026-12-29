<?php

namespace Database\Seeders;

use App\Models\Organization;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $council = Organization::query()->updateOrCreate(
            ['slug' => 'supreme-islamic-council-of-the-gambia'],
            [
                'name' => 'Supreme Islamic Council of The Gambia',
                'description' => 'The default institutional Zakat recipient for The Gambia.',
                'email' => 'info@islamiccouncil.gm',
                'phone' => '+2204399999',
                'address' => 'Banjul, The Gambia',
                'latitude' => 13.4549,
                'longitude' => -16.5790,
                'services' => ['zakat_collection', 'in_kind_collection', 'distribution'],
                'areas_served' => ['Banjul', 'Kanifing', 'Brikama'],
                'is_default_recipient' => true,
                'accepts_in_kind' => true,
                'status' => Organization::STATUS_ACTIVE,
                'verified_at' => now(),
            ],
        );

        $council->centers()->updateOrCreate(
            ['name' => 'Banjul Head Office'],
            [
                'address' => 'Independence Drive, Banjul',
                'latitude' => 13.4549,
                'longitude' => -16.5790,
                'phone' => '+2204399999',
                'is_active' => true,
            ],
        );
    }
}
