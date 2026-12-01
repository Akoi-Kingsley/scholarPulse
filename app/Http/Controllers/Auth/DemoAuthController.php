<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DemoAuthController extends Controller
{
    public const DEMO_EMAIL = 'demo@scholarpulse.edu.gh';

    /**
     * Sign in directly as the pre-loaded demo student with 1 click.
     */
    public function login(Request $request): RedirectResponse
    {
        $demoUser = User::where('email', self::DEMO_EMAIL)->first();

        if (! $demoUser) {
            app(DatabaseSeeder::class)->run();
            $demoUser = User::where('email', self::DEMO_EMAIL)->firstOrFail();
        }

        Auth::login($demoUser, true);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
