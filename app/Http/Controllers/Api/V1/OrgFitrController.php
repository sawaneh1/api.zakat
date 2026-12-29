<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Donation;
use App\Models\Organization;
use App\Services\Zakat\FitrZakatCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What an organization must buy and give out for people who paid it their Zakat al-Fitr. */
class OrgFitrController extends Controller
{
    /** Fitr is given around Ramadan only, so this holds one season and never two. */
    private const SEASON_DAYS = 180;

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->organization_id && ($user->isOrgAdmin() || $user->isCollector()), 403);
        $organization = Organization::acrossCountries()->findOrFail($user->organization_id);
        $country = Country::query()->findOrFail($organization->country_code);

        $total = Donation::acrossCountries()
            ->where('country_code', $organization->country_code)
            ->where('donation_type', Donation::TYPE_FITR)
            ->where('status', Donation::STATUS_COMPLETED)
            ->where('created_at', '>=', now()->subDays(self::SEASON_DAYS))
            ->where(fn ($q) => $q->where('organization_id', $organization->id)
                // Gifts that name no one go to the country's main organization.
                ->when($organization->is_default_recipient, fn ($q) => $q->orWhere('recipient_type', Donation::RECIPIENT_COUNCIL)))
            ->selectRaw('COUNT(*) AS gifts, COALESCE(SUM(fitr_people), 0) AS people, COALESCE(SUM(fitr_food_kg), 0) AS kg, COALESCE(SUM(amount), 0) AS amount')
            ->toBase()->first();

        return response()->json(['data' => [
            'gifts' => (int) $total->gifts,
            'people' => (int) $total->people,
            'food_kg' => FitrZakatCalculator::trim((string) $total->kg),
            'amount' => bcadd((string) $total->amount, '0', 2),
            'currency' => $country->currency,
            'food' => $country->fitr_food,
        ]]);
    }
}
