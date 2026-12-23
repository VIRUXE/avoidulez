<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_PAGES = ['/', '/changes', '/about', '/privacy', '/do-i-need-to-avoid-ulez'];

    public function test_public_pages_are_indexable_with_canonical_and_description(): void
    {
        foreach (self::PUBLIC_PAGES as $page) {
            $html = $this->get($page.'?utm_source=x')->assertOk()->getContent();
            $this->assertStringContainsString('<meta name="robots" content="index,follow">', $html, $page);
            $this->assertStringContainsString('<link rel="canonical" href="'.url($page).'">', $html, $page);
            $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{40,160}">/', $html, $page);
        }
    }

    public function test_descriptions_and_titles_are_distinct(): void
    {
        $descriptions = [];
        $titles = [];
        foreach (self::PUBLIC_PAGES as $page) {
            $html = $this->get($page)->getContent();
            preg_match('/<meta name="description" content="([^"]*)"/', $html, $d);
            preg_match('/<title>(.*?)<\/title>/s', $html, $t);
            $descriptions[] = $d[1];
            $titles[] = $t[1];
        }
        $this->assertCount(count(self::PUBLIC_PAGES), array_unique($descriptions));
        $this->assertCount(count(self::PUBLIC_PAGES), array_unique($titles));
        $this->assertStringContainsString('ULEZ camera route planner', $titles[0]);
    }

    public function test_other_pages_are_noindex(): void
    {
        foreach (['/sign-in'] as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            $this->assertStringContainsString('<meta name="robots" content="noindex,nofollow">', $html, $page);
            $this->assertStringNotContainsString('index,follow', $html);
        }
    }

    public function test_home_page_has_json_ld_only_there(): void
    {
        $html = $this->get('/')->getContent();
        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $m);
        $this->assertNotEmpty($m);
        $data = json_decode($m[1], true);
        $this->assertNotNull($data);
        $types = array_column($data['@graph'], '@type');
        $this->assertContains('WebSite', $types);
        $this->assertContains('WebApplication', $types);
        $this->assertStringNotContainsString('aggregateRating', $m[1]);
        $this->assertStringContainsString('"price":"0"', str_replace(' ', '', $m[1]));

        $this->assertStringNotContainsString('application/ld+json', $this->get('/about')->getContent());
    }

    public function test_robots_txt(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));
        foreach (['/admin', '/auth', '/api', '/submissions', '/cameras', '/sign-in'] as $path) {
            $this->assertStringContainsString('Disallow: '.$path, $robots);
        }
        $this->assertStringContainsString('Sitemap: https://avoidulez.co.uk/sitemap.xml', $robots);
    }

    public function test_sitemap_lists_public_pages(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));
        $xml = $response->getContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        foreach (self::PUBLIC_PAGES as $page) {
            $this->assertStringContainsString('<loc>'.url($page).'</loc>', $xml);
        }
        $this->assertSame(count(self::PUBLIC_PAGES), substr_count($xml, '<loc>'));
    }

    public function test_public_pages_have_one_h1_and_lang(): void
    {
        foreach (self::PUBLIC_PAGES as $page) {
            $html = $this->get($page)->getContent();
            $this->assertSame(1, preg_match_all('/<h1[\s>]/', $html), $page);
            $this->assertStringContainsString('<html lang="en"', $html);
            preg_match_all('/<img\b[^>]*>/', $html, $imgs);
            foreach ($imgs[0] as $img) {
                $this->assertStringContainsString('alt=', $img, $page);
            }
        }
    }
}
