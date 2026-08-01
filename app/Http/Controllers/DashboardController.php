<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $companies = $request->user()
            ->companies()
            ->with('invoiceTemplate')
            ->withCount('invoices')
            ->latest()
            ->get();

        $invoices = $request->user()
            ->invoices()
            ->with('company')
            ->latest()
            ->limit(8)
            ->get();

        $invoiceSeriesCount = $request->user()->invoiceSeries()->count();
        $lastSyncedAt = $request->user()->companies()->whereNotNull('synced_at')->max('synced_at');

        return view('account', compact('companies', 'invoices', 'invoiceSeriesCount', 'lastSyncedAt'));
    }
}
