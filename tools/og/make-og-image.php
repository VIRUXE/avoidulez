<?php

/*
 * Generates public/og-image.png (1200x630) for social sharing previews.
 * Run: php tools/og/make-og-image.php
 */

$root = dirname(__DIR__, 2);
$out = $root.'/public/og-image.png';
$iconPath = $root.'/resources/brand/icon-mark.png';

if (! extension_loaded('gd') || ! function_exists('imagettftext')) {
    fwrite(STDERR, "PHP GD with FreeType support is required.\n");
    exit(1);
}

$fontCandidates = [
    'C:/Windows/Fonts/arialbd.ttf',
    'C:/Windows/Fonts/segoeuib.ttf',
    '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
    '/usr/share/fonts/truetype/liberation2/LiberationSans-Bold.ttf',
    '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
    '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
    '/Library/Fonts/Arial Bold.ttf',
    '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
];
$font = null;
foreach ($fontCandidates as $candidate) {
    if (is_file($candidate)) {
        $font = $candidate;
        break;
    }
}
if ($font === null) {
    fwrite(STDERR, "No bold TrueType font found. Tried:\n  ".implode("\n  ", $fontCandidates)."\n");
    exit(1);
}

$W = 1200;
$H = 630;
$S = 2; // draw at 2x, then downsample for smooth edges
$img = imagecreatetruecolor($W * $S, $H * $S);
imageantialias($img, true);

$blue = imagecolorallocate($img, 0x1D, 0x70, 0xB8);
$white = imagecolorallocate($img, 255, 255, 255);
$ink = imagecolorallocate($img, 0x0B, 0x0C, 0x0C);
$green = imagecolorallocate($img, 0x00, 0x70, 0x3C);
$red = imagecolorallocate($img, 0xD4, 0x35, 0x1C);
$pale = imagecolorallocate($img, 0xDD, 0xEA, 0xF6);
imagefill($img, 0, 0, $blue);

$s = fn (float $v): int => (int) round($v * $S);

function text($img, int $size, int $x, int $y, int $color, string $font, string $str): void
{
    imagettftext($img, $size, 0, $x, $y, $color, $font, $str);
}

// Motif: a thick polyline drawn as stamped circles.
function thickLine($img, array $points, int $w, int $color, int $steps = 400): void
{
    // Catmull-Rom style smoothing via simple Chaikin refinement.
    for ($i = 0; $i < 4; $i++) {
        $new = [$points[0]];
        for ($j = 0; $j < count($points) - 1; $j++) {
            [$x0, $y0] = $points[$j];
            [$x1, $y1] = $points[$j + 1];
            $new[] = [0.75 * $x0 + 0.25 * $x1, 0.75 * $y0 + 0.25 * $y1];
            $new[] = [0.25 * $x0 + 0.75 * $x1, 0.25 * $y0 + 0.75 * $y1];
        }
        $new[] = end($points);
        $points = $new;
    }
    for ($j = 0; $j < count($points) - 1; $j++) {
        [$x0, $y0] = $points[$j];
        [$x1, $y1] = $points[$j + 1];
        $n = max(1, (int) (hypot($x1 - $x0, $y1 - $y0) / 2));
        for ($k = 0; $k <= $n; $k++) {
            $t = $k / $n;
            imagefilledellipse($img, (int) ($x0 + ($x1 - $x0) * $t), (int) ($y0 + ($y1 - $y0) * $t), $w, $w, $color);
        }
    }
}

function dot($img, int $cx, int $cy, int $r, int $fill, int $ring): void
{
    imagefilledellipse($img, $cx, $cy, ($r + 9 * 2) * 2, ($r + 9 * 2) * 2, $ring);
    imagefilledellipse($img, $cx, $cy, $r * 2, $r * 2, $fill);
}

$hasIcon = is_file($iconPath);

// Text block (centre-left, inside the safe area).
$textX = $hasIcon ? 440 : 100;
if ($hasIcon) {
    $icon = imagecreatefrompng($iconPath);
    $box = 270;
    $iw = imagesx($icon);
    $ih = imagesy($icon);
    $scale = $box / max($iw, $ih);
    $dw = (int) round($iw * $scale);
    $dh = (int) round($ih * $scale);
    imagealphablending($img, true);
    imagecopyresampled($img, $icon, $s(110 + ($box - $dw) / 2), $s(180 + ($box - $dh) / 2), 0, 0, $s($dw), $s($dh), $iw, $ih);
    $textX = 440;
}

// Title: size chosen to fit.
$title = 'Avoid ULEZ';
$size = 118 * $S;
$maxW = $s(($W - 100) - $textX);
while (true) {
    $b = imagettfbbox($size, 0, $font, $title);
    if (($b[2] - $b[0]) <= $maxW || $size < 40) {
        break;
    }
    $size -= 2;
}
$titleY = $hasIcon ? 285 : 215;
text($img, (int) $size, $s($textX), $s($titleY), $white, $font, $title);

$strap = ['Plan a London route that avoids', 'known ULEZ cameras.'];
$sy = $titleY + 72;
foreach ($strap as $i => $line) {
    text($img, 36 * $S, $s($textX + 2), $s($sy + $i * 52), $white, $font, $line);
}

if (! $hasIcon) {
    // Route motif along the lower part: green start -> bend around red camera -> black end.
    $start = [150, 485];
    $end = [1050, 485];
    $cam = [600, 465];
    $route = [
        $start,
        [330, 485],
        [450, 470],
        [520, 415],
        [600, 390],
        [680, 415],
        [750, 470],
        [870, 485],
        $end,
    ];
    $route = array_map(fn ($p) => [$s($p[0]), $s($p[1])], $route);
    thickLine($img, $route, $s(16), $white);

    // Camera: red dot with a pale halo marking the zone being avoided.
    imagefilledellipse($img, $s($cam[0]), $s($cam[1]), $s(124), $s(124), imagecolorallocatealpha($img, 255, 255, 255, 96));
    dot($img, $s($cam[0]), $s($cam[1]), $s(26), $red, $white);
    dot($img, $s($start[0]), $s($start[1]), $s(26), $green, $white);
    dot($img, $s($end[0]), $s($end[1]), $s(26), $ink, $white);
    $labelY = 580;
    text($img, 22 * $S, $s($start[0] - 38), $s($labelY), $pale, $font, 'START');
    text($img, 22 * $S, $s($cam[0] - 48), $s($labelY), $pale, $font, 'CAMERA');
    text($img, 22 * $S, $s($end[0] - 26), $s($labelY), $pale, $font, 'END');
} else {
    text($img, 24 * $S, $s($textX + 2), $s($sy + 130), $pale, $font, 'Free. Not affiliated with TfL.');
}

$final = imagecreatetruecolor($W, $H);
imagecopyresampled($final, $img, 0, 0, 0, 0, $W, $H, $W * $S, $H * $S);
imagepng($final, $out, 9);

$size = getimagesize($out);
printf("Wrote %s (%dx%d, %d bytes)%s\n", $out, $size[0], $size[1], filesize($out), $hasIcon ? ' with icon-mark' : '');
