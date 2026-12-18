<?php

return [
    // KML folders that hold cameras; every other folder is ignored.
    'layers' => ['Juliemaps2705-1', 'JulieMaps2705-2', 'croydon sutton.csv', 'Bromley.csv'],

    // Source status word (lower case) => our status. Filled in by the import task.
    'status_map' => [],

    // Covered area as [minLng, minLat, maxLng, maxLat].
    'bbox' => [-0.52, 51.28, 0.34, 51.70],
];
