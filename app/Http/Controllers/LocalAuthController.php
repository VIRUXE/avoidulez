<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Sign in as test user/admin" for development, so local work does not need
 * real Google or Facebook keys. Does nothing outside the local environment.
 */
class LocalAuthController extends Controller
{
    /** Only on a development machine, and only when switched on in .env. */
    public static function isAllowed(): bool
    {
        return app()->isLocal() && config('auth.test_sign_in') === true;
    }

    public function __invoke(Request $request, string $role): RedirectResponse
    {
        abort_unless(self::isAllowed(), 404);

        $user = User::firstOrCreate(
            ['email' => "test-{$role}@avoidulez.test"],
            ['name' => 'Test '.ucfirst($role)],
        );
        if ($user->role !== $role) {
            $user->role = $role;
            $user->save();
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('planner'));
    }
}
