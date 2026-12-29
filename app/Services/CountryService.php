<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Country;
use App\Models\NisabRate;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Adds countries and controls when money may start to move in them. */
class CountryService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * What a country still needs before it can open.
     *
     * @return array{main_organization: ?string, has_nisab: bool, admins: int, payment_methods: array<int, string>, can_open: bool}
     */
    public function checklist(Country $country): array
    {
        $main = Organization::acrossCountries()->where('country_code', $country->code)
            ->where('is_default_recipient', true)->active()->value('name');
        $hasNisab = NisabRate::acrossCountries()->where('country_code', $country->code)
            ->forCurrency($country->currency)->active()->exists();

        return [
            'main_organization' => $main,
            'has_nisab' => $hasNisab,
            'admins' => User::query()->where('country_code', $country->code)->where('role', User::ROLE_COUNTRY_ADMIN)->count(),
            'payment_methods' => $country->onlinePaymentMethods(),
            'can_open' => $main !== null && $hasNisab,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function create(array $data, User $owner): Country
    {
        $country = Country::create($data + ['status' => Country::STATUS_PREPARING]);
        $this->audit->log('country.created', $country, actor: $owner, new: ['name' => $country->name, 'currency' => $country->currency]);

        return $country;
    }

    public function changeStatus(Country $country, string $status, User $owner): Country
    {
        if ($status === Country::STATUS_OPEN && ! $this->checklist($country)['can_open']) {
            throw new DomainException('Choose a main organization and set the Nisab before opening this country.');
        }

        $old = ['status' => $country->status];
        $country->update(['status' => $status, 'opened_at' => $country->opened_at ?? ($status === Country::STATUS_OPEN ? now() : null)]);
        $this->audit->log('country.status_changed', $country, $old, ['status' => $status], $owner);

        return $country;
    }

    /** @param  array{food: string, kg_per_person: numeric, price_per_person: numeric|null}  $terms */
    public function setFitrTerms(Country $country, array $terms, User $admin): Country
    {
        $fields = ['fitr_food', 'fitr_kg_per_person', 'fitr_price_per_person'];
        $old = $country->only($fields);
        $country->update(array_combine($fields, [$terms['food'], $terms['kg_per_person'], $terms['price_per_person'] ?? null]));
        $this->audit->log('country.fitr_terms_changed', $country, $old, $country->only($fields), $admin);

        return $country;
    }

    /**
     * Appoint someone to run a country. They choose their own password from the
     * emailed link, so the owner never knows it.
     *
     * @param  array{name: string, email: string}  $data
     */
    public function inviteAdmin(Country $country, array $data, User $owner): User
    {
        $admin = User::create($data + [
            'password' => Str::random(40),
            'role' => User::ROLE_COUNTRY_ADMIN,
            'country_code' => $country->code,
        ]);
        $this->audit->log('country.admin_invited', $admin, actor: $owner, new: ['name' => $admin->name]);
        Password::sendResetLink(['email' => $admin->email]);

        return $admin;
    }

    /** The organization that receives undirected gifts in its country. */
    public function makeMain(Organization $organization, User $owner): Organization
    {
        if ($organization->status !== Organization::STATUS_ACTIVE) {
            throw new DomainException('Approve this organization before making it the main one.');
        }

        return DB::transaction(function () use ($organization, $owner) {
            $others = Organization::acrossCountries()->where('country_code', $organization->country_code)
                ->where('is_default_recipient', true)->whereKeyNot($organization->id);
            $previous = (clone $others)->value('name');
            $others->update(['is_default_recipient' => false]);
            $organization->update(['is_default_recipient' => true]);
            $this->audit->log('organization.made_main', $organization, ['main' => $previous], ['main' => $organization->name], $owner, $organization->id);

            return $organization;
        });
    }
}
