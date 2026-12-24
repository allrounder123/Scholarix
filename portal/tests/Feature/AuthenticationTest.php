<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_login_and_registration_forms(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('name="email"', false)
            ->assertSee('name="_token"', false);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="password_confirmation"', false);
    }

    public function test_registration_persists_a_hashed_password_and_authenticates_the_user(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Scholar Student',
            'email' => 'STUDENT@example.com',
            'password' => 'secure-pass-123',
            'password_confirmation' => 'secure-pass-123',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('users', [
            'name' => 'Scholar Student',
            'email' => 'student@example.com',
        ]);

        $user = User::where('email', 'student@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secure-pass-123', $user->password));
        $this->assertNotSame('secure-pass-123', $user->password);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Your account has been created. Please log in to continue.');
        $this->post(route('login.store'), [
            'email' => 'student@example.com',
            'password' => 'secure-pass-123',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_registration_rejects_invalid_or_duplicate_details(): void
    {
        User::factory()->create(['email' => 'student@example.com']);

        $this->from(route('register'))
            ->post(route('register.store'), [
                'name' => '',
                'email' => 'STUDENT@example.com',
                'password' => 'short',
                'password_confirmation' => 'different',
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['name', 'email', 'password']);

        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    public function test_login_authenticates_valid_credentials_and_redirects_intended_url(): void
    {
        User::factory()->create([
            'email' => 'student@example.com',
            'password' => 'secure-pass-123',
        ]);

        $response = $this->get(route('saved'));
        $response->assertRedirect(route('login'));

        $response = $this->post(route('login.store'), [
            'email' => 'STUDENT@example.com',
            'password' => 'secure-pass-123',
        ]);

        $response->assertRedirect(route('saved'));
        $this->assertAuthenticated();
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'student@example.com',
            'password' => 'secure-pass-123',
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'student@example.com',
                'password' => 'incorrect-password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_uses_dashboard_as_the_default_and_rejects_external_intended_urls(): void
    {
        $user = User::factory()->create([
            'email' => 'student@example.com',
            'password' => 'secure-pass-123',
        ]);

        $this->withSession(['url.intended' => 'https://example.org/'])
            ->post(route('login.store'), [
                'email' => 'student@example.com',
                'password' => 'secure-pass-123',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_invalidates_the_authenticated_session(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('logout'))
            ->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_saved_and_admin_routes_require_authentication(): void
    {
        $this->get(route('saved'))->assertRedirect(route('login'));
        $this->get(route('admin'))->assertRedirect(route('login'));
    }
}
