<?php

namespace Tests\Feature;

use App\Models\AnnexTemplate;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceSeries;
use App\Models\InvoiceTemplate;
use App\Models\User;
use App\Services\Signatures\LocalPkcs11PdfSigner;
use App\Services\Signatures\PdfSignatureVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class InvoiceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_add_a_company_linked_to_a_factureaza_client(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('companies.store'), [
            'name' => 'Acme SRL',
            'factureaza_client_id' => '1064116438',
        ])->assertRedirect(route('companies.index'));

        $this->assertDatabaseHas('companies', [
            'user_id' => $user->id,
            'name' => 'Acme SRL',
            'factureaza_client_id' => '1064116438',
        ]);
    }

    public function test_a_user_can_sync_companies_and_invoice_series_from_factureaza(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');

        Http::fake([
            'https://sandbox.factureaza.ro/graphql' => Http::response([
                'data' => [
                    'clients' => [
                        ['id' => '1064116438', 'name' => 'Acme API SRL', 'email' => 'billing@acme.test', 'uid' => 'RO123'],
                        ['id' => '1064116436', 'name' => 'Second SRL', 'email' => null, 'uid' => 'RO456'],
                    ],
                    'invoiceSeries' => [
                        ['id' => '1061105506', 'prefix' => 'HOS', 'year' => '2027', 'counterCurrent' => 8, 'sepparator' => '-'],
                    ],
                ],
            ]),
        ]);

        [$user, $company] = $this->company(withTemplate: true);

        $this->actingAs($user)
            ->post(route('factureaza.sync'))
            ->assertRedirect(route('companies.index'))
            ->assertSessionHas('success', 'Synced 2 companies and 1 invoice series from Facturează.');

        $this->assertDatabaseCount('companies', 2);
        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'Acme API SRL',
            'email' => 'billing@acme.test',
            'uid' => 'RO123',
        ]);
        $this->assertDatabaseHas('invoice_templates', ['company_id' => $company->id]);
        $this->assertDatabaseHas('invoice_series', [
            'user_id' => $user->id,
            'factureaza_series_id' => '1061105506',
            'prefix' => 'HOS',
            'year' => '2027',
            'counter_current' => 8,
        ]);

        $this->actingAs($user)->post(route('factureaza.sync'));

        $this->assertDatabaseCount('companies', 2);
        $this->assertDatabaseCount('invoice_series', 1);
        Http::assertSent(fn ($request): bool => str_contains($request->data()['query'], 'invoiceSeries'));
    }

    public function test_synced_series_are_offered_on_the_template_form(): void
    {
        [$user, $company] = $this->company();
        InvoiceSeries::query()->create([
            'user_id' => $user->id,
            'factureaza_series_id' => 'SERIES-42',
            'prefix' => 'SRV',
            'year' => '2026',
            'counter_current' => 12,
            'synced_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('companies.template.edit', $company))
            ->assertOk()
            ->assertSee('SERIES-42')
            ->assertSee('SRV · 2026 · next #13');
    }

    public function test_a_user_can_create_one_invoice_template_per_company(): void
    {
        [$user, $company] = $this->company();

        $this->actingAs($user)->put(route('companies.template.update', $company), $this->templateData())
            ->assertRedirect(route('companies.index'));

        $this->actingAs($user)->put(route('companies.template.update', $company), [
            ...$this->templateData(),
            'description' => 'Updated services',
        ])->assertRedirect(route('companies.index'));

        $this->assertDatabaseCount('invoice_templates', 1);
        $this->assertDatabaseHas('invoice_templates', [
            'company_id' => $company->id,
            'description' => 'Updated services',
            'factureaza_series_id' => '1061105506',
        ]);
    }

    public function test_the_invoice_form_is_prefilled_from_the_company_template(): void
    {
        [$user, $company] = $this->company(withTemplate: true);

        $this->actingAs($user)
            ->get(route('companies.invoices.create', $company))
            ->assertOk()
            ->assertSee('Monthly consulting')
            ->assertSee('1061105506')
            ->assertSee('Create draft in Facturează');
    }

    public function test_the_invoice_form_prefers_the_same_series_prefix_for_the_document_year(): void
    {
        [$user, $company] = $this->company(withTemplate: true);
        $company->invoiceTemplate->update(['factureaza_series_id' => 'HOS-2027']);

        $this->createSeries($user, 'HOS-2027', 'HOS', '2027');
        $this->createSeries($user, 'HOS-2026', 'HOS', '2026');

        $this->actingAs($user)
            ->get(route('companies.invoices.create', $company))
            ->assertOk()
            ->assertViewHas('defaultSeriesId', 'HOS-2026');
    }

    public function test_an_invoice_can_be_saved_as_a_draft_with_annex_and_email_preference(): void
    {
        Storage::fake('local');
        [$user, $company] = $this->company(withTemplate: true);

        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'draft',
            'send_email_requested' => '1',
            'annex' => UploadedFile::fake()->create('annex.pdf', 120, 'application/pdf'),
        ])->assertRedirect(route('invoices.index'));

        $invoice = $user->invoices()->firstOrFail();

        $this->assertSame('draft', $invoice->status);
        $this->assertTrue($invoice->send_email_requested);
        $this->assertSame('annex.pdf', $invoice->annex_original_name);
        Storage::disk('local')->assertExists($invoice->annex_path);
    }

    public function test_creating_an_invoice_makes_a_factureaza_draft_and_stores_the_external_id(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');

        Http::fake([
            'https://sandbox.factureaza.ro/graphql' => Http::response([
                'data' => ['createInvoice' => ['id' => 'INV-987']],
            ]),
        ]);

        [$user, $company] = $this->company(withTemplate: true);
        $response = $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'submit',
        ]);

        $response->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Draft created in Facturează'));

        $invoice = $user->invoices()->firstOrFail();
        $response->assertRedirect(route('invoices.annex.review', $invoice));
        $this->assertDatabaseHas('invoices', [
            'company_id' => $company->id,
            'factureaza_invoice_id' => 'INV-987',
            'status' => 'factureaza_draft',
        ]);

        Http::assertSent(function ($request): bool {
            $variables = $request->data()['variables'];

            return $request->url() === 'https://sandbox.factureaza.ro/graphql'
                && $variables['clientId'] === '1064116438'
                && $variables['documentSeriesId'] === '1061105506'
                && $variables['documentState'] === 'draft'
                && $variables['vatType'] === '1'
                && $variables['documentPositions'][0]['description'] === 'Monthly consulting'
                && $variables['documentPositions'][0]['price'] === '1250.00'
                && $variables['documentPositions'][0]['vat'] === '21.00';
        });
    }

    public function test_a_factureaza_draft_can_be_emitted_and_sent_to_spv(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');
        config()->set('services.factureaza.efactura', [
            'invoice_type_code' => '380',
            'payment_method' => '30',
            'vat_type' => 'S',
            'unit_code' => 'H87',
        ]);

        Http::fake(function ($request) {
            if (str_contains($request->data()['query'], 'updateInvoice')) {
                return Http::response([
                    'data' => [
                        'updateInvoice' => [
                            'id' => 'INV-DRAFT',
                            'documentState' => 'open',
                            'vatType' => 1,
                            'vat' => 262.50,
                            'totalNoVat' => 1250.00,
                            'total' => 1512.50,
                        ],
                    ],
                ]);
            }

            if (str_contains($request->data()['query'], 'submitInvoiceEfacturaUbl')) {
                return Http::response([
                    'data' => [
                        'submitInvoiceEfacturaUbl' => [
                            'efacturaTransaction' => 'TRANSACTION-1',
                            'status' => 'processing',
                            'submissionIndex' => 'INDEX-1',
                        ],
                    ],
                ]);
            }

            return Http::response([
                'data' => [
                    'createInvoice' => ['id' => 'INV-DRAFT'],
                ],
            ]);
        });

        [$user, $company] = $this->company(withTemplate: true);
        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'submit',
        ]);

        $invoice = $user->invoices()->firstOrFail();

        $this->actingAs($user)
            ->post(route('invoices.emit', $invoice))
            ->assertRedirect(route('invoices.index'))
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'submitted to SPV'));

        $invoice->refresh();
        $this->assertSame('spv_submitted', $invoice->status);
        $this->assertNotNull($invoice->emitted_at);
        $this->assertSame('TRANSACTION-1', $invoice->spv_transaction);
        $this->assertSame('processing', $invoice->spv_status);
        $this->assertSame('INDEX-1', $invoice->spv_submission_index);
        $this->assertNotNull($invoice->spv_submitted_at);

        Http::assertSent(function ($request): bool {
            $variables = $request->data()['variables'];

            return str_contains($request->data()['query'], 'PrepareInvoiceVat')
                && $variables['id'] === 'INV-DRAFT'
                && $variables['vatType'] === '1'
                && ! array_key_exists('efacturaSubmitProperties', $variables);
        });

        Http::assertSent(function ($request): bool {
            $variables = $request->data()['variables'];

            return str_contains($request->data()['query'], 'mutation EmitInvoice')
                && $variables['id'] === 'INV-DRAFT'
                && $variables['documentState'] === 'open'
                && ! array_key_exists('vatType', $variables);
        });

        Http::assertSent(function ($request): bool {
            $variables = $request->data()['variables'];

            return str_contains($request->data()['query'], 'submitInvoiceEfacturaUbl')
                && $variables['id'] === 'INV-DRAFT'
                && $variables['invoiceTypeCode'] === '380'
                && $variables['paymentMethod'] === '30'
                && $variables['vatType'] === 'S'
                && $variables['unitMappings'][0] === [
                    'documentPositionUnits' => 'buc',
                    'documentPositionDescriptions' => 'H87',
                ];
        });
    }

    public function test_an_incorrect_factureaza_vat_total_stops_the_spv_submission(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');

        Http::fake(function ($request) {
            if (str_contains($request->data()['query'], 'updateInvoice')) {
                return Http::response([
                    'data' => ['updateInvoice' => [
                        'id' => 'INV-DRAFT',
                        'documentState' => 'open',
                        'vatType' => 1,
                        'vat' => 0,
                        'totalNoVat' => 1250.00,
                        'total' => 1250.00,
                    ]],
                ]);
            }

            return Http::response(['data' => ['createInvoice' => ['id' => 'INV-DRAFT']]]);
        });

        [$user, $company] = $this->company(withTemplate: true);
        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'submit',
        ]);
        $invoice = $user->invoices()->firstOrFail();

        $this->actingAs($user)
            ->post(route('invoices.emit', $invoice))
            ->assertRedirect(route('invoices.index'))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, '262.50 RON was expected')
                && str_contains($message, 'SPV submission was stopped'));

        $invoice->refresh();
        $this->assertSame('factureaza_draft', $invoice->status);
        $this->assertSame(0, Http::recorded(fn ($request): bool => str_contains($request->data()['query'], 'submitInvoiceEfacturaUbl'))->count());
    }

    public function test_a_failed_spv_request_keeps_the_emitted_invoice_retryable_without_reissuing_it(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');

        $updateCalls = 0;
        $submitCalls = 0;

        Http::fake(function ($request) use (&$submitCalls, &$updateCalls) {
            if (str_contains($request->data()['query'], 'updateInvoice')) {
                $updateCalls++;

                return Http::response([
                    'data' => ['updateInvoice' => [
                        'id' => 'INV-DRAFT',
                        'documentState' => 'open',
                        'vatType' => 1,
                        'vat' => 262.50,
                        'totalNoVat' => 1250.00,
                        'total' => 1512.50,
                    ]],
                ]);
            }

            if (str_contains($request->data()['query'], 'submitInvoiceEfacturaUbl')) {
                $submitCalls++;

                return Http::response(['errors' => [['message' => 'SPV integration is not active']]]);
            }

            return Http::response(['data' => ['createInvoice' => ['id' => 'INV-DRAFT']]]);
        });

        [$user, $company] = $this->company(withTemplate: true);
        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'submit',
        ]);
        $invoice = $user->invoices()->firstOrFail();

        $this->actingAs($user)
            ->post(route('invoices.emit', $invoice))
            ->assertRedirect(route('invoices.index'))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'SPV integration is not active'));

        $invoice->refresh();
        $this->assertSame('emitted', $invoice->status);
        $this->assertSame('SPV integration is not active', $invoice->submission_error);
        $this->assertNotNull($invoice->emitted_at);
        $this->assertSame(2, $updateCalls);
        $this->assertSame(1, $submitCalls);

        $this->actingAs($user)
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertSee('Emitted · SPV retry needed')
            ->assertSee('Retry SPV submission');

        $this->actingAs($user)->post(route('invoices.emit', $invoice));
        $this->assertSame(2, $updateCalls);
        $this->assertSame(2, $submitCalls);
    }

    public function test_the_emit_button_is_only_shown_for_factureaza_drafts(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');

        Http::fake([
            'https://sandbox.factureaza.ro/graphql' => Http::response([
                'data' => ['createInvoice' => ['id' => 'INV-DRAFT']],
            ]),
        ]);

        [$user, $company] = $this->company(withTemplate: true);
        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'submit',
        ]);

        $this->actingAs($user)
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertSee('Facturează draft')
            ->assertSeeText('Edit invoice & annex');
    }

    public function test_clicking_an_invoice_opens_the_invoice_and_annex_edit_page(): void
    {
        [$user, $company] = $this->company(withTemplate: true);
        $invoice = $user->invoices()->create([
            ...$this->invoiceData(),
            'company_id' => $company->id,
            'invoice_template_id' => $company->invoiceTemplate->id,
            'status' => 'draft',
        ]);

        $this->actingAs($user)
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertSee(route('invoices.edit', $invoice), false);

        $this->actingAs($user)
            ->get(route('invoices.edit', $invoice))
            ->assertOk()
            ->assertSeeText('Edit invoice data')
            ->assertSeeText('Save invoice changes')
            ->assertSee('value="Monthly consulting"', false);
    }

    public function test_invoice_changes_update_the_factureaza_draft_and_invalidate_the_signed_annex(): void
    {
        Storage::fake('local');
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');

        Http::fake([
            'https://sandbox.factureaza.ro/graphql' => Http::response([
                'data' => ['updateInvoice' => ['id' => 'INV-PDF']],
            ]),
        ]);

        [$user, $company] = $this->company(withTemplate: true);
        $invoice = $this->annexInvoice($user, $company);
        $unsignedPath = 'annexes/'.$user->id.'/unsigned/old.pdf';
        $signedPath = 'annexes/'.$user->id.'/signed/old.pdf';
        Storage::disk('local')->put($unsignedPath, '%PDF unsigned');
        Storage::disk('local')->put($signedPath, '%PDF signed');
        $invoice->update([
            'annex_unsigned_pdf_path' => $unsignedPath,
            'annex_unsigned_pdf_hash' => hash('sha256', '%PDF unsigned'),
            'annex_signed_pdf_path' => $signedPath,
            'annex_signature_status' => 'verified',
            'annex_signer_name' => 'Constantin Necula',
        ]);

        $this->actingAs($user)->put(route('invoices.update', $invoice), [
            ...$this->invoiceData(),
            'description' => 'Updated consulting work',
            'quantity' => '2',
            'amount' => '975.50',
            'send_email_requested' => '1',
        ])->assertRedirect(route('invoices.edit', $invoice));

        $invoice->refresh();
        $this->assertSame('Updated consulting work', $invoice->description);
        $this->assertSame('2.000', $invoice->quantity);
        $this->assertSame('975.50', $invoice->amount);
        $this->assertTrue($invoice->send_email_requested);
        $this->assertSame('unsigned', $invoice->annex_signature_status);
        $this->assertNull($invoice->annex_signed_pdf_path);
        $this->assertNull($invoice->annex_signer_name);
        Storage::disk('local')->assertMissing($unsignedPath);
        Storage::disk('local')->assertMissing($signedPath);

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return str_contains($data['query'], 'mutation UpdateInvoice')
                && $data['variables']['id'] === 'INV-PDF'
                && $data['variables']['documentPositions'][0]['description'] === 'Updated consulting work'
                && $data['variables']['documentPositions'][0]['unitCount'] === '2.000'
                && $data['variables']['documentPositions'][0]['price'] === '975.50';
        });
    }

    public function test_a_failed_factureaza_draft_update_keeps_the_local_invoice_unchanged(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');
        Http::fake([
            'https://sandbox.factureaza.ro/graphql' => Http::response([
                'errors' => [['message' => 'Draft is locked']],
            ]),
        ]);

        [$user, $company] = $this->company(withTemplate: true);
        $invoice = $this->annexInvoice($user, $company);

        $this->actingAs($user)->from(route('invoices.edit', $invoice))->put(route('invoices.update', $invoice), [
            ...$this->invoiceData(),
            'description' => 'Should not be saved',
        ])->assertRedirect(route('invoices.edit', $invoice))
            ->assertSessionHas('error', 'Draft is locked');

        $this->assertSame('Monthly consulting', $invoice->fresh()->description);
    }

    public function test_submitting_automatically_uses_the_same_prefix_series_for_the_invoice_year(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');

        Http::fake([
            'https://sandbox.factureaza.ro/graphql' => Http::response([
                'data' => ['createInvoice' => ['id' => 'INV-2026']],
            ]),
        ]);

        [$user, $company] = $this->company(withTemplate: true);
        $this->createSeries($user, 'HOS-2027', 'HOS', '2027');
        $this->createSeries($user, 'HOS-2026', 'HOS', '2026');

        $response = $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'factureaza_series_id' => 'HOS-2027',
            'action' => 'submit',
        ]);

        $response->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'automatically changed'));
        $invoice = $user->invoices()->firstOrFail();
        $response->assertRedirect(route('invoices.annex.review', $invoice));

        $this->assertDatabaseHas('invoices', [
            'company_id' => $company->id,
            'factureaza_series_id' => 'HOS-2026',
            'factureaza_invoice_id' => 'INV-2026',
        ]);

        Http::assertSent(fn ($request): bool => $request->data()['variables']['documentSeriesId'] === 'HOS-2026');
    }

    public function test_a_mismatched_series_is_rejected_locally_when_the_invoice_year_has_no_sibling(): void
    {
        Http::fake();

        [$user, $company] = $this->company(withTemplate: true);
        $this->createSeries($user, 'HOS-2027', 'HOS', '2027');

        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'factureaza_series_id' => 'HOS-2027',
            'action' => 'submit',
        ])->assertRedirect()
            ->assertSessionHasErrors('factureaza_series_id');

        $this->assertDatabaseCount('invoices', 0);
        Http::assertNothingSent();
    }

    public function test_graphql_errors_leave_a_failed_local_invoice_record(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');

        Http::fake([
            'https://sandbox.factureaza.ro/graphql' => Http::response([
                'errors' => [['message' => 'Invalid series']],
            ]),
        ]);

        [$user, $company] = $this->company(withTemplate: true);
        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'submit',
        ])->assertRedirect(route('invoices.index'))->assertSessionHas('error', 'Invalid series');

        $this->assertDatabaseHas('invoices', [
            'company_id' => $company->id,
            'status' => 'failed',
            'submission_error' => 'Invalid series',
        ]);
    }

    public function test_a_company_can_have_one_editable_annex_template(): void
    {
        [$user, $company] = $this->company();

        $data = $this->annexTemplateData();
        $this->actingAs($user)
            ->put(route('companies.annex-template.update', $company), $data)
            ->assertRedirect(route('companies.index'));

        $this->actingAs($user)
            ->put(route('companies.annex-template.update', $company), [
                ...$data,
                'payment_terms_days' => 10,
            ])
            ->assertRedirect(route('companies.index'));

        $this->assertDatabaseCount('annex_templates', 1);
        $template = $company->annexTemplate()->firstOrFail();
        $this->assertSame('PYN', $template->number_prefix);
        $this->assertSame(10, $template->payment_terms_days);

        $this->actingAs($user)
            ->get(route('companies.annex-template.edit', $company))
            ->assertOk()
            ->assertDontSee('Default task list')
            ->assertDontSee('default_tasks');

    }

    public function test_annex_tasks_can_be_imported_from_json_and_csv(): void
    {
        [$user, $company] = $this->company(withTemplate: true);
        $company->annexTemplate()->create($this->annexTemplateData());

        $this->actingAs($user)
            ->get(route('companies.invoices.create', $company))
            ->assertOk()
            ->assertSee('Import file')
            ->assertSee('Paste JSON')
            ->assertSee('.json,.csv,.xls,.xlsx', false);

        $this->actingAs($user)
            ->postJson(route('companies.annex-tasks.import', $company), [
                'tasks_json' => json_encode(['Pasted task one', ['task' => 'Pasted task two']], JSON_THROW_ON_ERROR),
            ])
            ->assertOk()
            ->assertJson([
                'tasks' => ['Pasted task one', 'Pasted task two'],
                'count' => 2,
            ]);

        $this->actingAs($user)
            ->postJson(route('companies.annex-tasks.import', $company), [
                'tasks_file' => UploadedFile::fake()->createWithContent(
                    'tasks.json',
                    json_encode(['tasks' => ['Implemented billing', ['description' => 'Tested SPV']]], JSON_THROW_ON_ERROR),
                ),
            ])
            ->assertOk()
            ->assertJson([
                'tasks' => ['Implemented billing', 'Tested SPV'],
                'count' => 2,
            ]);

        $this->actingAs($user)
            ->postJson(route('companies.annex-tasks.import', $company), [
                'tasks_file' => UploadedFile::fake()->createWithContent(
                    'tasks.csv',
                    "Task;Owner\nDesigned annex;Ana\nVerified signature;Mihai\n",
                ),
            ])
            ->assertOk()
            ->assertJson([
                'tasks' => ['Designed annex', 'Verified signature'],
                'count' => 2,
            ]);
    }

    public function test_annex_tasks_can_be_imported_from_an_excel_task_column(): void
    {
        [$user, $company] = $this->company(withTemplate: true);
        $company->annexTemplate()->create($this->annexTemplateData());

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Number', 'Description'],
            [1, 'Built invoice workflow'],
            [2, 'Reviewed annex PDF'],
        ]);
        $path = sys_get_temp_dir().'/annex-task-import-'.bin2hex(random_bytes(8)).'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        try {
            $this->actingAs($user)
                ->postJson(route('companies.annex-tasks.import', $company), [
                    'tasks_file' => new UploadedFile(
                        $path,
                        'tasks.xlsx',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        null,
                        true,
                    ),
                ])
                ->assertOk()
                ->assertJson([
                    'tasks' => ['Built invoice workflow', 'Reviewed annex PDF'],
                    'count' => 2,
                ]);
        } finally {
            @unlink($path);
        }
    }

    public function test_annex_task_import_rejects_files_without_tasks(): void
    {
        [$user, $company] = $this->company(withTemplate: true);
        $company->annexTemplate()->create($this->annexTemplateData());

        $this->actingAs($user)
            ->postJson(route('companies.annex-tasks.import', $company), [
                'tasks_file' => UploadedFile::fake()->createWithContent('tasks.json', '{"tasks":[]}'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tasks_file');
    }

    public function test_an_annex_is_snapshotted_previewed_and_confirmed_before_issuing(): void
    {
        config()->set('services.factureaza.api_key', 'secret-key');
        config()->set('services.factureaza.api_url', 'https://sandbox.factureaza.ro/graphql');

        Http::fake(function ($request) {
            if (str_contains($request->data()['query'], 'updateInvoice')) {
                return Http::response(['data' => ['updateInvoice' => [
                    'id' => 'INV-ANNEX',
                    'documentState' => 'open',
                    'vatType' => 1,
                    'vat' => 525.00,
                    'totalNoVat' => 2500.00,
                    'total' => 3025.00,
                ]]]);
            }

            if (str_contains($request->data()['query'], 'submitInvoiceEfacturaUbl')) {
                return Http::response(['data' => ['submitInvoiceEfacturaUbl' => [
                    'efacturaTransaction' => 'TRANSACTION-ANNEX',
                    'status' => 'processing',
                    'submissionIndex' => 'INDEX-ANNEX',
                ]]]);
            }

            return Http::response(['data' => ['createInvoice' => ['id' => 'INV-ANNEX']]]);
        });

        [$user, $company] = $this->company(withTemplate: true);
        $annexTemplate = AnnexTemplate::query()->create([
            'company_id' => $company->id,
            ...$this->annexTemplateData(),
        ]);

        $response = $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'quantity' => '2',
            'action' => 'submit',
            'annex_enabled' => '1',
            'annex_number' => 'PYN-10/2026',
            'annex_date' => '2026-08-02',
            'annex_tasks' => ['Implemented billing flow', 'Tested SPV submission'],
        ]);

        $invoice = $user->invoices()->firstOrFail();
        $response->assertRedirect(route('invoices.annex.review', $invoice));
        $this->assertTrue($invoice->annex_enabled);
        $this->assertSame($annexTemplate->id, $invoice->annex_template_id);
        $this->assertSame(['Implemented billing flow', 'Tested SPV submission'], $invoice->annex_tasks);
        $this->assertSame('NECU UP S.R.L.', $invoice->annex_template_snapshot['provider_name']);

        $this->actingAs($user)
            ->get(route('invoices.annex.review', $invoice))
            ->assertOk()
            ->assertSee('PYN-10/2026')
            ->assertSee('Implemented billing flow')
            ->assertSee('2.500,00 lei + TVA')
            ->assertSee('Emit + send to SPV');

        $this->actingAs($user)
            ->post(route('invoices.emit', $invoice))
            ->assertRedirect(route('invoices.annex.review', $invoice))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'confirm'));

        $this->assertSame('factureaza_draft', $invoice->fresh()->status);
        Http::assertSentCount(1);

        $this->actingAs($user)
            ->post(route('invoices.emit', $invoice), ['confirm_annex' => '1'])
            ->assertRedirect(route('invoices.annex.review', $invoice))
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'DigiSign'));

        $invoice->update(['annex_signature_status' => 'verified']);

        $this->actingAs($user)
            ->post(route('invoices.emit', $invoice), ['confirm_annex' => '1'])
            ->assertRedirect(route('invoices.index'));

        $invoice->refresh();
        $this->assertSame('spv_submitted', $invoice->status);
        $this->assertNotNull($invoice->annex_reviewed_at);
        Http::assertSentCount(4);
    }

    public function test_the_annex_pdf_can_be_downloaded_for_digisign_signing(): void
    {
        Storage::fake('local');
        [$user, $company] = $this->company(withTemplate: true);
        $invoice = $this->annexInvoice($user, $company);

        $this->assertStringNotContainsString(
            'Document ID:',
            view('invoices.annex-pdf', compact('invoice'))->render(),
        );

        $legacyPath = 'annexes/'.$user->id.'/unsigned/invoice-'.$invoice->id.'-annex.pdf';
        Storage::disk('local')->put($legacyPath, '%PDF legacy Document ID');
        $invoice->update([
            'annex_unsigned_pdf_path' => $legacyPath,
            'annex_unsigned_pdf_hash' => hash('sha256', '%PDF legacy Document ID'),
        ]);

        $response = $this->actingAs($user)->get(route('invoices.annex.pdf', $invoice));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $invoice->refresh();
        $this->assertNotNull($invoice->annex_unsigned_pdf_hash);
        $this->assertStringEndsWith('-annex-v2.pdf', $invoice->annex_unsigned_pdf_path);
        Storage::disk('local')->assertMissing($legacyPath);
        Storage::disk('local')->assertExists($invoice->annex_unsigned_pdf_path);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($invoice->annex_unsigned_pdf_path));
    }

    public function test_the_annex_can_be_signed_directly_with_the_local_usb_token(): void
    {
        Storage::fake('local');
        [$user, $company] = $this->company(withTemplate: true);
        $invoice = $this->annexInvoice($user, $company);

        $this->mock(LocalPkcs11PdfSigner::class, function ($mock): void {
            $mock->shouldReceive('sign')->once()->andReturnUsing(
                function (string $inputPath, string $outputPath, string $pin): array {
                    $this->assertSame('2468', $pin);
                    file_put_contents($outputPath, file_get_contents($inputPath)."\n% local DigiSign signature test");

                    return ['ok' => true];
                },
            );
        });
        $this->mock(PdfSignatureVerifier::class, function ($mock): void {
            $mock->shouldReceive('verify')->once()->andReturn([
                'signer_name' => 'Constantin Necula',
                'serial' => 'LOCAL123',
                'issuer' => 'CN=DigiSign Qualified CA',
                'valid_from' => Carbon::parse('2026-01-01'),
                'valid_to' => Carbon::parse('2027-01-01'),
            ]);
        });

        $this->actingAs($user)
            ->post(route('invoices.annex.signature.local', $invoice), ['token_pin' => '2468'])
            ->assertRedirect(route('invoices.annex.review', $invoice))
            ->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame('verified', $invoice->annex_signature_status);
        $this->assertSame('Constantin Necula', $invoice->annex_signer_name);
        $this->assertSame('anexa-PYN-10-2026-semnata.pdf', $invoice->annex_signed_pdf_original_name);
        Storage::disk('local')->assertExists($invoice->annex_signed_pdf_path);

        $this->actingAs($user)
            ->get(route('invoices.annex.review', $invoice))
            ->assertOk()
            ->assertSee('Sign with certificate')
            ->assertSee('Download')
            ->assertDontSee('Upload &amp; verify signature', false)
            ->assertDontSee('Choose File');
    }

    public function test_local_usb_signing_requires_the_token_pin(): void
    {
        Storage::fake('local');
        [$user, $company] = $this->company(withTemplate: true);
        $invoice = $this->annexInvoice($user, $company);

        $this->actingAs($user)
            ->post(route('invoices.annex.signature.local', $invoice))
            ->assertSessionHasErrors('token_pin');

        $this->assertNull(session()->getOldInput('token_pin'));
        $this->assertSame('unsigned', $invoice->fresh()->annex_signature_status);
    }

    public function test_a_verified_digisign_pdf_is_stored_privately_for_the_invoice_account(): void
    {
        Storage::fake('local');
        [$user, $company] = $this->company(withTemplate: true);
        $invoice = $this->annexInvoice($user, $company);
        $this->actingAs($user)->get(route('invoices.annex.pdf', $invoice));
        $invoice->refresh();
        $unsigned = Storage::disk('local')->get($invoice->annex_unsigned_pdf_path);
        $signed = $unsigned."\n% DigiSign incremental signature test";

        $this->mock(PdfSignatureVerifier::class, function ($mock): void {
            $mock->shouldReceive('verify')->once()->andReturn([
                'signer_name' => 'Constantin Necula',
                'serial' => 'ABC123',
                'issuer' => 'CN=DigiSign Qualified CA',
                'valid_from' => Carbon::parse('2026-01-01'),
                'valid_to' => Carbon::parse('2027-01-01'),
            ]);
        });

        $this->actingAs($user)->post(route('invoices.annex.signature.store', $invoice), [
            'signed_annex' => UploadedFile::fake()->createWithContent('anexa-semnata.pdf', $signed),
        ])->assertRedirect(route('invoices.annex.review', $invoice));

        $invoice->refresh();
        $this->assertSame('verified', $invoice->annex_signature_status);
        $this->assertSame('Constantin Necula', $invoice->annex_signer_name);
        $this->assertSame('digisign_usb', $invoice->annex_signature_provider);
        Storage::disk('local')->assertExists($invoice->annex_signed_pdf_path);

        $this->actingAs($user)
            ->get(route('invoices.annex.signature.download', $invoice))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_signed_pdf_from_another_annex_is_rejected(): void
    {
        Storage::fake('local');
        [$user, $company] = $this->company(withTemplate: true);
        $invoice = $this->annexInvoice($user, $company);
        $this->actingAs($user)->get(route('invoices.annex.pdf', $invoice));

        $this->actingAs($user)->post(route('invoices.annex.signature.store', $invoice), [
            'signed_annex' => UploadedFile::fake()->createWithContent('wrong.pdf', "%PDF-1.7\nAnother document"),
        ])->assertSessionHasErrors('signed_annex');

        $this->assertNull($invoice->fresh()->annex_signed_pdf_path);
    }

    public function test_invoice_annex_changes_do_not_modify_the_company_template(): void
    {
        [$user, $company] = $this->company(withTemplate: true);
        AnnexTemplate::query()->create([
            'company_id' => $company->id,
            ...$this->annexTemplateData(),
        ]);

        $invoice = $user->invoices()->create([
            ...$this->invoiceData(),
            'company_id' => $company->id,
            'invoice_template_id' => $company->invoiceTemplate->id,
            'annex_template_id' => $company->annexTemplate->id,
            'status' => 'factureaza_draft',
            'factureaza_invoice_id' => 'INV-EDIT',
            'annex_enabled' => true,
            'annex_number' => 'PYN-1/2026',
            'annex_date' => '2026-08-02',
            'annex_tasks' => ['Original task'],
            'annex_template_snapshot' => [
                'contract_number' => '6',
                'contract_date' => '2025-09-01',
                'provider_name' => 'NECU UP S.R.L.',
                'beneficiary_name' => 'Acme SRL',
                'payment_terms_days' => 5,
                'copies' => 2,
            ],
        ]);

        $this->actingAs($user)->put(route('invoices.annex.update', $invoice), [
            'annex_enabled' => '1',
            'annex_number' => 'PYN-2/2026',
            'annex_date' => '2026-08-03',
            'annex_tasks' => ['Invoice-specific task'],
            'contract_number' => '7',
            'contract_date' => '2025-09-02',
            'provider_name' => 'NECU UP S.R.L.',
            'beneficiary_name' => 'Acme SRL',
            'payment_terms_days' => '10',
            'copies' => '2',
        ])->assertRedirect(route('invoices.annex.review', $invoice));

        $this->assertSame(['Invoice-specific task'], $invoice->fresh()->annex_tasks);
        $this->assertSame(5, $company->annexTemplate->fresh()->payment_terms_days);
    }

    public function test_users_cannot_open_another_users_company_workflow(): void
    {
        Http::fake();
        [$owner, $company] = $this->company(withTemplate: true);
        $otherUser = User::factory()->create();
        $invoice = $owner->invoices()->create([
            ...$this->invoiceData(),
            'company_id' => $company->id,
            'invoice_template_id' => $company->invoiceTemplate->id,
            'factureaza_invoice_id' => 'PRIVATE-DRAFT',
            'status' => 'factureaza_draft',
        ]);

        $this->actingAs($otherUser)
            ->get(route('companies.template.edit', $company))
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->get(route('companies.invoices.create', $company))
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->get(route('companies.annex-template.edit', $company))
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->postJson(route('companies.annex-tasks.import', $company), [
                'tasks_file' => UploadedFile::fake()->createWithContent('tasks.json', '["Private task"]'),
            ])
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->get(route('invoices.annex.review', $invoice))
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->get(route('invoices.edit', $invoice))
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->put(route('invoices.update', $invoice), $this->invoiceData())
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->post(route('invoices.emit', $invoice))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_submitting_without_an_environment_api_key_keeps_a_failed_local_record(): void
    {
        config()->set('services.factureaza.api_key');
        [$user, $company] = $this->company(withTemplate: true);

        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'submit',
        ])->assertRedirect(route('invoices.index'))
            ->assertSessionHas('error', 'Set FACTUREAZA_API_KEY in .env before submitting invoices.');

        $this->assertDatabaseHas('invoices', [
            'company_id' => $company->id,
            'status' => 'failed',
        ]);
    }

    /** @return array{User, Company} */
    private function company(bool $withTemplate = false): array
    {
        $user = User::factory()->create();
        $company = Company::query()->create([
            'user_id' => $user->id,
            'name' => 'Acme SRL',
            'factureaza_client_id' => '1064116438',
        ]);

        if ($withTemplate) {
            InvoiceTemplate::query()->create([
                'company_id' => $company->id,
                ...$this->templateData(),
            ]);
        }

        return [$user, $company];
    }

    /** @return array<string, string> */
    private function templateData(): array
    {
        return [
            'currency' => 'RON',
            'factureaza_series_id' => '1061105506',
            'vat_type' => '1',
            'description' => 'Monthly consulting',
            'unit' => 'buc',
            'quantity' => '1',
            'vat_rate' => '21',
            'product_code' => 'CONSULT',
            'due_days' => '30',
            'upper_annotation' => 'Contract 42',
            'lower_annotation' => 'Thank you',
        ];
    }

    /** @return array<string, string> */
    private function invoiceData(): array
    {
        return [
            'document_date' => '2026-08-02',
            'currency' => 'RON',
            'factureaza_series_id' => '1061105506',
            'vat_type' => '1',
            'description' => 'Monthly consulting',
            'unit' => 'buc',
            'quantity' => '1',
            'amount' => '1250.00',
            'vat_rate' => '21',
            'product_code' => 'CONSULT',
            'due_days' => '30',
            'upper_annotation' => 'Contract 42',
            'lower_annotation' => 'Thank you',
        ];
    }

    /** @return array<string, mixed> */
    private function annexTemplateData(): array
    {
        return [
            'number_prefix' => 'PYN',
            'contract_number' => '6',
            'contract_date' => '2025-09-01',
            'provider_name' => 'NECU UP S.R.L.',
            'beneficiary_name' => 'Acme SRL',
            'payment_terms_days' => 5,
            'copies' => 2,
        ];
    }

    private function createSeries(User $user, string $id, string $prefix, string $year): InvoiceSeries
    {
        return InvoiceSeries::query()->create([
            'user_id' => $user->id,
            'factureaza_series_id' => $id,
            'prefix' => $prefix,
            'year' => $year,
            'counter_current' => 1,
            'synced_at' => now(),
        ]);
    }

    private function annexInvoice(User $user, Company $company): Invoice
    {
        $annexTemplate = AnnexTemplate::query()->create([
            'company_id' => $company->id,
            ...$this->annexTemplateData(),
        ]);

        return $user->invoices()->create([
            ...$this->invoiceData(),
            'company_id' => $company->id,
            'invoice_template_id' => $company->invoiceTemplate->id,
            'annex_template_id' => $annexTemplate->id,
            'factureaza_invoice_id' => 'INV-PDF',
            'status' => 'factureaza_draft',
            'annex_enabled' => true,
            'annex_number' => 'PYN-10/2026',
            'annex_date' => '2026-08-02',
            'annex_tasks' => ['Implemented billing flow', 'Tested SPV submission'],
            'annex_template_snapshot' => [
                'contract_number' => '6',
                'contract_date' => '2025-09-01',
                'provider_name' => 'NECU UP S.R.L.',
                'beneficiary_name' => 'Acme SRL',
                'payment_terms_days' => 5,
                'copies' => 2,
            ],
        ]);
    }
}
