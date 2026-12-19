<?php

namespace Tests\Feature;

use Tests\TestCase;

class BrandIconsTest extends TestCase
{
    public function test_every_icon_file_exists_at_its_size(): void
    {
        foreach (['icons/icon-32.png' => 32, 'icons/icon-180.png' => 180, 'icons/icon-192.png' => 192, 'icons/icon-512.png' => 512] as $file => $px) {
            $size = getimagesize(public_path($file));
            $this->assertSame([$px, $px], [$size[0], $size[1]], $file);
        }
        // An .ico file starts 00 00 01 00 and here holds three sizes.
        $ico = file_get_contents(public_path('favicon.ico'));
        $this->assertSame("\x00\x00\x01\x00\x03\x00", substr($ico, 0, 6));
    }

    public function test_pages_point_browsers_and_phones_at_the_icons(): void
    {
        $this->get('/about')->assertOk()
            ->assertSee('<link rel="icon" href="'.asset('favicon.ico').'" sizes="48x48">', false)
            ->assertSee('<link rel="icon" type="image/png" sizes="32x32" href="'.asset('icons/icon-32.png').'">', false)
            ->assertSee('<link rel="apple-touch-icon" href="'.asset('icons/icon-180.png').'">', false);
    }

    public function test_the_header_shows_the_mark_beside_the_name_without_repeating_it_to_screen_readers(): void
    {
        $this->get('/about')->assertOk()
            ->assertSee('<img class="app-header__mark" src="'.asset('icons/icon-192.png').'" alt="" width="32" height="32">', false);
    }
}
