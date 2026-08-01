<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authentication_pages_are_available_to_guests(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
    }

    public function test_a_guest_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Ana Ionescu',
            'email' => 'ana@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('companies.index'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'ana@example.com']);
    }

    public function test_a_user_can_log_in_and_log_out(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('companies.index'));

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_account_page_requires_authentication(): void
    {
        $this->get('/account')->assertRedirect(route('login'));
    }

    public function test_account_redirects_to_the_companies_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/account')
            ->assertRedirect(route('companies.index'));
    }

    public function test_companies_and_invoices_have_separate_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('companies.index'))
            ->assertOk()
            ->assertSee('Company workspace')
            ->assertSee('Add a company')
            ->assertDontSee('All invoices');

        $this->actingAs($user)
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertSee('Invoice workspace')
            ->assertSee('All invoices')
            ->assertDontSee('Add a company');
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
