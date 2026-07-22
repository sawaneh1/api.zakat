<?php

namespace Database\Seeders;

use App\Models\Institution;
use Illuminate\Database\Seeder;

class InstitutionSeeder extends Seeder
{
    public function run(): void
    {
        Institution::query()->updateOrCreate(
            ['name' => 'Supreme Islamic Council of The Gambia'],
            [
                'description' => 'The default institutional recipient for Zakat and Sadaqah.',
                'is_default_zakat_recipient' => true,
            ]
        );
    }
}
