<?php

namespace Tests\Feature;

use Tests\TestCase;

class SubPathTest extends TestCase
{
    /** The request nginx sends when the site lives at https://example.test/avoidulez/. */
    private function getUnderSubPath(string $path)
    {
        // The test client trims a trailing slash, which would turn the home page
        // into "/avoidulez" (nginx redirects that to "/avoidulez/" in real use).
        $path = $path === '/' ? '/?home' : $path;

        return $this->call('GET', 'https://example.test/avoidulez'.$path, server: [
            'SCRIPT_NAME' => '/avoidulez/index.php',
            'SCRIPT_FILENAME' => public_path('index.php'),
        ]);
    }

    public function test_links_respect_a_sub_path(): void
    {
        $html = $this->getUnderSubPath('/')->assertOk()->getContent();

        $this->assertStringContainsString('content="https://example.test/avoidulez"', $html);
        $this->assertStringNotContainsString('href="/about"', $html);
        $this->assertStringContainsString('href="https://example.test/avoidulez/about"', $html);
        $this->assertStringContainsString('data-cameras-url="https://example.test/avoidulez/api/cameras"', $html);
        $this->assertStringContainsString('data-graph-manifest-url="https://example.test/avoidulez/graph/manifest.json"', $html);
    }

    public function test_other_pages_resolve_under_the_sub_path(): void
    {
        $this->getUnderSubPath('/about')->assertOk();
        config(['services.google.client_id' => 'g', 'services.google.client_secret' => 'g']);
        $this->getUnderSubPath('/sign-in')->assertOk()
            ->assertSee('https://example.test/avoidulez/auth/google/redirect');
    }
}
