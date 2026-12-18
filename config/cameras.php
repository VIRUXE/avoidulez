<?php

return [
    // KML folders that hold cameras; every other folder is ignored.
    'layers' => ['Juliemaps2705-1', 'JulieMaps2705-2', 'croydon sutton.csv', 'Bromley.csv'],

    // Source status word (lower case) => our status. Anything not listed is 'unknown'.
    'status_map' => [
        'live' => 'live', 'cleaned' => 'live', 'repaired' => 'live', 'replaced' => 'live', 'working' => 'live',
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
];
