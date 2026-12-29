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
            'by_country' => $this->countryTotals(),
            'by_donation_type' => $this->groupedTotals('donation_type'),
            'by_recipient_type' => $this->groupedTotals('recipient_type'),
            'by_payment_method' => $this->groupedTotals('payment_method'),
            'by_day' => $this->dailyTotals(30),
        ];
    }

    /**
     * One row per country and currency. Amounts in different currencies must
     * never be added up, so the all-countries view should show these instead.
     *
     * @return array<int, array<string, mixed>>
     */
    private function countryTotals(): array
    {
        return Donation::completed()
            ->selectRaw('country_code, currency, count(*) as count, sum(amount) as amount')
            ->groupBy('country_code', 'currency')
            ->orderBy('country_code')
            ->get()
            ->map(fn ($row) => [
                'country_code' => $row->country_code,
                'currency' => $row->currency,
                'count' => (int) $row->count,
                'amount' => (string) $row->amount,
            ])
            ->all();
    }

    /**
     * Completed donation totals per day over the trailing window.
     *
     * @return array<int, array<string, mixed>>
     */
    private function dailyTotals(int $days): array
    {
        return Donation::completed()
            ->where('created_at', '>=', now()->subDays($days)->startOfDay())
            ->selectRaw('date(created_at) as day, count(*) as count, sum(amount) as amount')
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($row) => [
                'day' => (string) $row->day,
                'count' => (int) $row->count,
                'amount' => (string) $row->amount,
            ])
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function completedRows(): Collection
    {
        return Donation::completed()
            ->latest()
            ->get(['id', 'donation_type', 'recipient_type', 'payment_method', 'amount', 'currency', 'country_code', 'created_at']);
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
