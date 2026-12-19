<?php

namespace Tests\Unit;

use App\Services\Groups\GroupUpdateParser;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GroupUpdateParserTest extends TestCase
{
    private function parser(): GroupUpdateParser
    {
        return app(GroupUpdateParser::class);
    }

    public function test_a_painted_camera(): void
    {
        $mentions = $this->parser()->parse('#1234 painted over, not looking right');

        $this->assertCount(1, $mentions);
        $this->assertSame(1234, $mentions[0]->ref);
        $this->assertSame('obscured', $mentions[0]->status?->value);
        $this->assertNull($mentions[0]->observedAt);
    }

    public function test_the_last_status_word_wins(): void
    {
        $mentions = $this->parser()->parse('Camera no. 5678 is gone, cabinet cut in half');

        $this->assertCount(1, $mentions);
        $this->assertSame(5678, $mentions[0]->ref);
        $this->assertSame('destroyed', $mentions[0]->status?->value);
    }

    public function test_two_cameras_in_one_text(): void
    {
        $mentions = $this->parser()->parse('#12 live, #13 missing');

        $this->assertCount(2, $mentions);
        $this->assertSame([12, 13], array_map(fn ($m) => $m->ref, $mentions));
        $this->assertSame(['live', 'destroyed'], array_map(fn ($m) => $m->status?->value, $mentions));
    }

    public function test_negated_words_are_left_out(): void
    {
        $mentions = $this->parser()->parse('#31 is not missing, just hidden behind a sign');

        $this->assertCount(1, $mentions);
        $this->assertSame(31, $mentions[0]->ref);
        $this->assertNull($mentions[0]->status);
    }

    public function test_coordinates_come_from_a_map_link(): void
    {
        $mentions = $this->parser()->parse('New camera! https://www.google.com/maps/@51.5074,-0.1278,17z');

        $this->assertCount(1, $mentions);
        $this->assertNull($mentions[0]->ref);
        $this->assertSame(51.5074, $mentions[0]->lat);
        $this->assertSame(-0.1278, $mentions[0]->lng);
        $this->assertNull($mentions[0]->status);
    }

    public function test_coordinates_outside_the_area_are_ignored(): void
    {
        $this->assertSame([], $this->parser()->parse('52.98, -1.20 somewhere far away'));
    }

    public function test_numeric_dates(): void
    {
        $mentions = $this->parser()->parse('12/05/25 #456 repainted');

        $this->assertCount(1, $mentions);
        $this->assertSame('2025-05-12', $mentions[0]->observedAt?->toDateString());
        $this->assertSame('obscured', $mentions[0]->status?->value);
    }

    public function test_relative_days_resolve_against_the_post_date(): void
    {
        $mentions = $this->parser()->parse('seen yesterday', Carbon::parse('2026-12-19'));

        $this->assertCount(1, $mentions);
        $this->assertSame('2026-12-18', $mentions[0]->observedAt?->toDateString());
    }

    public function test_chatter_says_nothing(): void
    {
        $this->assertSame([], $this->parser()->parse('Great group, lots of useful info!'));
    }

    public function test_coordinates_pair_with_the_words_beside_them(): void
    {
        $mentions = $this->parser()->parse('Two new ones today: 51.5012,-0.1234 painted and 51.4612,-0.0912 missing');

        $this->assertCount(2, $mentions);
        $this->assertSame([51.5012, 51.4612], array_map(fn ($m) => $m->lat, $mentions));
        $this->assertSame(['obscured', 'destroyed'], array_map(fn ($m) => $m->status?->value, $mentions));
    }

    public function test_still_there_is_a_mention_without_a_state(): void
    {
        $mentions = $this->parser()->parse('Still there as far as I can tell');

        $this->assertCount(1, $mentions);
        $this->assertNull($mentions[0]->ref);
        $this->assertNull($mentions[0]->status);
        $this->assertStringContainsString('Still there', $mentions[0]->excerpt);
    }

    public function test_the_excerpt_carries_the_camera_number(): void
    {
        $mentions = $this->parser()->parse('Well, #77 has been painted over by the council at last');

        $this->assertStringContainsString('#77', $mentions[0]->excerpt);
    }
}
