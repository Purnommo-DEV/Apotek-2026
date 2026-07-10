<?php

namespace App\Http\Controllers;

use App\Services\Master\ReportService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(ReportService $reportService): View
    {
        $reportService->markGenerated('dashboard.enterprise', request()->user());

        return view('dashboard');
    }
}
