<?php

namespace Tests\Feature;

use App\Models\Camera;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/', '/changes', '/about', '/privacy', '/sign-in', '/do-i-need-to-avoid-ulez'];

    public function test_eligibility_page_tells_people_who_does_not_pay(): void
    {
        $this->get(route('eligibility'))->assertOk()
            ->assertSee('Do you need to avoid ULEZ?')
            ->assertSee('From September 2015')
            ->assertSee('historic tax class')
            ->assertSee('href="https://tfl.gov.uk/modes/driving/check-your-vehicle/"', false)
            ->assertSee('owes the charge for every day it drives in the zone')
            ->assertSee('Cars and motorbikes never pay it')
            ->assertSee('The cameras that check for LEZ also check for ULEZ');
    }

    public function test_the_planner_points_to_the_eligibility_check(): void
    {
        $this->get('/')->assertSee('href="'.route('eligibility').'"', false)
            ->assertSee('Check if you need to avoid ULEZ');
    }

    public function test_public_pages_load_with_the_required_footer(): void
    {
        foreach (self::PAGES as $page) {
            $response = $this->get($page)->assertOk()
                ->assertSee('Not affiliated with TfL or the UK government')
                ->assertSee('open source')
                ->assertSee('href="https://github.com/VIRUXE/avoidulez.co.uk"', false)
                ->assertSee('OpenStreetMap contributors')
                ->assertSee('Avoid ULEZ');

            // Only the About page credits the community maps the camera data came from.
            $page === '/about' ? $response->assertSee('juliemaps') : $response->assertDontSee('juliemaps');
        }
    }

    public function test_nothing_looks_like_an_official_government_site(): void
    {
        foreach (self::PAGES as $page) {
            $html = $this->get($page)->getContent();
            foreach (['govuk-header__logotype', 'govuk-header"', 'govuk-footer__crown', 'GDS Transport', 'GOV.UK', 'Crown copyright'] as $banned) {
                $this->assertStringNotContainsString($banned, $html, "{$page} contains {$banned}");
            }
            $this->assertStringContainsString('govuk-generic-header', $html);
        }
    }

    public function test_no_page_promises_a_camera_free_route(): void
    {
        foreach (self::PAGES as $page) {
            $this->assertStringNotContainsStringIgnoringCase('guarantee', $this->get($page)->getContent());
        }
    }

    public function test_about_says_the_charge_is_still_owed(): void
    {
        $this->get('/about')
            ->assertSee('owes the charge for every day it drives in the zone')
            ->assertSee('TfL can only send a penalty when a camera reads the number plate')
            ->assertSee('crowd-sourced');
    }

    public function test_privacy_covers_near_me_and_street_view_links(): void
    {
        $this->get(route('privacy'))
            ->assertSee('Show cameras near me')
            ->assertSee('is not stored')
            ->assertSee('Google Maps in a new tab');
    }

    public function test_privacy_explains_the_anonymous_counters(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('We count how many routes are planned each day')
            ->assertSee('no places, no routes and nothing that identifies you');
    }

    public function test_privacy_says_how_to_ask_for_deletion(): void
    {
        $this->get('/privacy')->assertSee('href="mailto:hello@avoidulez.co.uk"', false);
    }

    public function test_privacy_lists_what_is_stored(): void
    {
        $this->get('/privacy')->assertSee('name')->assertSee('email')->assertSee('one cookie');
    }

    public function test_header_reflects_who_is_signed_in(): void
    {
        $this->get('/')->assertSee('Sign in')->assertDontSee('Sign out')->assertDontSee('My submissions');

        $this->actingAs(User::factory()->create(['name' => 'Sam Driver']))->get('/')
            ->assertSee('Sam Driver')->assertSee('My submissions')->assertSee('Sign out')
            ->assertDontSee(url('/admin'));

        $this->actingAs(User::factory()->admin()->create())->get('/')->assertSee(url('/admin'));
    }

    public function test_planner_page_carries_what_the_script_needs(): void
    {
        $this->get('/')
            ->assertSee('<meta name="base-url" content="'.url('/').'">', false)
            ->assertSee('id="planner"', false)
            ->assertSee('data-cameras-url="'.route('api.cameras').'"', false)
            ->assertSee('data-stats-url="'.route('api.stats').'"', false)
            ->assertSee('data-graph-manifest-url="'.asset('graph/manifest.json').'"', false)
            ->assertSee('Allow routes past broken or covered cameras')
            ->assertSee('Plan route');
    }

    public function test_report_forms_render_for_a_signed_in_user(): void
    {
        $user = User::factory()->create();
        $camera = Camera::factory()->create(['lat' => 51.5, 'lng' => -0.1]);

        $this->actingAs($user)->get(route('submissions.create'))->assertOk()
            ->assertSee('Report a camera')->assertSee('name="lat"', false)->assertSee('data-map-picker', false);
        $this->actingAs($user)->get(route('submissions.edit', $camera))->assertOk()
            ->assertSee('Suggest an update')->assertSee('value="51.5"', false)->assertSee('Removed');
    }

    public function test_a_banned_user_is_told_why_they_cannot_report(): void
    {
        $this->actingAs(User::factory()->banned()->create())->get(route('submissions.create'))
            ->assertOk()->assertSee('stopped from sending camera reports');
    }

    public function test_validation_errors_show_in_an_error_summary(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('submissions.create'))->post(route('submissions.store'), []);
        $this->actingAs($user)->get(route('submissions.create'))
            ->assertSee('govuk-error-summary', false)->assertSee('There is a problem');
    }

    public function test_missing_pages_use_the_site_layout(): void
    {
        $this->get('/nope')->assertNotFound()->assertSee('Page not found')->assertSee('Avoid ULEZ');
    }

    public function test_the_planner_avoids_disabled_cameras_unless_the_visitor_allows_them(): void
    {
        $this->get('/')
            ->assertSee('id="allow-disabled"', false)
            ->assertSee('Allow routes past broken or covered cameras')
            ->assertDontSee('Avoid disabled cameras too');

        $this->get('/about')
            ->assertSee('Allow routes past broken or covered cameras')
            ->assertDontSee('Avoid disabled cameras too');
    }
}
