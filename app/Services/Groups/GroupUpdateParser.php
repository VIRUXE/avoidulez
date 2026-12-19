<?php

namespace App\Services\Groups;

use App\Enums\CameraStatus;
use Illuminate\Support\Carbon;

/**
 * Reads the free text of a group post or comment and pulls out what it says
 * about cameras: which one (by the #number from the imported list), what
 * state it is in, where it is, and when it was last seen.
 *
 * Group text is messy human writing, so every extraction is optional: a
 * mention can carry a ref, a status, a position, or any combination, and the
 * sync service decides what to do with each.
 */
class GroupUpdateParser
{
    /** Words the group uses that the KML status map does not carry. */
    private const EXTRA_STATUS_WORDS = [
        'gone' => 'removed',
        'vanished' => 'removed',
        'disappeared' => 'removed',
        'fixed' => 'live',
        'serviced' => 'live',
        'reinstated' => 'live',
        'repainted' => 'obscured',
        'resprayed' => 'obscured',
        'fine' => 'live',
        'ok' => 'live',
        'okay' => 'live',
    ];

    /** Words that turn a status word into its opposite when they sit in front. */
    private const NEGATIONS = ['not', "isn't", 'wasn\'t', "aren't", 'never'];

    /** Phrases that mean "seen, unchanged" without naming a state. */
    private const SEEN_PHRASES = ['still there', 'no change', 'unchanged', 'same as ever', 'nothing new'];

    private const MONTHS = [
        'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6,
        'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
    ];

    /**
     * @param string     $text   the post or comment body
     * @param Carbon|null $seenOn the date of the post or comment, for dates
     *                           the text leaves implicit ("yesterday")
     *
     * @return list<GroupMention>
     */
    public function parse(string $text, ?Carbon $seenOn = null): array
    {
        $lower = strtolower(trim($text));
        if ($lower === '') {
            return [];
        }

        $refs = $this->findRefs($lower);
        $statuses = $this->findStatuses($lower);
        $coords = $this->findCoords($lower);
        $seen = $this->findDate($lower, $seenOn);

        // Start with one mention per camera number, in the order they appear.
        $mentions = [];
        foreach ($refs as $ref) {
            $mentions[] = ['ref' => $ref['ref'], 'pos' => $ref['pos'], 'end' => $ref['end'], 'lat' => null, 'lng' => null, 'status' => null];
        }

        // Every status word belongs to the mention closest to it; within one
        // mention the last word wins, as in "replaced, now live".
        foreach ($statuses as $status) {
            $target = $this->nearestIndex($mentions, $status);
            if ($target !== null) {
                $mentions[$target]['status'] = $status['status'];
            }
        }

        // Every pair of coordinates belongs to the mention closest to it; the
        // first coordinates a mention receives are the ones it keeps.
        foreach ($coords as $coord) {
            $target = $this->nearestIndex($mentions, $coord);
            if ($target !== null && $mentions[$target]['lat'] === null) {
                $mentions[$target]['lat'] = $coord['lat'];
                $mentions[$target]['lng'] = $coord['lng'];
            }
        }

        // Coordinates and status words with no camera number describe a camera
        // the numbers do not reach: one mention per coordinate.
        if ($refs === []) {
            foreach ($coords as $coord) {
                $mentions[] = ['ref' => null, 'pos' => $coord['pos'], 'end' => $coord['end'], 'lat' => $coord['lat'], 'lng' => $coord['lng'], 'status' => null];
            }
            if ($coords === [] && $statuses !== []) {
                $mentions[] = ['ref' => null, 'pos' => 0, 'end' => 0, 'lat' => null, 'lng' => null, 'status' => end($statuses)['status']];
            }
            // "Still there" and friends say a camera was seen without naming
            // a state — worth a mention when nothing else anchors one. A
            // date on its own ("seen yesterday") counts as an anchor too.
            if ($coords === [] && $statuses === []) {
                $hasPhrase = preg_match('/\b('.implode('|', array_map(fn (string $p) => preg_quote($p, '/'), self::SEEN_PHRASES)).')\b/', $lower, $phrase, PREG_OFFSET_CAPTURE) === 1;
                if ($hasPhrase || $seen !== null) {
                    $mentions[] = [
                        'ref' => null,
                        'pos' => $hasPhrase ? $phrase[0][1] : 0,
                        'end' => $hasPhrase ? $phrase[0][1] + strlen($phrase[0][0]) : 0,
                        'lat' => null,
                        'lng' => null,
                        'status' => null,
                    ];
                }
            }
            // Status words still unclaimed belong to the nearest mention.
            foreach ($statuses as $status) {
                $target = $this->nearestIndex($mentions, $status);
                if ($target !== null) {
                    $mentions[$target]['status'] = $status['status'];
                }
            }
        }

        $out = [];
        foreach ($mentions as $mention) {
            $out[] = new GroupMention(
                ref: $mention['ref'],
                lat: $mention['lat'],
                lng: $mention['lng'],
                status: $mention['status'],
                observedAt: $seen,
                excerpt: $this->excerpt($text, $mention['pos']),
            );
        }

        return $out;
    }

    /**
     * The camera numbers the text names, as ['ref' => int, 'pos' => int],
     * deduplicated and in order of appearance.
     *
     * @return list<array{ref: int, pos: int}>
     */
    private function findRefs(string $lower): array
    {
        $patterns = [
            '/#\s*(\d{1,6})\b/',
            '/\bcamera\s*(?:no\.?|#)?\s*(\d{1,6})\b/',
            '/\bulez\s*(?:no\.?|#)?\s*(\d{1,6})\b/',
            '/\bcam\s*#?\s*(\d{1,6})\b/',
        ];

        $found = [];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $lower, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
                continue;
            }
            foreach ($matches as $match) {
                $ref = (int) $match[1][0];
                if ($ref >= 1 && $ref <= 99999 && ! isset($found[$ref])) {
                    $found[$ref] = ['ref' => $ref, 'pos' => $match[1][1], 'end' => $match[1][1] + strlen($match[1][0])];
                }
            }
        }

        usort($found, fn (array $a, array $b) => $a['pos'] <=> $b['pos']);

        return $found;
    }

    /**
     * Every status word in the text, as ['status' => CameraStatus, 'pos' => int],
     * with negated words ("is not missing") left out.
     *
     * @return list<array{status: CameraStatus, pos: int}>
     */
    private function findStatuses(string $lower): array
    {
        $map = config('cameras.status_map', []) + self::EXTRA_STATUS_WORDS;
        $words = array_keys($map);
        rsort($words); // longest first, so "cabinetcut" beats "cut"

        $pattern = '/\b('.implode('|', array_map(fn (string $w) => preg_quote($w, '/'), $words)).')\b/';
        if (preg_match_all($pattern, $lower, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return [];
        }

        $out = [];
        foreach ($matches as $match) {
            $word = $match[1][0];
            $pos = $match[0][1];
            if ($this->isNegated($lower, $pos)) {
                continue;
            }
            $out[] = ['status' => CameraStatus::from($map[$word]), 'pos' => $pos, 'end' => $pos + strlen($word)];
        }

        return $out;
    }

    /** Every coordinate pair in the text that falls near the covered area.
     *
     * @return list<array{lat: float, lng: float, pos: int}>
     */
    private function findCoords(string $lower): array
    {
        [$minLng, $minLat, $maxLng, $maxLat] = config('cameras.bbox');
        $tolerance = 0.02; // a couple of kilometres: boundary cameras still count

        $pattern = '/(-?\d{1,2}\.\d{3,})\s*,\s*(-?\d{1,2}\.\d{3,})/';
        if (preg_match_all($pattern, $lower, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return [];
        }

        $out = [];
        foreach ($matches as $match) {
            $lat = (float) $match[1][0];
            $lng = (float) $match[2][0];
            if ($lat >= $minLat - $tolerance && $lat <= $maxLat + $tolerance
                && $lng >= $minLng - $tolerance && $lng <= $maxLng + $tolerance) {
                $out[] = ['lat' => $lat, 'lng' => $lng, 'pos' => $match[0][1], 'end' => $match[0][1] + strlen($match[0][0])];
            }
        }

        return $out;
    }

    /**
     * The date the text refers to, resolved against the post or comment date.
     * Never in the future.
     */
    private function findDate(string $lower, ?Carbon $seenOn): ?Carbon
    {
        // 12/05/25, 12-05-2025, 25/12/24
        if (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})\b/', $lower, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if ($month > 12 && $day <= 12) {
                [$day, $month] = [$month, $day]; // written month-first
            }
            if ($year < 100) {
                $year += $year <= 69 ? 2000 : 1900;
            }
            if ($month >= 1 && $month <= 12 && $day >= 1 && $day <= 31) {
                try {
                    return $this->notFuture(Carbon::create($year, $month, $day));
                } catch (\Throwable) {
                    // 30 February and the like: fall through to the next shape.
                }
            }
        }

        // "18th dec", "december 18", "18 dec 2025", "dec 18 2025"
        $months = implode('|', array_keys(self::MONTHS));
        $patterns = [
            '/\b(\d{1,2})(?:st|nd|rd|th)?\s+('.$months.')\.?(?:\s+(\d{4}))?\b/',
            '/\b('.$months.')\.?\s+(\d{1,2})(?:st|nd|rd|th)?(?:\s+(\d{4}))?\b/',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $lower, $m) === 1) {
                $dayPart = str_starts_with($pattern, '/\\b(\\d') ? $m[1] : $m[2];
                $monthPart = str_starts_with($pattern, '/\\b(\\d') ? $m[2] : $m[1];
                $yearPart = $m[3] ?? '';
                $day = (int) $dayPart;
                $month = self::MONTHS[strtolower($monthPart)];
                $year = $yearPart !== '' ? (int) $yearPart : ($seenOn?->year ?? Carbon::now()->year);
                if ($day >= 1 && $day <= 31) {
                    try {
                        $date = Carbon::create($year, $month, $day);
                        if ($date->gt(Carbon::now()) && $yearPart === '') {
                            $date = Carbon::create($year - 1, $month, $day); // last December, seen in January
                        }

                        return $this->notFuture($date);
                    } catch (\Throwable) {
                        // fall through
                    }
                }
            }
        }

        // "yesterday", "last night", "this morning", "today", "tonight"
        if (preg_match('/\b(yesterday|last night|today|this morning|tonight)\b/', $lower, $m) === 1) {
            $base = $seenOn?->copy() ?? Carbon::now();
            $daysBack = ['yesterday' => 1, 'last night' => 1, 'today' => 0, 'this morning' => 0, 'tonight' => 0];

            return $this->notFuture($base->subDays($daysBack[$m[1]]));
        }

        return null;
    }

    private function isNegated(string $lower, int $statusPos): bool
    {
        $before = substr($lower, 0, $statusPos);
        $words = preg_split('/\s+/', trim($before)) ?: [];
        $previous = $words === [] ? '' : end($words);

        return in_array($previous, self::NEGATIONS, true);
    }

    /**
     * The index of the candidate whose span of text lies closest to $span.
     * "Closest" is the gap between the two spans — zero when they overlap —
     * so "51.5 painted and 51.6 missing" pairs each word with the number
     * written next to it, not with whichever number happens to start nearer.
     *
     * @param list<array{pos: int, end: int}> $candidates
     * @param array{pos: int, end: int}       $span
     */
    private function nearestIndex(array $candidates, array $span): ?int
    {
        $best = null;
        $bestGap = null;
        foreach ($candidates as $index => $candidate) {
            $gap = max(0, $candidate['pos'] - $span['end'], $span['pos'] - $candidate['end']);
            if ($bestGap === null || $gap < $bestGap) {
                $best = $index;
                $bestGap = $gap;
            }
        }

        return $best;
    }

    private function notFuture(Carbon $date): Carbon
    {
        return $date->gt(Carbon::now()) ? Carbon::now() : $date;
    }

    /** A short slice of the original text around the mention, for the note. */
    private function excerpt(string $text, int $pos): string
    {
        $length = strlen($text);
        $start = max(0, $pos - 50);
        $end = min($length, $pos + 90);

        if ($start > 0) {
            $space = strpos($text, ' ', $start);
            $start = $space === false ? $start : $space + 1;
        }
        if ($end < $length) {
            $space = strrpos(substr($text, $start, $end - $start), ' ');
            if ($space !== false) {
                $end = $start + $space;
            }
        }

        $slice = trim(substr($text, $start, $end - $start));

        return ($start > 0 ? '…' : '').$slice.($end < $length ? '…' : '');
    }
}
