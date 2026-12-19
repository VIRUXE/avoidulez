<?php

namespace Tests\Unit;

use App\Services\Cameras\KmlCameraParser;
use App\Services\Cameras\ParsedCamera;
use Tests\TestCase;

class KmlCameraParserTest extends TestCase
{
    /** @return array<int, list<ParsedCamera>> rows grouped by id */
    private function rows(): array
    {
        return $this->fixtureRows('cameras.kml');
    }

    /** @return array<int, list<ParsedCamera>> rows grouped by id */
    private function volunteerRows(): array
    {
        return $this->fixtureRows('volunteer-cameras.kml');
    }

    /** @return array<int, list<ParsedCamera>> */
    private function fixtureRows(string $file): array
    {
        $parser = new KmlCameraParser;
        $out = [];
        foreach ($parser->parse(base_path("tests/fixtures/{$file}")) as $row) {
            $out[$row->sourceRef][] = $row;
        }
        $this->invalid = $parser->invalidCount();

        return $out;
    }

    private int $invalid = 0;

    public function test_parses_a_juliemaps_name(): void
    {
        $c = $this->rows()[1][0];
        $this->assertSame('Painted', $c->rawStatus);
        $this->assertSame('traf', $c->mount);
        $this->assertSame('exp', $c->zoneCode);
        $this->assertSame(130, $c->bearing);
        $this->assertSame('HOUNSLOW', $c->borough);
        $this->assertSame('2024-03-28 00:21', $c->observedAt->format('Y-m-d H:i'));
        $this->assertEqualsWithDelta(-0.399838, $c->lng, 1e-9);
        $this->assertEqualsWithDelta(51.445418, $c->lat, 1e-9);
        $this->assertSame('#1, Painted traf-box-exp-2-130, 28Mar24@00:21', $c->rawName);
    }

    public function test_blank_status_is_null(): void
    {
        $this->assertNull($this->rows()[4][0]->rawStatus);
    }

    public function test_parses_a_csv_layer_row_from_its_data_fields(): void
    {
        $c = $this->rows()[30][0];
        $this->assertSame('Missing VectorLEZ', $c->rawStatus);
        $this->assertSame('high', $c->mount);
        $this->assertSame('lez', $c->zoneCode);
        $this->assertSame(135, $c->bearing);
        $this->assertSame('BROMLEY', $c->borough);
        $this->assertSame('2024-03-03 01:02', $c->observedAt->format('Y-m-d H:i'));
    }

    public function test_my_obs_overrides_when_newer(): void
    {
        $rows = $this->rows()[118];
        $csv = collect($rows)->first(fn (ParsedCamera $r) => $r->rawStatus === 'Missing');
        $this->assertNotNull($csv, 'the csv row should take its status from "my obs"');
        $this->assertSame('2024-05-15', $csv->observedAt->format('Y-m-d'));
    }

    public function test_only_configured_layers_are_read(): void
    {
        $rows = $this->rows();
        $this->assertEqualsCanonicalizing([1, 2, 4, 18, 30, 118, 2031, 99002], array_keys($rows));
    }

    public function test_unparsable_name_with_valid_id_and_position_is_kept_bare(): void
    {
        $c = $this->rows()[99002][0];
        $this->assertSame('something odd', $c->rawStatus);
        $this->assertNull($c->mount);
        $this->assertNull($c->observedAt);
        $this->assertFalse($c->parsed);
        $this->assertSame('#99002 something odd', $c->rawName);
    }

    public function test_rows_without_id_or_coordinates_are_counted_not_yielded(): void
    {
        $this->rows();
        $this->assertSame(2, $this->invalid);
    }

    public function test_a_letter_in_the_count_position_still_parses(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'kml');
        file_put_contents($path, '<?xml version="1.0"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document><Folder><name>Juliemaps2705-1</name>'
            .'<Placemark><name>#2716, Polecut Pole-box-exb-E-045, 01Feb24@10:00</name><Point><coordinates>-0.1,51.5,0</coordinates></Point></Placemark>'
            .'</Folder></Document></kml>');

        $rows = iterator_to_array((new KmlCameraParser)->parse($path));
        unlink($path);

        $this->assertTrue($rows[0]->parsed);
        $this->assertSame('Polecut', $rows[0]->rawStatus);
        $this->assertSame('pole', $rows[0]->mount);
        $this->assertSame('exb', $rows[0]->zoneCode);
        $this->assertSame(45, $rows[0]->bearing);
    }

    public function test_volunteer_bare_update_keeps_status_words_and_date(): void
    {
        $rows = $this->volunteerRows();
        $this->assertEqualsCanonicalizing([4, 30, 54, 55, 104, 292, 611, 612, 1491, 3676, 5003], array_keys($rows));

        $c = $rows[30][0];
        $this->assertSame('NO CAMERA', $c->rawStatus);
        $this->assertSame('2024-12-21', $c->observedAt->format('Y-m-d'));
        $this->assertTrue($c->parsed);
        $this->assertSame('BROMLEY', $c->borough);
        $this->assertNull($c->mount);

        $c = $rows[1491][0];
        $this->assertSame('Live', $c->rawStatus);
        $this->assertSame('2025-03-13', $c->observedAt->format('Y-m-d'));

        $c = $rows[5003][0];
        $this->assertSame('LIVE - ADDED', $c->rawStatus);
        $this->assertSame('2026-02-01', $c->observedAt->format('Y-m-d'));

        // The id can run straight into the status words.
        $c = $rows[611][0];
        $this->assertSame('CAMERA LIVE', $c->rawStatus);
        $this->assertSame('2025-09-30', $c->observedAt->format('Y-m-d'));

        // So can the date.
        $c = $rows[612][0];
        $this->assertSame('LIVE', $c->rawStatus);
        $this->assertSame('2024-12-30', $c->observedAt->format('Y-m-d'));
    }

    public function test_a_mistyped_year_is_repaired(): void
    {
        $c = $this->volunteerRows()[3676][0];
        $this->assertSame('REPLACED/LIVE.FACING ROAD', $c->rawStatus);
        $this->assertSame('2025-04-24', $c->observedAt->format('Y-m-d'));
    }

    public function test_undated_volunteer_update_is_bare_but_keeps_its_words(): void
    {
        $rows = $this->volunteerRows();

        $c = $rows[54][0];
        $this->assertSame('Polecut', $c->rawStatus);
        $this->assertNull($c->observedAt);
        $this->assertFalse($c->parsed);

        $c = $rows[292][0];
        $this->assertSame('Live', $c->rawStatus);
        $this->assertNull($c->observedAt);
    }

    public function test_a_typo_in_the_month_leaves_the_date_out_but_not_the_status(): void
    {
        $c = $this->volunteerRows()[104][0];
        $this->assertSame('NO CAMERA (BURNT OUT)', $c->rawStatus);
        $this->assertNull($c->observedAt);
        $this->assertFalse($c->parsed);
    }

    public function test_rows_outside_camera_folders_are_not_read(): void
    {
        $this->volunteerRows();
        // The "Live 11/11/26" placemark has no id and is counted; the
        // borough-boundary placemark outside the camera folders is ignored.
        $this->assertSame(1, $this->invalid);
    }
}
