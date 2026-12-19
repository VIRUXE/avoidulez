<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenGraphTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/', '/about', '/privacy'];

    public function test_open_graph_tags_are_present_on_public_pages(): void
    {
        foreach (self::PAGES as $page) {
            $html = $this->get($page)->assertOk()->getContent();

            foreach (['og:type', 'og:site_name', 'og:title', 'og:description', 'og:url', 'og:locale',
                'og:image', 'og:image:width', 'og:image:height', 'og:image:type', 'og:image:alt'] as $property) {
                $this->assertNotNull($this->meta($html, 'property', $property), "$property missing on $page");
            }
            foreach (['twitter:card', 'twitter:title', 'twitter:description', 'twitter:image'] as $name) {
                $this->assertNotNull($this->meta($html, 'name', $name), "$name missing on $page");
            }
            $this->assertSame('website', $this->meta($html, 'property', 'og:type'));
            $this->assertSame('en_GB', $this->meta($html, 'property', 'og:locale'));
            $this->assertSame('summary_large_image', $this->meta($html, 'name', 'twitter:card'));
        }
    }

    public function test_home_page_has_a_share_title(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertSame('Avoid ULEZ – plan a London route that avoids known ULEZ cameras', $this->meta($html, 'property', 'og:title'));
    }

    public function test_inner_pages_use_their_page_title(): void
    {
        $this->assertStringStartsWith('About', $this->meta($this->get('/about')->getContent(), 'property', 'og:title'));
        $this->assertStringStartsWith('Privacy', $this->meta($this->get('/privacy')->getContent(), 'property', 'og:title'));
    }

    public function test_image_and_url_are_absolute(): void
    {
        $html = $this->get('/about')->getContent();

        $this->assertStringStartsWith('http', $this->meta($html, 'property', 'og:image'));
        $this->assertStringEndsWith('/og-image.png', $this->meta($html, 'property', 'og:image'));
        $this->assertSame($this->meta($html, 'property', 'og:image'), $this->meta($html, 'name', 'twitter:image'));
        $this->assertSame(url('/about'), $this->meta($html, 'property', 'og:url'));
        $this->assertSame('1200', $this->meta($html, 'property', 'og:image:width'));
        $this->assertSame('630', $this->meta($html, 'property', 'og:image:height'));
    }

    public function test_query_string_is_stripped_from_og_url(): void
    {
        $html = $this->get('/about?utm_source=facebook&fbclid=abc')->getContent();

        $this->assertSame(url('/about'), $this->meta($html, 'property', 'og:url'));
    }

    public function test_share_image_is_1200_by_630_and_small(): void
    {
        $path = public_path('og-image.png');

        $this->assertFileExists($path);
        $size = getimagesize($path);
        $this->assertSame([1200, 630], [$size[0], $size[1]]);
        $this->assertSame('image/png', $size['mime']);
        $this->assertLessThan(300 * 1024, filesize($path));
    }

    public function test_fb_app_id_only_appears_when_configured(): void
    {
        config(['services.facebook.client_id' => '']);
        $this->assertNull($this->meta($this->get('/')->getContent(), 'property', 'fb:app_id'));

        config(['services.facebook.client_id' => '123456789']);
        $this->assertSame('123456789', $this->meta($this->get('/')->getContent(), 'property', 'fb:app_id'));
    }

    private function meta(string $html, string $attr, string $key): ?string
    {
        $q = preg_quote($key, '#');
        if (preg_match('#<meta\s+'.$attr.'="'.$q.'"\s+content="([^"]*)"#', $html, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES);
        }

        return null;
    }

    public function test_the_share_image_alt_text_describes_the_logo(): void
    {
        $this->get('/')
            ->assertSee('a white route arrow curving over a red camera', false)
            ->assertDontSee('red camera dot', false);
    }
}
