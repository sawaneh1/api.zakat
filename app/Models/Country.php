<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    /** Being set up: people and organizations can join, but no money moves. */
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_OPEN = 'open';
    public const STATUS_PAUSED = 'paused';

    protected $primaryKey = 'code';
    protected $keyType = 'string';
    public $incrementing = false;

    // The same as the column defaults, so a country just created has them too.
    protected $attributes = ['fitr_food' => 'rice', 'fitr_kg_per_person' => '2.50'];

    protected $fillable = [
        'code', 'name', 'currency', 'phone_prefix', 'status', 'opened_at',
        'fitr_food', 'fitr_kg_per_person', 'fitr_price_per_person',
    ];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'fitr_kg_per_person' => 'decimal:2', 'fitr_price_per_person' => 'decimal:2'];
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /**
     * Online payment methods that work here. Set in config, not by admins: a
     * method listed by mistake would send money through another country's provider.
     *
     * @return array<int, string>
     */
    public function onlinePaymentMethods(): array
    {
        return (array) config("zakat.countries.{$this->code}.payment_methods", []);
    }

    /** Who sends mobile money payouts, or null when they are sent by hand. */
    public function payoutProvider(): ?string
    {
        return config("zakat.countries.{$this->code}.payout_provider");
    }
}
