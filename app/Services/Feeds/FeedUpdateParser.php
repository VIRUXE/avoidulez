<?php

namespace App\Services\Feeds;

use App\Enums\CameraStatus;
use Illuminate\Support\Carbon;

/**
 * Reads the free text of a feed post or comment and pulls out what it says
 * about cameras: which one (by the #number from the imported list), what
 * state it is in, where it is, and when it was last seen.
 *
 * Feed text is messy human writing, so every extraction is optional: a
 * mention can carry a ref, a status, a position, or any combination, and the
 * reporter decides what to do with each.
 */
class FeedUpdateParser
{
    /** Words the feeds use that the KML status map does not carry. */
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
     * @param  string  $text  the post or comment body
     * @param  Carbon|null  $seenOn  the date of the post or comment, for dates
     *                               the text leaves implicit ("yesterday")
     * @return list<FeedMention>
     */
    public function parse(string $text, ?Carbon $seenOn = null): array
    {
        $lower = strtolower(trim($text));
        if ($lower === '') {
            return [];
        }

        $refs = $this->findRefs($lower);
        $statuses = $this->findStatuses($lower);
        $allStatusSpans = $this->findStatuses($lower, includeNegated: true);
        $coords = $this->findCoords($lower);
        $seen = $this->findDate($lower, $seenOn);
        $hasSeenPhrase = preg_match(
            '/\b('.implode('|', array_map(fn (string $p) => preg_quote($p, '/'), self::SEEN_PHRASES)).')\b/',
            $lower,
            $phrase,
            PREG_OFFSET_CAPTURE,
        ) === 1;

        // Start with every camera-number occurrence in order, group coordinated
        // lists ("#314 & #315 and #317 & #318 reported as LIVE"), attach each
        // status word to the nearest group in its clause, then merge by ref.
        $occurrences = [];
        foreach ($refs as $ref) {
            $occurrences[] = ['ref' => $ref['ref'], 'pos' => $ref['pos'], 'end' => $ref['end'], 'lat' => null, 'lng' => null, 'status' => null];
        }

        $groups = $this->groupCoordinatedRefs($occurrences, $lower, $allStatusSpans);

        // Every status word belongs to the camera group closest to it in the
        // same clause; within one group the last word wins ("replaced, now live").
        foreach ($statuses as $status) {
            $target = $this->nearestIndex($groups, $status, $lower);
            if ($target !== null) {
                foreach ($groups[$target]['indices'] as $occIndex) {
                    $occurrences[$occIndex]['status'] = $status['status'];
                }
            }
        }

        // Every pair of coordinates belongs to the single ref occurrence closest
        // to it; the first coordinates a camera receives are the ones it keeps.
        foreach ($coords as $coord) {
            $target = $this->nearestIndex($occurrences, $coord, $lower);
            if ($target !== null && $occurrences[$target]['lat'] === null) {
                $occurrences[$target]['lat'] = $coord['lat'];
                $occurrences[$target]['lng'] = $coord['lng'];
            }
        }

        $mentions = $this->mergeOccurrencesByRef($occurrences);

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
                if ($hasSeenPhrase || $seen !== null) {
                    $mentions[] = [
                        'ref' => null,
                        'pos' => $hasSeenPhrase ? $phrase[0][1] : 0,
                        'end' => $hasSeenPhrase ? $phrase[0][1] + strlen($phrase[0][0]) : 0,
                        'lat' => null,
                        'lng' => null,
                        'status' => null,
                    ];
                }
            }
            // Status words still unclaimed belong to the nearest mention.
            foreach ($statuses as $status) {
                $target = $this->nearestIndex($mentions, $status, $lower);
                if ($target !== null) {
                    $mentions[$target]['status'] = $status['status'];
                }
            }
        }

        $out = [];
        foreach ($mentions as $mention) {
            $out[] = new FeedMention(
                ref: $mention['ref'],
                lat: $mention['lat'],
                lng: $mention['lng'],
                status: $mention['status'],
                observedAt: $seen,
                excerpt: $this->excerpt($text, $mention['pos']),
                confirmedSeen: $hasSeenPhrase,
            );
        }

        return $out;
    }

    /**
     * Every camera-number occurrence the text names, in order of appearance,
     * including bare numbers inside plural/coordinated camera lists such as
     * "ULEZ cameras 314 315 317 318" or "#314, 315 & 317".
     *
     * @return list<array{ref: int, pos: int, end: int}>
     */
    private function findRefs(string $lower): array
    {
        $patterns = [
            // Plural prefix ("cameras 314 315 317", "cams 12, 14 & 15", "camera numbers 10 11")
            [
                'pattern' => '/\b(?:(?:ulez\s+)?(?:cameras|cams)(?:\s*(?:nos?\.?|numbers?|#))?|(?:(?:ulez\s+)?(?:camera|cam)|ulez)\s*(?:nos\.?|numbers))\s*(#?\s*\d{1,5})\b((?:(?:\s*(?:,\s*(?:and\s+|&\s*)?|&|\band\b|\bor\b|\+)\s*|\s+)#?\s*\d{1,5}\b)*)/',
                'allowSpaceList' => true,
            ],
            // Singular prefix or # ("#314", "camera no. 5678", "#314, 315 & 317", "ulez 42")
            [
                'pattern' => '/(?:(?<!&)(#)|(?:\b(?:(?:ulez\s+)?(?:camera|cam)\s*(?:no\.?|number|#)?|ulez\s*(?:no\.?|number|#)?)))\s*(\d{1,5})\b((?:\s*(?:,\s*(?:and\s+|&\s*)?|&|\band\b|\bor\b|\+)\s*#?\s*\d{1,5}\b)*)/',
                'allowSpaceList' => false,
            ],
        ];

        $byPos = [];
        foreach ($patterns as $spec) {
            if (preg_match_all($spec['pattern'], $lower, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
                continue;
            }
            foreach ($matches as $match) {
                if ($spec['allowSpaceList']) {
                    $firstRaw = $match[1][0];
                    $firstOffset = $match[1][1];
                    $tail = $match[2] ?? ['', 0];
                } else {
                    $hasHash = ($match[1][0] ?? '') === '#';
                    $firstRaw = ($hasHash ? '#' : '').$match[2][0];
                    $firstOffset = $hasHash ? $match[1][1] : $match[2][1];
                    $tail = $match[3] ?? ['', 0];
                }

                if (preg_match('/(#?)\s*(\d{1,5})/', $firstRaw, $firstNum, PREG_OFFSET_CAPTURE) === 1) {
                    $numPos = $firstOffset + $firstNum[2][1];
                    $numStr = $firstNum[2][0];
                    $numEnd = $numPos + strlen($numStr);
                    $isHashed = $firstNum[1][0] === '#' || ($numPos > 0 && $lower[$numPos - 1] === '#');
                    $ref = (int) $numStr;
                    if ($ref >= 1 && $ref <= 99999 && ($isHashed || ! $this->looksLikeNonRefNumber($lower, $numPos, $numEnd))) {
                        $byPos[$numPos] = ['ref' => $ref, 'pos' => $numPos, 'end' => $numEnd];
                    }
                }

                if (($tail[0] ?? '') !== '' && preg_match_all('/(#?)\s*(\d{1,5})\b/', $tail[0], $tailNums, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) !== false) {
                    foreach ($tailNums as $tailNum) {
                        $isHashed = $tailNum[1][0] === '#';
                        $numPos = $tail[1] + $tailNum[2][1];
                        $numStr = $tailNum[2][0];
                        $numEnd = $numPos + strlen($numStr);
                        if (! $isHashed && $this->looksLikeNonRefNumber($lower, $numPos, $numEnd)) {
                            break;
                        }
                        $ref = (int) $numStr;
                        if ($ref >= 1 && $ref <= 99999) {
                            $byPos[$numPos] = ['ref' => $ref, 'pos' => $numPos, 'end' => $numEnd];
                        }
                    }
                }
            }
        }

        ksort($byPos);

        return array_values($byPos);
    }

    /**
     * Guard bare numbers inside lists so dates ("12/05/25", "18 Dec"),
     * coordinates ("51.5012"), times ("10:30", "9am") and distances ("20m")
     * are never mistaken for camera numbers.
     */
    private function looksLikeNonRefNumber(string $lower, int $pos, int $end): bool
    {
        if ($pos > 0 && str_contains('./-:', $lower[$pos - 1])) {
            return true;
        }
        $after = substr($lower, $end);
        if ($after !== '' && str_contains('./-:', $after[0]) && isset($after[1]) && ctype_digit($after[1])) {
            return true;
        }
        $months = implode('|', array_keys(self::MONTHS)).'|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec';

        return preg_match(
            '/^(?:(?:st|nd|rd|th)\b|\s*(?:am|pm|hrs?|hours?|mins?|minutes?|secs?|seconds?|days?|wks?|weeks?|months?|years?|mph|km|m|ft|yds?|metres?|meters?|miles?)\b|\s+(?:'.$months.')\b)/',
            $after,
        ) === 1;
    }

    /**
     * Group consecutive camera mentions that form a coordinated list
     * ("#314 & #315 and #317 & #318") so a single status word ("reported as LIVE")
     * applies to every camera in the list rather than only the last one.
     *
     * @param  list<array{ref: int, pos: int, end: int}>  $occurrences
     * @param  list<array{status: CameraStatus, pos: int, end: int}>  $allStatusSpans
     * @return list<array{pos: int, end: int, indices: list<int>}>
     */
    private function groupCoordinatedRefs(array $occurrences, string $lower, array $allStatusSpans): array
    {
        $groups = [];
        foreach ($occurrences as $index => $occ) {
            $last = count($groups) - 1;
            if ($last >= 0 && $this->areRefsCoordinated($lower, $groups[$last]['end'], $occ['pos'], $allStatusSpans)) {
                $groups[$last]['end'] = $occ['end'];
                $groups[$last]['indices'][] = $index;
            } else {
                $groups[] = ['pos' => $occ['pos'], 'end' => $occ['end'], 'indices' => [$index]];
            }
        }

        return $groups;
    }

    /**
     * @param  list<array{status: CameraStatus, pos: int, end: int}>  $allStatusSpans
     */
    private function areRefsCoordinated(string $lower, int $prevEnd, int $nextPos, array $allStatusSpans): bool
    {
        foreach ($allStatusSpans as $span) {
            if ($span['pos'] >= $prevEnd && $span['end'] <= $nextPos) {
                return false;
            }
        }

        $between = substr($lower, $prevEnd, $nextPos - $prevEnd);
        if (preg_match('/[.!?\n;:]/', $between) === 1) {
            return false;
        }

        // Direct camera list: whitespace, commas, &, and/or/plus, parenthetical road note, repeated "camera/#".
        $stripped = preg_replace('/\([^()]{0,40}\)/', ' ', $between) ?? $between;
        if (preg_match('/^(?:[\s,&+\/–—-]|(?:\band\b|\bor\b|\bplus\b)|\b(?:ulez|cameras?|cams?|nos?\.?|numbers?)\b|#)*$/u', $stripped) === 1) {
            return true;
        }

        // Compound noun phrase ("#314 on High St and #315 on Main Rd are now live"):
        // joined by and/&, short, and no finite verb splitting two clauses.
        if (strlen($stripped) <= 60
            && preg_match('/(?:\band\b|&)/', $stripped) === 1
            && preg_match('/\b(?:is|was|are|were|has|have|had|been|saw|seen|passed|drove)\b/', $stripped) !== 1) {
            return true;
        }

        return false;
    }

    /**
     * Merge repeated occurrences of the same camera number in one post,
     * keeping first-appearance order and letting later status clarifications win.
     *
     * @param  list<array{ref: int, pos: int, end: int, lat: ?float, lng: ?float, status: ?CameraStatus}>  $occurrences
     * @return list<array{ref: int, pos: int, end: int, lat: ?float, lng: ?float, status: ?CameraStatus}>
     */
    private function mergeOccurrencesByRef(array $occurrences): array
    {
        $merged = [];
        foreach ($occurrences as $occ) {
            $ref = $occ['ref'];
            if (! isset($merged[$ref])) {
                $merged[$ref] = $occ;
            } else {
                if ($occ['status'] !== null) {
                    $merged[$ref]['status'] = $occ['status'];
                    $merged[$ref]['pos'] = $occ['pos'];
                    $merged[$ref]['end'] = $occ['end'];
                }
                if ($merged[$ref]['lat'] === null && $occ['lat'] !== null) {
                    $merged[$ref]['lat'] = $occ['lat'];
                    $merged[$ref]['lng'] = $occ['lng'];
                }
            }
        }

        return array_values($merged);
    }

    /**
     * Every status word in the text, as ['status' => CameraStatus, 'pos' => int],
     * with negated words ("is not missing") left out unless $includeNegated is set.
     *
     * @return list<array{status: CameraStatus, pos: int, end: int}>
     */
    private function findStatuses(string $lower, bool $includeNegated = false): array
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
            if (! $includeNegated && $this->isNegated($lower, $pos)) {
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
     * The index of the candidate whose span of text lies closest to $span,
     * heavily penalising clause and sentence boundaries so "#314 is painted,
     * #315 is cut" pairs "painted" with #314 rather than crossing the comma.
     *
     * @param  list<array{pos: int, end: int}>  $candidates
     * @param  array{pos: int, end: int}  $span
     */
    private function nearestIndex(array $candidates, array $span, string $lower = ''): ?int
    {
        $best = null;
        $bestScore = null;
        foreach ($candidates as $index => $candidate) {
            $gap = max(0, $candidate['pos'] - $span['end'], $span['pos'] - $candidate['end']);
            $penalty = 0;
            if ($lower !== '' && $gap > 0) {
                $sliceStart = min($candidate['end'], $span['end']);
                $sliceEnd = max($candidate['pos'], $span['pos']);
                if ($sliceEnd > $sliceStart) {
                    $between = substr($lower, $sliceStart, $sliceEnd - $sliceStart);
                    $penalty += preg_match_all('/[.!?\n;]/', $between) * 1000;
                    $penalty += preg_match_all('/[,:]|\s[-–—]\s/u', $between) * 200;
                }
            }
            $score = $gap + $penalty;
            if ($bestScore === null || $score < $bestScore) {
                $best = $index;
                $bestScore = $score;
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
