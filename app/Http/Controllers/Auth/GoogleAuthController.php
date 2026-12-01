<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class GoogleAuthController extends Controller
{
    /**
     * Redirect the student to Google's OAuth consent screen.
     */
    public function redirect(): SymfonyRedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle the OAuth callback from Google.
     */
    public function callback(Request $request): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();

            $googleId = $googleUser->getId();
            $email = strtolower(trim((string) $googleUser->getEmail()));
            $name = trim((string) ($googleUser->getName() ?: $googleUser->getNickname() ?: 'ScholarPulse Student'));
            $avatarUrl = $googleUser->getAvatar();

            if ($email === '') {
                return redirect()
                    ->route('login')
                    ->with('error', 'Google did not provide an email address for your account. Please sign in with email instead.');
            }

            $user = User::query()
                ->where('google_id', $googleId)
                ->orWhere('email', $email)
                ->first();

            if ($user) {
                if (! $user->google_id) {
                    $user->google_id = $googleId;
                }

                if ($avatarUrl) {
                    $user->google_avatar_url = $avatarUrl;
                }

                if (! $user->email_verified_at) {
                    $user->email_verified_at = now();
                }

                $user->save();

                Auth::login($user, true);
                $request->session()->regenerate();

                return $user->onboarding_completed
                    ? redirect()->intended(route('dashboard'))
                    : redirect()->route('onboarding.show');
            }

            $user = new User([
                'name' => $name,
                'email' => $email,
                'google_id' => $googleId,
                'google_avatar_url' => $avatarUrl,
                'password' => null,
                'onboarding_completed' => false,
            ]);
            $user->email_verified_at = now();
            $user->save();

            Auth::login($user, true);
            $request->session()->regenerate();

            return redirect()->route('onboarding.show');
        } catch (\Throwable) {
            return redirect()
                ->route('login')
                ->with('error', 'Google sign-in was cancelled or could not be completed. Please try again.');
        }
    }
}
