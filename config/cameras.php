<?php

return [
    // KML folders that hold cameras; every other folder is ignored. The main
    // "London ULEZ" map (juliemaps) stopped updating in May 2024; the two
    // volunteer maps that carried on contribute the layers below their own.
    'layers' => [
        'Juliemaps2705-1', 'JulieMaps2705-2', 'croydon sutton.csv', 'Bromley.csv',
        'Bromley&Croydon',
        'Bexley LEZ Cameras', 'Bexley Never Camera Here',
        'Bexley Cams On Poles with Cabinet', 'Bexley Cams On Traffic Lights',
        'Havering', 'Barking&Dagenham',
    ],

    // Source status word (lower case) => our status. Anything not listed is 'unknown'.
    'status_map' => [
        'live' => 'live', 'cleaned' => 'live', 'repaired' => 'live', 'replaced' => 'live', 'working' => 'live', 'installed' => 'live',
        'painted' => 'obscured', 'stickered' => 'obscured', 'covered' => 'obscured', 'foamed' => 'obscured', 'sprayed' => 'obscured',
        'polecut' => 'destroyed', 'cut' => 'destroyed', 'dead' => 'destroyed', 'nocam' => 'destroyed', 'burnt' => 'destroyed',
        'toasted' => 'destroyed', 'missing' => 'destroyed', 'poleonly' => 'destroyed', 'cabinetonly' => 'destroyed',
        'cabinetdamaged' => 'destroyed',
        // Spellings found in the real export.
        'paint' => 'obscured', 'spray' => 'obscured', 'sticker' => 'obscured', 'partsticker' => 'obscured',
        'gluelens' => 'obscured', 'blinded' => 'obscured', 'sandblasted' => 'obscured',
        'turned' => 'obscured', 'turnedaway' => 'obscured', 'notlooking' => 'obscured', 'pushedsideways' => 'obscured',
        'burntlens' => 'destroyed', 'lensburnt' => 'destroyed', 'cabinetburnt' => 'destroyed', 'boxburnt' => 'destroyed',
        'poleburnt' => 'destroyed', 'gutted' => 'destroyed', 'fried' => 'destroyed', 'scorched' => 'destroyed',
        'polonly' => 'destroyed', 'nocamera' => 'destroyed', 'cabinetdamage' => 'destroyed', 'boxdamage' => 'destroyed',
        'cabinetcut' => 'destroyed', 'cabinetdead' => 'destroyed', 'cabinettoppled' => 'destroyed', 'deadbox' => 'destroyed',
        'fuseremoved' => 'destroyed', 'dangling' => 'destroyed', 'damaged' => 'destroyed',
        'removed' => 'removed',
    ],

    // Covered area as [minLng, minLat, maxLng, maxLat].
    'bbox' => [-0.52, 51.28, 0.34, 51.70],

    // The My Maps exports the camera list comes from. "cameras:refresh"
    // fetches each URL, saves it over the file, and imports all of them.
    'sources' => [
        'london-ulez' => [
            'file' => 'data/raw/london-ulez.kml',
            'url' => 'https://www.google.com/maps/d/kml?mid=1qJMWOnogYHTbfqdp2GUeAFDD5MksWqE&forcekml=1',
        ],
        'bromley-croydon' => [
            'file' => 'data/raw/bromley-croydon.kml',
            'url' => 'https://www.google.com/maps/d/kml?mid=1hJlBRNOCxZi89eHbIw4m7LmSr-KVA2g&forcekml=1',
        ],
        'havering-barking' => [
            'file' => 'data/raw/havering-barking.kml',
            'url' => 'https://www.google.com/maps/d/kml?mid=1eHiEqqLrH-KVs9yGP73_Gu7VPBa_c2o&forcekml=1',
        ],
    ],
];
