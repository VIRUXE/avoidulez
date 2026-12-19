<?php

namespace App\Services\Cameras;

use Carbon\CarbonImmutable;
use Generator;
use XMLReader;

/**
 * Streams camera placemarks out of the "London ULEZ" My Maps KML exports.
 *
 * Three shapes exist. The Juliemaps layers put everything in the name:
 *   "#1, Painted traf-box-exp-2-130, 28Mar24@00:21"
 * The ".csv" layers carry the same facts as ExtendedData values, plus an
 * optional later first-hand note in "my obs" ("15/05/24 Missing").
 * The volunteer maps post bare updates, with no "#" and often no
 * mount/type/bearing tail: "30 NO CAMERA 21DEC24",
 * "1491, Live 13/03/2025", "5003 LIVE - ADDED 01FEB26".
 */
class KmlCameraParser
{
    private int $invalid = 0;

    /** Rows skipped because they had no numeric id or no usable position. */
    public function invalidCount(): int
    {
        return $this->invalid;
    }

    /** @return Generator<ParsedCamera> */
    public function parse(string $path): Generator
    {
        $this->invalid = 0;
        $layers = config('cameras.layers');

        $reader = new XMLReader;
        if (! $reader->open($path)) {
            throw new \RuntimeException("Cannot open {$path}");
        }

        $inLayer = false;
        $more = $reader->read();
        while ($more) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'Folder') {
                $inLayer = false;
                // The folder's own <name> is its first child element.
                while (($more = $reader->read()) && $reader->nodeType !== XMLReader::ELEMENT) {
                }
                if ($more && $reader->localName === 'name') {
                    $inLayer = in_array(trim($reader->readString()), $layers, true);
                    $more = $reader->next();
                }

                continue;
            }

            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'Placemark') {
                if ($inLayer) {
                    $row = $this->placemark($reader->readOuterXml());
                    if ($row) {
                        yield $row;
                    } else {
                        $this->invalid++;
                    }
                }
                $more = $reader->next();

                continue;
            }

            $more = $reader->read();
        }

        $reader->close();
    }

    private function placemark(string $xml): ?ParsedCamera
    {
        $node = @simplexml_load_string($xml);
        if ($node === false) {
            return null;
        }

        $name = trim((string) $node->name);
        $data = [];
        foreach ($node->ExtendedData->Data ?? [] as $d) {
            $data[(string) $d['name']] = trim((string) $d->value);
        }
        $description = trim((string) $node->description);

        if (! preg_match('/^#?(\d+)/', $name, $m)) {
            return null;
        }
        $id = (int) $m[1];

        $coords = array_map('trim', explode(',', trim((string) ($node->Point->coordinates ?? ''))));
        if (count($coords) < 2 || ! is_numeric($coords[0]) || ! is_numeric($coords[1])) {
            return null;
        }
        [$lng, $lat] = [(float) $coords[0], (float) $coords[1]];
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return null;
        }

        // Where the facts live depends on the layer shape.
        $facts = $data['description'] ?? $name;
        $observed = $data['Latest obs'] ?? $name;
        $link = $data['link'] ?? $description;
        $text = $this->stripId($facts);

        if (! preg_match('/(?:^|[\s,])((?:[^\s,-]+\s+)*?)([A-Za-z]+)-([A-Za-z]+)-([A-Za-z]+)-(\w+)-(\d{1,3})(?=$|[\s,])/', $text, $f)) {
            // The volunteer maps post bare updates: status words and a date,
            // no mount/type/bearing tail.
            $observedAt = $this->observedAt($text);

            return new ParsedCamera(
                sourceRef: $id,
                lat: $lat,
                lng: $lng,
                rawName: $name,
                rawStatus: $this->statusBeforeDate($text),
                borough: $this->boroughFrom($link),
                observedAt: $observedAt,
                parsed: $observedAt !== null,
            );
        }

        $rawStatus = trim($f[1]) !== '' ? trim($f[1]) : null;
        $observedAt = $this->observedAt($observed);
        $bearing = ((int) $f[6]) % 360;

        // A dated first-hand note newer than the last observation replaces it.
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2})\s+(.+)$#', $data['my obs'] ?? '', $o)) {
            $noteAt = CarbonImmutable::create(2000 + (int) $o[3], (int) $o[2], (int) $o[1], 0, 0, 0, 'UTC');
            if ($observedAt === null || $noteAt->greaterThan($observedAt)) {
                $rawStatus = trim($o[4]);
                $observedAt = $noteAt;
            }
        }

        return new ParsedCamera(
            sourceRef: $id,
            lat: $lat,
            lng: $lng,
            rawName: $name,
            rawStatus: $rawStatus,
            mount: strtolower($f[2]),
            zoneCode: strtolower($f[4]),
            borough: $this->boroughFrom($link),
            bearing: $bearing,
            observedAt: $observedAt,
        );
    }

    private function stripId(string $facts): string
    {
        return trim(preg_replace('/^#?\d+\s*,?\s*/', '', trim($facts)));
    }

    /**
     * A date anywhere in the text: "28Mar24@00:21" (the time is optional, so
     * "21DEC24" and "04apr26" match too) or "13/03/2025".
     */
    private function observedAt(string $text): ?CarbonImmutable
    {
        if (preg_match('/(\d{1,2})\s*([A-Za-z]{3})\s*(\d{2,4})(?:@(\d{1,2}):(\d{2}))?/', $text, $m)) {
            $month = date_parse($m[2])['month'] ?? false;
            if ($month) {
                $year = (int) $m[3];
                if ($year < 100) {
                    $year += 2000;
                } elseif ($year > 2100) {
                    // A mistyped year ("2525" for 2025): keep the first half.
                    $year = 2000 + (int) substr((string) $year, 0, 2);
                }

                return CarbonImmutable::create(
                    $year,
                    $month,
                    (int) $m[1],
                    (int) ($m[4] ?? 0),
                    (int) ($m[5] ?? 0),
                    0,
                    'UTC',
                );
            }
        }

        if (preg_match('#(\d{1,2})/(\d{1,2})/(\d{4})#', $text, $m)) {
            return CarbonImmutable::create((int) $m[3], (int) $m[2], (int) $m[1], 0, 0, 0, 'UTC');
        }

        return null;
    }

    /** The status words that sit before the first date-like token: "COVERED 1MAR26" -> "COVERED", and "LIVE30DEC24" -> "LIVE". */
    private function statusBeforeDate(string $text): ?string
    {
        $text = trim(preg_replace('/(?:(?<=\s)|(?<=[A-Za-z]))\d{1,2}\s*(?:\/\d{1,2}\/\d{2,4}|[A-Za-z0-9]{2,4}\s*\d{2,4})\s*.*$/', '', $text) ?? $text);

        return $text !== '' ? $text : null;
    }

    /**
     * The borough, from the juliemaps report link ("lez:BROMLEY2482") or a
     * volunteer description that is just "<id> <BOROUGH>" ("30 BROMLEY").
     */
    private function boroughFrom(string $link): ?string
    {
        if (preg_match('/\b[a-z]{3}:([A-Z]+)\d*/', $link, $b)) {
            return $b[1];
        }

        if (preg_match('/^\d+\s+([A-Za-z][A-Za-z ]*)\s*$/', $link, $b)) {
            return strtoupper(trim($b[1]));
        }

        return null;
    }
}
