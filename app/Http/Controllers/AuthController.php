<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Laravel\Socialite\Contracts\User as SocialUser;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class AuthController extends Controller
{
    public function show(): View
    {
        return view('sign-in', [
            'localSignIn' => LocalAuthController::isAllowed(),
            'providers' => array_filter(
                ['google' => 'Google', 'facebook' => 'Facebook'],
                fn (string $provider) => $this->isSetUp($provider) && ! config("services.$provider.hidden"),
                ARRAY_FILTER_USE_KEY,
            ),
        ]);
    }

    /** A provider can be used once its keys are in the environment. */
    private function isSetUp(string $provider): bool
    {
        return filled(config("services.$provider.client_id")) && filled(config("services.$provider.client_secret"));
    }

    public function redirect(string $provider): SymfonyRedirect
    {
        abort_unless($this->isSetUp($provider), 404);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless($this->isSetUp($provider), 404);

        try {
            $social = Socialite::driver($provider)->user();
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('sign-in')
                ->with('error', 'We could not sign you in with '.ucfirst($provider).'. Try again.');
        }

        $user = DB::transaction(fn () => $this->resolveUser($provider, $social));

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('planner'));
    }

    public function signOut(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('planner');
    }

    private function resolveUser(string $provider, SocialUser $social): User
    {
        $account = SocialAccount::where('provider', $provider)
            ->where('provider_user_id', (string) $social->getId())
            ->first();
        if ($account) {
            return $account->user;
        }

        $email = $this->verifiedEmail($provider, $social);

        // The same verified email from another provider is the same person.
        // Without one, every provider account is its own user.
        $user = $email ? User::where('email', $email)->first() : null;
        if ($user?->isAdmin()) {
            // Never hand an admin account to a new sign-in on the strength of an
            // email address alone. The newcomer gets a separate, ordinary account.
            $user = null;
            $email = null;
        }
        $user ??= User::create([
            'name' => $social->getName() ?: $social->getNickname() ?: 'Driver',
            'email' => $email,
            'avatar_url' => $social->getAvatar(),
        ]);

        $user->socialAccounts()->create([
            'provider' => $provider,
            'provider_user_id' => (string) $social->getId(),
        ]);

        return $user;
    }

    private function verifiedEmail(string $provider, SocialUser $social): ?string
    {
        $email = strtolower(trim((string) $social->getEmail()));
        if ($email === '') {
            return null;
        }

        // Google says whether the address is verified; Facebook only returns verified ones.
        if ($provider === 'google') {
            $raw = method_exists($social, 'getRaw') ? $social->getRaw() : [];
            $verified = $raw['email_verified'] ?? $raw['verified_email'] ?? false;
            if (! filter_var($verified, FILTER_VALIDATE_BOOLEAN)) {
                return null;
            }
        }

        return $email;
    }
}
