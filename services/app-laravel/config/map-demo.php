<?php

return [
    'nigeria' => [
        'source' => [
            'name' => 'GRID3 Nigeria Operational LGA Boundaries',
            'url' => 'https://services3.arcgis.com/BU6Aadhn6tbBEdyk/ArcGIS/rest/services/NGA_LGA_Boundaries_2/FeatureServer/0',
        ],
        // WGS84 points on the source polygons, with the original GRID3 LGA codes.
        'locations' => [
            ['code' => '19009', 'name' => 'Kaduna North', 'state' => 'Kaduna', 'lat' => 10.553996, 'lng' => 7.453010],
            ['code' => '20043', 'name' => 'Kano Municipal', 'state' => 'Kano', 'lat' => 11.983532, 'lng' => 8.526892],
            ['code' => '124', 'name' => 'Maiduguri', 'state' => 'Borno', 'lat' => 11.833519, 'lng' => 13.134205],
        ],
    ],
];
