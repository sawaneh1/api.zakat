<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports)
    {
    }

    /** Totals by donation_type, recipient_type, and payment_method. */
    public function summary(): JsonResponse
    {
        return response()->json(['data' => $this->reports->summary()]);
    }

    /** CSV export of completed donations. */
    public function export(): StreamedResponse
    {
        $rows = $this->reports->completedRows();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'donation_type', 'recipient_type', 'payment_method', 'amount', 'currency', 'country', 'created_at']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->id, $row->donation_type, $row->recipient_type,
                    $row->payment_method, $row->amount, $row->currency, $row->country_code, $row->created_at,
                ]);
            }
            fclose($out);
        }, 'donations-report.csv', ['Content-Type' => 'text/csv']);
    }
}
