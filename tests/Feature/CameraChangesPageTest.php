<?php

namespace Tests\Feature;

use App\Models\Camera;
use App\Models\CameraChange;
use App\Models\User;
use App\Services\Cameras\CameraEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CameraChangesPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create(['name' => 'Morgan Moderator']);
    }

    public function test_anyone_can_read_it_and_it_never_says_who_made_a_change(): void
    {
        $camera = Camera::factory()->create(['status' => 'destroyed', 'borough' => 'HILLINGDON']);
        app(CameraEditor::class)->update($camera, ['status' => 'live'], $this->admin());

        $this->get('/changes')->assertOk()
            ->assertSee("Camera {$camera->id}")->assertSee('Hillingdon')
            ->assertSee('Was: Broken or missing. Now: In place.')
            ->assertSee(now()->format('j F Y'))
            ->assertDontSee('Morgan Moderator');
        $this->get('/')->assertSee(route('changes'), false);
        $this->get('/sitemap.xml')->assertSee(route('changes'), false);
    }

    public function test_each_choice_shows_only_its_own_changes(): void
    {
        $editor = app(CameraEditor::class);
        $by = $this->admin();
        $new = $editor->create(['lat' => 51.5, 'lng' => -0.1, 'status' => 'live'], $by);
        [$gone, $changed, $moved, $turned] = Camera::factory()->count(4)->create(['status' => 'live', 'lat' => 51.4, 'lng' => -0.2, 'bearing' => 10])->all();
        $editor->update($gone, ['status' => 'removed'], $by);
        $editor->update($changed, ['status' => 'obscured'], $by);
        $editor->update($moved, ['lat' => 51.41], $by);
        $editor->update($turned, ['bearing' => 90], $by);

        $shown = fn (string $query) => $this->get('/changes'.$query)->assertOk()->viewData('changes')->pluck('camera_id')->sort()->values()->all();
        $this->assertSame([$new->id], $shown('?show=added'));
        $this->assertSame([$gone->id], $shown('?show=removed'));
        $this->assertSame([$changed->id], $shown('?show=status'));
        // A corrected bearing is not news to a visitor.
        $all = collect([$new, $gone, $changed, $moved])->pluck('id')->sort()->values()->all();
        $this->assertSame($all, $shown(''));
        $this->assertSame($all, $shown('?show=nonsense'));
        $this->assertSame($all, $shown('?show[]=added'));
        $this->get('/changes')->assertSee('Moved to the right place on the map.')->assertSee('New on the map. In place.');
    }

    public function test_long_lists_are_split_into_pages_that_keep_the_choice(): void
    {
        foreach (Camera::factory()->count(51)->create(['status' => 'live']) as $camera) {
            CameraChange::create(['camera_id' => $camera->id, 'before' => null, 'after' => $camera->editableSnapshot()]);
        }
        $this->get('/changes?show=added')->assertSee('show=added&amp;page=2', false);
        $this->assertCount(1, $this->get('/changes?show=added&page=2')->viewData('changes'));
    }

    public function test_it_says_so_when_there_is_nothing(): void
    {
        $this->get('/changes')->assertOk()->assertSee('Nothing to show here yet.');
    }
}
