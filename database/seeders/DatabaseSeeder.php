<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            NisabRateSeeder::class,
            InstitutionSeeder::class,
            OrganizationSeeder::class,
            LessonSeeder::class,
        ]);

        // Demo accounts for local API testing (Insomnia). NEVER seeded in
        // production — these have well-known passwords.
        if (! app()->environment('production')) {
            $this->seedDemoAccounts();
        }
    }

    private function seedDemoAccounts(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@myzakat.test'],
            ['name' => 'Demo Admin', 'password' => 'password', 'role' => User::ROLE_SUPER_ADMIN],
        );

        // Payouts and help requests need two different admins.
        User::query()->updateOrCreate(
            ['email' => 'admin2@myzakat.test'],
            ['name' => 'Demo Admin 2', 'password' => 'password', 'role' => User::ROLE_SUPER_ADMIN],
        );

        User::query()->updateOrCreate(
            ['email' => 'seeker@myzakat.test'],
            ['name' => 'Demo Seeker', 'password' => 'password', 'role' => User::ROLE_INDIVIDUAL_SEEKER],
        );

        User::query()->updateOrCreate(
            ['email' => 'donor@myzakat.test'],
            ['name' => 'Demo Donor', 'password' => 'password', 'role' => User::ROLE_DONOR],
        );

        // Org admin tied to the seeded Council organization.
        $council = \App\Models\Organization::query()->where('is_default_recipient', true)->first();
        if ($council) {
            User::query()->updateOrCreate(
                ['email' => 'orgadmin@myzakat.test'],
                [
                    'name' => 'Demo Org Admin',
                    'password' => 'password',
                    'role' => User::ROLE_ORG_ADMIN,
                    'organization_id' => $council->id,
                ],
            );
        }
    }
}
