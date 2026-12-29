<?php

namespace App\Services\Payouts;

use App\Models\Concerns\CountryScope;
use App\Models\Country;
use App\Models\Mosque;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A money recipient: an organization (the Council / general fund), a verified
 * mosque, or an approved seeker. Stored as payee_type + payee_id.
 */
final readonly class Payee
{
    public const ORGANIZATION = 'organization';
    public const MOSQUE = 'mosque';
    public const USER = 'user';

    public const TYPES = [self::ORGANIZATION, self::MOSQUE, self::USER];

    private const MODELS = [
        self::ORGANIZATION => Organization::class,
        self::MOSQUE => Mosque::class,
        self::USER => User::class,
    ];

    public function __construct(public string $type, public string $id)
    {
        if (! isset(self::MODELS[$type])) {
            throw new InvalidArgumentException("Unknown payee type [{$type}].");
        }
    }

    public static function of(Model $model): self
    {
        $type = array_search($model::class, self::MODELS, true);

        if ($type === false) {
            throw new InvalidArgumentException('Model ['.$model::class.'] cannot receive payouts.');
        }

        return new self($type, (string) $model->getKey());
    }

    public function key(): string
    {
        return $this->type.':'.$this->id;
    }

    public function model(): ?Model
    {
        return (self::MODELS[$this->type])::query()->withoutGlobalScope(CountryScope::class)->find($this->id);
    }

    public function countryCode(): ?string
    {
        return $this->model()?->getAttribute('country_code');
    }

    /** Balances and payouts are always in the payee's own currency. */
    public function currency(): string
    {
        return Country::query()->findOrFail($this->countryCode())->currency;
    }

    public function name(): string
    {
        $model = $this->model();

        return (string) ($model?->getAttribute('name') ?? 'Unknown');
    }

    /** Can this user manage the payee's payout accounts and request payouts? */
    public function isManagedBy(User $user): bool
    {
        if ($user->administers($this->countryCode())) {
            return true;
        }

        return match ($this->type) {
            self::USER => $user->id === $this->id,
            self::MOSQUE => Mosque::query()->whereKey($this->id)->where('user_id', $user->id)->exists(),
            self::ORGANIZATION => $user->isOrgAdmin() && $user->organization_id === $this->id,
        };
    }

    /**
     * Every payee the user controls (for "my balances").
     *
     * @return array<int, self>
     */
    public static function managedBy(User $user): array
    {
        $payees = [new self(self::USER, $user->id)];

        foreach (Mosque::query()->where('user_id', $user->id)->pluck('id') as $id) {
            $payees[] = new self(self::MOSQUE, $id);
        }

        if ($user->isOrgAdmin() && $user->organization_id) {
            $payees[] = new self(self::ORGANIZATION, $user->organization_id);
        }

        return $payees;
    }
}
