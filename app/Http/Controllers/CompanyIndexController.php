<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyIndexController extends Controller
{
    public function __invoke(Request $request): View
    {
        $companies = $request->user()
            ->companies()
            ->with(['invoiceTemplate', 'annexTemplate'])
            ->withCount('invoices')
            ->latest()
            ->get();

        $invoiceSeriesCount = $request->user()->invoiceSeries()->count();
        $lastSyncedAt = $request->user()->companies()->whereNotNull('synced_at')->max('synced_at');

        return view('companies.index', compact('companies', 'invoiceSeriesCount', 'lastSyncedAt'));
    }
}
