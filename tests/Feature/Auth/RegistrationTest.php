<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200)
            ->assertDontSee('Continue with Google')
            ->assertDontSee('Log in with Google')
            ->assertSee('Full Name')
            ->assertSee('Email Address')
            ->assertSee('Already have an account?')
            ->assertSee(route('login'));
    }

    public function test_login_screen_renders_standard_email_password_form_without_google_oauth(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200)
            ->assertDontSee('Continue with Google')
            ->assertDontSee('Log in with Google')
            ->assertSee("Don't have an account?", false)
            ->assertSee('Create a Student Account')
            ->assertSee(route('register'));
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('onboarding.show', absolute: false));

        $user = User::where('email', 'test@example.com')->firstOrFail();
        $this->assertFalse($user->onboarding_completed);
    }

    public function test_registration_rejects_passwords_shorter_than_8_characters(): void
    {
        $response = $this->post('/register', [
            'name' => 'Short Pass',
            'email' => 'short@example.com',
            'password' => '1234567',
            'password_confirmation' => '1234567',
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertGuest();
    }
}
