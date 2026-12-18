<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MakeAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_promotes_an_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com']);

        $this->artisan('user:make-admin', ['email' => 'boss@example.com'])->assertSuccessful();

        $this->assertTrue($user->fresh()->isAdmin());
    }

    public function test_unknown_email_fails_with_a_message(): void
    {
        $this->artisan('user:make-admin', ['email' => 'nobody@example.com'])
            ->expectsOutputToContain('No user with email nobody@example.com')
            ->assertFailed();
    }
}
