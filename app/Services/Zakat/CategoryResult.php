<?php

namespace App\Services\Zakat;

/**
 * Immutable result of a single zakat category calculation. Monetary/agricultural
 * categories carry a cash `dueAmount`; livestock carries an in-kind obligation
 * (`animalsDue` + `dueInKind`) plus an optional `cashEquivalent`.
 */
readonly class CategoryResult
{
    /**
     * @param  array<string, mixed>  $inputs
     */
    public function __construct(
        public string $category,
        public bool $meetsNisab,
        public array $inputs,
        public ?string $label = null,
        public ?string $ratePercent = null,
        public ?string $zakatableAmount = null,
        public ?string $dueAmount = null,
        public ?int $animalsDue = null,
        public ?string $dueInKind = null,
        public ?string $cashEquivalent = null,
    ) {
    }

    /** Cash this category contributes to the grand payable total. */
    public function payableContribution(): string
    {
        return $this->dueAmount ?? $this->cashEquivalent ?? '0';
    }

    /**
     * @return array<string, mixed>
     */
    public function toItemAttributes(): array
    {
        return [
            'category' => $this->category,
            'label' => $this->label,
            'inputs' => $this->inputs,
            'meets_nisab' => $this->meetsNisab,
            'rate_percent' => $this->ratePercent,
            'zakatable_amount' => $this->zakatableAmount,
            'due_amount' => $this->dueAmount,
            'animals_due' => $this->animalsDue,
            'due_in_kind' => $this->dueInKind,
            'cash_equivalent' => $this->cashEquivalent,
        ];
    }
}
