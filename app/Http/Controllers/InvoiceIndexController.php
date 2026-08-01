<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceIndexController extends Controller
{
    public function __invoke(Request $request): View
    {
        $invoices = $request->user()
            ->invoices()
            ->with('company')
            ->latest()
            ->get();

        return view('invoices.index', compact('invoices'));
    }
}
