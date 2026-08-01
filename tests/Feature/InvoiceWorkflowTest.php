<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\InvoiceSeries;
use App\Models\InvoiceTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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
        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'submit',
        ])->assertRedirect(route('invoices.index'))
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Draft created in Facturează'));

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
                && $variables['documentPositions'][0]['description'] === 'Monthly consulting'
                && $variables['documentPositions'][0]['price'] === '1250.00';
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

            return str_contains($request->data()['query'], 'updateInvoice')
                && $variables['id'] === 'INV-DRAFT'
                && $variables['documentState'] === 'open'
                && ! array_key_exists('efacturaSubmitProperties', $variables);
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
                    'data' => ['updateInvoice' => ['id' => 'INV-DRAFT', 'documentState' => 'open']],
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
        $this->assertSame(1, $updateCalls);
        $this->assertSame(1, $submitCalls);

        $this->actingAs($user)
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertSee('Emitted · SPV retry needed')
            ->assertSee('Retry SPV submission');

        $this->actingAs($user)->post(route('invoices.emit', $invoice));
        $this->assertSame(1, $updateCalls);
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
            ->assertSee('Emit + send to SPV');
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

        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'factureaza_series_id' => 'HOS-2027',
            'action' => 'submit',
        ])->assertRedirect(route('invoices.index'))
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'automatically changed'));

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
            'vat_type' => '2',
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
            'vat_type' => '2',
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
}
