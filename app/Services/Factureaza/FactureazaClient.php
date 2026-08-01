<?php

namespace App\Services\Factureaza;

use App\Models\Invoice;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class FactureazaClient
{
    /** @return list<array{id: string, companyName: string|null}> */
    public function account(): array
    {
        $data = $this->request(<<<'GRAPHQL'
            query Account {
                account {
                    id
                    companyName
                }
            }
            GRAPHQL);

        return $data['account'];
    }

    /** @return array{id: string} */
    public function createInvoice(Invoice $invoice): array
    {
        $data = $this->request(<<<'GRAPHQL'
            mutation CreateInvoice(
                $currency: String!
                $clientId: String
                $documentSeriesId: String
                $documentDate: String
                $dueDays: String
                $vatType: String
                $upperAnnotation: String
                $lowerAnnotation: String
                $documentPositions: [DocumentPositionAttributes!]!
            ) {
                createInvoice(
                    currency: $currency
                    clientId: $clientId
                    documentSeriesId: $documentSeriesId
                    documentDate: $documentDate
                    dueDays: $dueDays
                    vatType: $vatType
                    upperAnnotation: $upperAnnotation
                    lowerAnnotation: $lowerAnnotation
                    documentPositions: $documentPositions
                ) {
                    id
                }
            }
            GRAPHQL, [
            'currency' => $invoice->currency,
            'clientId' => $invoice->company->factureaza_client_id,
            'documentSeriesId' => $invoice->factureaza_series_id,
            'documentDate' => $invoice->document_date->format('Y-m-d'),
            'dueDays' => $invoice->due_days === null ? null : (string) $invoice->due_days,
            'vatType' => $invoice->vat_type,
            'upperAnnotation' => $invoice->upper_annotation,
            'lowerAnnotation' => $invoice->lower_annotation,
            'documentPositions' => [[
                'description' => $invoice->description,
                'unit' => $invoice->unit,
                'unitCount' => (string) $invoice->quantity,
                'price' => (string) $invoice->amount,
                'vat' => (string) $invoice->vat_rate,
                'productCode' => $invoice->product_code,
            ]],
        ]);

        return $data['createInvoice'];
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    private function request(string $query, array $variables = []): array
    {
        if (blank(config('services.factureaza.api_key'))) {
            throw new FactureazaException('Set FACTUREAZA_API_KEY in .env before submitting invoices.');
        }

        $payload = ['query' => $query];

        if ($variables !== []) {
            $payload['variables'] = $variables;
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withBasicAuth(config('services.factureaza.api_key'), 'x')
                ->timeout(20)
                ->post(config('services.factureaza.api_url'), $payload);
        } catch (ConnectionException $exception) {
            throw new FactureazaException('Could not connect to Facturează. The invoice remains saved locally.', previous: $exception);
        }

        if ($response->failed()) {
            throw new FactureazaException('Facturează returned HTTP '.$response->status().'. The invoice remains saved locally.');
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new FactureazaException('Facturează returned an invalid response. The invoice remains saved locally.');
        }

        if (! empty($payload['errors'])) {
            $message = collect($payload['errors'])
                ->pluck('message')
                ->filter()
                ->implode(' ');

            throw new FactureazaException($message ?: 'Facturează rejected the request.');
        }

        if (! isset($payload['data']) || ! is_array($payload['data'])) {
            throw new FactureazaException('Facturează did not return any data.');
        }

        return $payload['data'];
    }
}
