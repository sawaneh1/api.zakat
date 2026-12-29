<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\CurrentCountry;
use App\Http\Controllers\Controller;
use App\Http\Requests\CalculateZakatRequest;
use App\Http\Resources\NisabRateResource;
use App\Http\Resources\ZakatCalculationResource;
use App\Services\NisabService;
use App\Services\ZakatCalculatorService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ZakatController extends Controller
{
    public function __construct(
        private readonly ZakatCalculatorService $calculator,
        private readonly NisabService $nisab,
    ) {
    }

    /** Public: the active Nisab for a currency. */
    public function nisabCurrent(Request $request): NisabRateResource
    {
        $currency = strtoupper($request->query('currency', app(CurrentCountry::class)->country()->currency));

        return new NisabRateResource($this->nisab->activeRateOrFail($currency));
    }

    /** Works for guests (no token) or authenticated users. */
    public function calculate(CalculateZakatRequest $request): ZakatCalculationResource
    {
        $calculation = $this->calculator->calculateAndRecord(
            $request->validated(),
            $request->currency(),
            $request->user(),
            $request->input('guest_name'),
        );

        return new ZakatCalculationResource($calculation->load('nisabRate', 'items'));
    }

    /** Requires auth. */
    public function history(Request $request): AnonymousResourceCollection
    {
        $calculations = $request->user()->zakatCalculations()
            ->with('nisabRate', 'items')
            ->latest('created_at')
            ->paginate(20);

        return ZakatCalculationResource::collection($calculations);
    }
}
