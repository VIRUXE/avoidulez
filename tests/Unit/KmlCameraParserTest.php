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
        $parser = new KmlCameraParser;
        $out = [];
        foreach ($parser->parse(base_path('tests/fixtures/cameras.kml')) as $row) {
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
        $this->assertNull($c->rawStatus);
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
}
