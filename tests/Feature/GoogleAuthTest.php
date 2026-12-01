<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    private function mockSocialiteGoogleUser(string $id, string $name, string $email, ?string $avatar): void
    {
        $socialiteUser = new SocialiteUser;
        $socialiteUser->id = $id;
        $socialiteUser->name = $name;
        $socialiteUser->email = $email;
        $socialiteUser->avatar = $avatar;

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    }

    public function test_login_and_register_views_display_continue_with_google_button(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Continue with Google')
            ->assertSee(route('auth.google'));

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Continue with Google')
            ->assertSee(route('auth.google'));
    }

    public function test_google_redirect_sends_guest_to_google_oauth(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $this->get(route('auth.google'))
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_new_google_user_is_created_with_null_password_and_redirected_to_onboarding(): void
    {
        $this->mockSocialiteGoogleUser(
            id: 'google-uid-12345',
            name: 'Ama Mensah',
            email: 'ama.mensah@ucc.edu.gh',
            avatar: 'https://lh3.googleusercontent.com/a/ama-photo'
        );

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('onboarding.show'));
        $this->assertAuthenticated();

        $user = User::where('email', 'ama.mensah@ucc.edu.gh')->firstOrFail();
        $this->assertSame('google-uid-12345', $user->google_id);
        $this->assertSame('https://lh3.googleusercontent.com/a/ama-photo', $user->google_avatar_url);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($user->onboarding_completed);
    }

    public function test_existing_user_by_email_links_google_id_and_redirects_to_dashboard(): void
    {
        $existing = User::factory()->create([
            'email' => 'kwame@scholarpulse.edu.gh',
            'google_id' => null,
            'onboarding_completed' => true,
        ]);

        $this->mockSocialiteGoogleUser(
            id: 'google-uid-999',
            name: 'Kwame Asante',
            email: 'kwame@scholarpulse.edu.gh',
            avatar: 'https://lh3.googleusercontent.com/a/kwame-photo'
        );

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($existing);

        $existing->refresh();
        $this->assertSame('google-uid-999', $existing->google_id);
        $this->assertSame('https://lh3.googleusercontent.com/a/kwame-photo', $existing->google_avatar_url);
    }

    public function test_cancelled_or_failed_google_callback_redirects_to_login_with_friendly_error(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andThrow(new \RuntimeException('Access denied'));
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_smart_avatar_url_priority_order(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('avatars/custom.png', 'fake-image-bytes');

        // 1. Uploaded local file (when present on disk) wins over Google avatar
        $userBoth = User::factory()->make([
            'avatar_path' => 'avatars/custom.png',
            'google_avatar_url' => 'https://lh3.googleusercontent.com/a/google.jpg',
        ]);
        $this->assertSame(asset('storage/avatars/custom.png'), $userBoth->avatar_url);

        // 2. Falls back to Google avatar when local file is missing (e.g., ephemeral filesystem redeploy)
        $userMissingLocalWithGoogle = User::factory()->make([
            'avatar_path' => 'avatars/missing-after-redeploy.png',
            'google_avatar_url' => 'https://lh3.googleusercontent.com/a/google.jpg',
        ]);
        $this->assertSame('https://lh3.googleusercontent.com/a/google.jpg', $userMissingLocalWithGoogle->avatar_url);

        // 3. Falls back to null (initials badge) when local file is missing and no Google avatar exists
        $userMissingLocalOnly = User::factory()->make([
            'avatar_path' => 'avatars/missing-after-redeploy.png',
            'google_avatar_url' => null,
        ]);
        $this->assertNull($userMissingLocalOnly->avatar_url);

        // 4. Falls back to Google avatar when no uploaded file exists
        $userGoogleOnly = User::factory()->make([
            'avatar_path' => null,
            'google_avatar_url' => 'https://lh3.googleusercontent.com/a/google.jpg',
        ]);
        $this->assertSame('https://lh3.googleusercontent.com/a/google.jpg', $userGoogleOnly->avatar_url);

        // 5. Returns null when neither exists (triggers Blade initials badge)
        $userInitials = User::factory()->make([
            'avatar_path' => null,
            'google_avatar_url' => null,
        ]);
        $this->assertNull($userInitials->avatar_url);
    }
}
