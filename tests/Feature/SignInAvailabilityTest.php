<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignInAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function keys(?string $google, ?string $facebook): void
    {
        config([
            'services.google.client_id' => $google, 'services.google.client_secret' => $google,
            'services.facebook.client_id' => $facebook, 'services.facebook.client_secret' => $facebook,
        ]);
    }

    public function test_only_providers_with_keys_are_offered(): void
    {
        $this->keys('g-key', null);

        $this->get(route('sign-in'))
            ->assertOk()
            ->assertSee('Sign in with Google')
            ->assertDontSee('Sign in with Facebook')
            ->assertDontSee('not available yet');
    }

    public function test_with_no_keys_the_page_says_sign_in_is_not_available(): void
    {
        $this->keys(null, '');

        $this->get(route('sign-in'))
            ->assertOk()
            ->assertDontSee('Sign in with Google')
            ->assertDontSee('Sign in with Facebook')
            ->assertSee('Signing in is not available yet');
    }

    public function test_a_provider_without_keys_cannot_be_started_or_completed(): void
    {
        $this->keys(null, 'f-key');

        $this->get(route('auth.redirect', 'google'))->assertNotFound();
        $this->get(route('auth.callback', 'google'))->assertNotFound();
    }

    public function test_a_hidden_provider_is_not_offered_but_still_works_by_direct_link(): void
    {
        $this->keys('g-key', 'f-key');
        config(['services.facebook.hidden' => true]);

        $this->get(route('sign-in'))
            ->assertOk()
            ->assertSee('Sign in with Google')
            ->assertDontSee('Sign in with Facebook');

        $this->get(route('auth.redirect', 'facebook'))->assertRedirectContains('facebook.com');
    }
}
