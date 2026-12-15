<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FinanceReportService;
use App\Services\OperationalReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReportController extends Controller
{
    public function __construct(
        private readonly OperationalReportService $operationalReportService,
        private readonly FinanceReportService $financeReportService
    ) {}

    public function operational(Request $request): JsonResponse
    {
        $report = $this->operationalReportService->getReport(
            $request->query('periode'),
            $request->filled('wilayah_id') ? (int) $request->query('wilayah_id') : null,
            $request->query('compare_periode')
        );

        return response()->json([
            'data' => $report,
        ]);
    }

    public function exportOperational(Request $request): Response
    {
        $result = $this->operationalReportService->exportReport(
            $request->query('periode'),
            $request->filled('wilayah_id') ? (int) $request->query('wilayah_id') : null,
            (string) $request->query('format', 'excel')
        );

        return response($result['content'], 200, [
            'Content-Type' => $result['mime'],
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
        ]);
    }

    public function finance(Request $request): JsonResponse
    {
        $report = $this->financeReportService->getFinanceReport(
            $request->only(['periode', 'start_date', 'end_date', 'status', 'paket_id'])
        );

        return response()->json([
            'data' => $report,
        ]);
    }

    public function exportFinance(Request $request): Response
    {
        $result = $this->financeReportService->exportFinance(
            $request->only(['periode', 'start_date', 'end_date', 'status', 'paket_id']),
            (string) $request->query('format', 'excel')
        );

        return response($result['content'], 200, [
            'Content-Type' => $result['mime'],
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
        ]);
    }

    public function regional(Request $request): JsonResponse
    {
        $report = $this->financeReportService->getRegionalAnalysis(
            $request->only(['wilayah_id', 'periode'])
        );

        return response()->json([
            'data' => $report,
        ]);
    }

    public function exportRegional(Request $request): Response
    {
        $result = $this->financeReportService->exportRegional(
            $request->only(['wilayah_id', 'periode'])
        );

        return response($result['content'], 200, [
            'Content-Type' => $result['mime'],
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
        ]);
    }
}
