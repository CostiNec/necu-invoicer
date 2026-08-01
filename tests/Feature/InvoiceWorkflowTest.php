<?php

namespace Tests\Feature;

use App\Models\Company;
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
        ])->assertRedirect(route('account'));

        $this->assertDatabaseHas('companies', [
            'user_id' => $user->id,
            'name' => 'Acme SRL',
            'factureaza_client_id' => '1064116438',
        ]);
    }

    public function test_a_user_can_create_one_invoice_template_per_company(): void
    {
        [$user, $company] = $this->company();

        $this->actingAs($user)->put(route('companies.template.update', $company), $this->templateData())
            ->assertRedirect(route('account'));

        $this->actingAs($user)->put(route('companies.template.update', $company), [
            ...$this->templateData(),
            'description' => 'Updated services',
        ])->assertRedirect(route('account'));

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
            ->assertSee('Create in Facturează');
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
        ])->assertRedirect(route('account'));

        $invoice = $user->invoices()->firstOrFail();

        $this->assertSame('draft', $invoice->status);
        $this->assertTrue($invoice->send_email_requested);
        $this->assertSame('annex.pdf', $invoice->annex_original_name);
        Storage::disk('local')->assertExists($invoice->annex_path);
    }

    public function test_submitting_an_invoice_uses_the_graphql_api_and_stores_the_external_id(): void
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
        ])->assertRedirect(route('account'));

        $this->assertDatabaseHas('invoices', [
            'company_id' => $company->id,
            'factureaza_invoice_id' => 'INV-987',
            'status' => 'submitted',
        ]);

        Http::assertSent(function ($request): bool {
            $variables = $request->data()['variables'];

            return $request->url() === 'https://sandbox.factureaza.ro/graphql'
                && $variables['clientId'] === '1064116438'
                && $variables['documentSeriesId'] === '1061105506'
                && $variables['documentPositions'][0]['description'] === 'Monthly consulting'
                && $variables['documentPositions'][0]['price'] === '1250.00';
        });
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
        ])->assertRedirect(route('account'))->assertSessionHas('error', 'Invalid series');

        $this->assertDatabaseHas('invoices', [
            'company_id' => $company->id,
            'status' => 'failed',
            'submission_error' => 'Invalid series',
        ]);
    }

    public function test_users_cannot_open_another_users_company_workflow(): void
    {
        [$owner, $company] = $this->company(withTemplate: true);
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)
            ->get(route('companies.template.edit', $company))
            ->assertNotFound();

        $this->actingAs($otherUser)
            ->get(route('companies.invoices.create', $company))
            ->assertNotFound();
    }

    public function test_submitting_without_an_environment_api_key_keeps_a_failed_local_record(): void
    {
        config()->set('services.factureaza.api_key');
        [$user, $company] = $this->company(withTemplate: true);

        $this->actingAs($user)->post(route('companies.invoices.store', $company), [
            ...$this->invoiceData(),
            'action' => 'submit',
        ])->assertRedirect(route('account'))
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
}
