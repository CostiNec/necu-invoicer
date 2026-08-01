<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\InvoiceSeries;
use App\Services\Factureaza\FactureazaClient;
use App\Services\Factureaza\FactureazaException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FactureazaSyncController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        try {
            $data = (new FactureazaClient)->syncData();
        } catch (FactureazaException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $syncedAt = now();

        DB::transaction(function () use ($request, $data, $syncedAt): void {
            foreach ($data['clients'] as $client) {
                Company::query()->updateOrCreate(
                    [
                        'user_id' => $request->user()->id,
                        'factureaza_client_id' => $client['id'],
                    ],
                    [
                        'name' => $client['name'],
                        'email' => filled($client['email'] ?? null) ? $client['email'] : null,
                        'uid' => filled($client['uid'] ?? null) ? $client['uid'] : null,
                        'synced_at' => $syncedAt,
                    ],
                );
            }

            foreach ($data['invoiceSeries'] as $series) {
                InvoiceSeries::query()->updateOrCreate(
                    [
                        'user_id' => $request->user()->id,
                        'factureaza_series_id' => $series['id'],
                    ],
                    [
                        'prefix' => $series['prefix'],
                        'year' => $series['year'],
                        'separator' => $series['sepparator'],
                        'counter_current' => $series['counterCurrent'],
                        'synced_at' => $syncedAt,
                    ],
                );
            }
        });

        return redirect()->route('companies.index')->with(
            'success',
            'Synced '.count($data['clients']).' companies and '.count($data['invoiceSeries']).' invoice series from Facturează.',
        );
    }
}
