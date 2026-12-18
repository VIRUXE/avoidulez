<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\TestCase;

class SocialSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.google.client_id' => 'g', 'services.google.client_secret' => 'g',
            'services.facebook.client_id' => 'f', 'services.facebook.client_secret' => 'f',
        ]);
    }

    private function fake(string $provider, string $id, ?string $email, array $raw = []): void
    {
        $user = (new SocialUser)->setRaw($raw + ($provider === 'google' ? ['email_verified' => true] : []))->map([
            'id' => $id, 'name' => 'Sam Driver', 'email' => $email, 'avatar' => 'https://img.example/a.png',
        ]);
        Socialite::fake($provider, $user);
    }

    public function test_first_sign_in_creates_a_user_and_logs_in(): void
    {
        $this->fake('google', 'g-1', 'sam@example.com');

        $this->get(route('auth.callback', 'google'))->assertRedirect(route('planner'));

        $user = User::sole();
        $this->assertSame('Sam Driver', $user->name);
        $this->assertSame('sam@example.com', $user->email);
        $this->assertSame('https://img.example/a.png', $user->avatar_url);
        $this->assertSame('user', $user->role);
        $this->assertFalse($user->isAdmin());
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);
    }

    public function test_second_provider_with_the_same_email_joins_the_same_user(): void
    {
        $this->fake('google', 'g-1', 'sam@example.com');
        $this->get(route('auth.callback', 'google'));
        auth()->logout();

        $this->fake('facebook', 'f-9', 'sam@example.com');
        $this->get(route('auth.callback', 'facebook'));

        $this->assertSame(1, User::count());
        $this->assertSame(2, SocialAccount::count());
        $this->assertAuthenticatedAs(User::sole());
    }

    public function test_no_email_creates_a_separate_user_and_never_merges(): void
    {
        $this->fake('facebook', 'f-1', null);
        $this->get(route('auth.callback', 'facebook'))->assertRedirect(route('planner'));
        auth()->logout();

        $this->fake('facebook', 'f-2', null);
        $this->get(route('auth.callback', 'facebook'));

        $this->assertSame(2, User::count());
        $this->assertSame([null, null], User::pluck('email')->all());
        $this->assertSame(2, SocialAccount::count());
    }

    public function test_unverified_google_email_is_not_used_to_join_accounts(): void
    {
        $existing = User::factory()->create(['email' => 'sam@example.com']);

        $this->fake('google', 'g-7', 'sam@example.com', ['email_verified' => false]);
        $this->get(route('auth.callback', 'google'));

        $this->assertSame(2, User::count());
        $this->assertNull(User::where('id', '!=', $existing->id)->sole()->email);
    }

    public function test_repeat_sign_in_reuses_the_account(): void
    {
        $this->fake('google', 'g-1', 'sam@example.com');
        $this->get(route('auth.callback', 'google'));
        auth()->logout();
        $this->get(route('auth.callback', 'google'));

        $this->assertSame(1, User::count());
        $this->assertSame(1, SocialAccount::count());
    }

    public function test_unknown_provider_is_not_found(): void
    {
        $this->get('/auth/twitter/redirect')->assertNotFound();
        $this->get('/auth/twitter/callback')->assertNotFound();
    }

    public function test_redirect_goes_to_the_provider(): void
    {
        $this->fake('google', 'g-1', 'sam@example.com');

        $this->get(route('auth.redirect', 'google'))->assertRedirect();
    }

    public function test_a_failed_callback_returns_to_sign_in_with_a_message(): void
    {
        // No fake and no credentials: the provider call throws.
        $this->get(route('auth.callback', 'google').'?error=access_denied')
            ->assertRedirect(route('sign-in'))
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_a_banned_user_can_still_sign_in(): void
    {
        $user = User::factory()->banned()->create(['email' => 'sam@example.com']);
        $this->fake('google', 'g-1', 'sam@example.com');

        $this->get(route('auth.callback', 'google'));

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->isBanned());
    }

    public function test_sign_out_logs_out(): void
    {
        $this->actingAs(User::factory()->create())->post(route('sign-out'))->assertRedirect(route('planner'));
        $this->assertGuest();
    }

    public function test_sign_in_page_offers_both_providers(): void
    {
        $this->get(route('sign-in'))->assertOk()
            ->assertSee(route('auth.redirect', 'google'))
            ->assertSee(route('auth.redirect', 'facebook'));
    }

    public function test_an_admin_account_is_never_joined_by_email(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'boss@example.com']);

        $this->fake('facebook', 'f-evil', 'boss@example.com');
        $this->get(route('auth.callback', 'facebook'))->assertRedirect();

        $this->assertSame(2, User::count());
        $this->assertFalse(auth()->user()->is($admin));
        $this->assertFalse(auth()->user()->isAdmin());
        $this->assertSame(0, $admin->socialAccounts()->count());
    }
}
