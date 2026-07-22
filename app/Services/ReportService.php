<?php

namespace App\Services;

use App\Models\Donation;
use Illuminate\Support\Collection;

/**
 * Read-only reporting aggregations over completed donations. Kept out of the
 * controller so the controller only orchestrates.
 */
class ReportService
{
    /**
     * Totals grouped by donation_type, recipient_type, and payment_method.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'totals' => [
                'completed_count' => Donation::completed()->count(),
                'completed_amount' => (string) (Donation::completed()->sum('amount') ?? '0'),
            ],
            'by_donation_type' => $this->groupedTotals('donation_type'),
            'by_recipient_type' => $this->groupedTotals('recipient_type'),
            'by_payment_method' => $this->groupedTotals('payment_method'),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function completedRows(): Collection
    {
        return Donation::completed()
            ->latest()
            ->get(['id', 'donation_type', 'recipient_type', 'payment_method', 'amount', 'currency', 'created_at']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function groupedTotals(string $column): array
    {
        return Donation::completed()
            ->selectRaw("{$column} as key, count(*) as count, sum(amount) as amount")
            ->groupBy($column)
            ->get()
            ->map(fn ($row) => [
                'key' => $row->key,
                'count' => (int) $row->count,
                'amount' => (string) $row->amount,
            ])
            ->all();
    }
}
