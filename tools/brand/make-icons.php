<?php

// Makes every icon size the site needs from resources/brand/icon-1024.png.
// Run: php tools/brand/make-icons.php

$root = dirname(__DIR__, 2);
$source = $root.'/resources/brand/icon-1024.png';
if (! is_file($source)) {
    fwrite(STDERR, "Missing {$source}\n");
    exit(1);
}
$src = imagecreatefrompng($source);
[$w, $h] = [imagesx($src), imagesy($src)];

$png = function (int $px) use ($src, $w, $h): string {
    $out = imagecreatetruecolor($px, $px);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagecopyresampled($out, $src, 0, 0, 0, 0, $px, $px, $w, $h);
    ob_start();
    imagepng($out, null, 9);

    return ob_get_clean();
};

@mkdir($root.'/public/icons', 0755, true);
foreach ([32, 180, 192, 512] as $px) {
    file_put_contents("{$root}/public/icons/icon-{$px}.png", $png($px));
}

// favicon.ico: a directory of PNG images, which every current browser reads.
$sizes = [16, 32, 48];
$images = array_map($png, $sizes);
$ico = pack('vvv', 0, 1, count($sizes));
$offset = 6 + 16 * count($sizes);
foreach ($sizes as $i => $px) {
    $ico .= pack('CCCCvvVV', $px, $px, 0, 0, 1, 32, strlen($images[$i]), $offset);
    $offset += strlen($images[$i]);
}
file_put_contents($root.'/public/favicon.ico', $ico.implode('', $images));

echo "Wrote favicon.ico and icons/icon-{32,180,192,512}.png\n";
