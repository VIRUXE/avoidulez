<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalSignInTest extends TestCase
{
    use RefreshDatabase;

    private function environment(string $name): void
    {
        $this->app->detectEnvironment(fn () => $name);
        config(['auth.test_sign_in' => true]);
        // CSRF checks are only skipped automatically in the "testing" environment.
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
        ]);
    }

    public function test_local_environment_can_sign_in_as_test_admin_and_user(): void
    {
        $this->environment('local');

        $this->post(route('auth.local', 'admin'))->assertRedirect(route('planner'));
        $this->assertTrue(auth()->user()->isAdmin());
        auth()->logout();

        $this->post(route('auth.local', 'user'))->assertRedirect(route('planner'));
        $this->assertFalse(auth()->user()->isAdmin());
        $this->assertSame(2, User::count());

        auth()->logout();
        $this->post(route('auth.local', 'user'));
        $this->assertSame(2, User::count(), 'the same test user is reused');
    }

    public function test_local_sign_in_page_shows_the_test_buttons(): void
    {
        $this->environment('local');

        $this->get(route('sign-in'))->assertSee('Sign in as test user')->assertSee('Sign in as test admin');
    }

    public function test_other_environments_have_no_test_sign_in(): void
    {
        foreach (['production', 'staging', 'testing'] as $env) {
            $this->environment($env);

            $this->post('/auth/local/admin')->assertNotFound();
            $this->post('/auth/local/user')->assertNotFound();
            $this->get(route('sign-in'))->assertDontSee('test user')->assertDontSee('test admin');
        }
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_only_the_two_roles_exist(): void
    {
        $this->environment('local');

        $this->post('/auth/local/root')->assertNotFound();
    }

    public function test_a_local_site_without_the_switch_has_no_test_sign_in(): void
    {
        $this->environment('local');
        config(['auth.test_sign_in' => false]);

        $this->post('/auth/local/admin')->assertNotFound();
        $this->get(route('sign-in'))->assertDontSee('test admin');
        $this->assertSame(0, User::count());
    }
}
