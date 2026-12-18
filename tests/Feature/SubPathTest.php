<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SubPathTest extends TestCase
{
    public function test_links_respect_a_sub_path(): void
    {
        $this->markTestIncomplete('Needs the public layout.');

        URL::forceRootUrl('https://example.test/avoidulez');
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('content="https://example.test/avoidulez"', $html);
        $this->assertStringNotContainsString('href="/about"', $html);
    }
}
