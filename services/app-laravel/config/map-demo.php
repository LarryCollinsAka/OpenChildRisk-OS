<?php

return [
    'nigeria' => [
        'source' => [
            'name' => 'GRID3 Nigeria Operational LGA Boundaries',
            'credit' => 'eHealth Africa and Proxy Logics (2020)',
            'credit_year' => 2020,
            'url' => 'https://services3.arcgis.com/BU6Aadhn6tbBEdyk/ArcGIS/rest/services/NGA_LGA_Boundaries_2/FeatureServer/0',
        ],
        'original_sample_codes' => ['19009', '20043', '124'],
        // WGS84 points verified inside the matching GRID3 polygons. Flood scores are fixed demo fixtures.
        'locations' => [
            ['code' => '19009', 'name' => 'Kaduna North', 'state' => 'Kaduna', 'lat' => 10.553996, 'lng' => 7.453010, 'risk' => 7.2],
            ['code' => '19010', 'name' => 'Kaduna South', 'state' => 'Kaduna', 'lat' => 10.497307, 'lng' => 7.402198, 'risk' => 6.4],
            ['code' => '19002', 'name' => 'Chikun', 'state' => 'Kaduna', 'lat' => 10.420228, 'lng' => 7.313580, 'risk' => 4.8],
            ['code' => '19004', 'name' => 'Igabi', 'state' => 'Kaduna', 'lat' => 10.742379, 'lng' => 7.526049, 'risk' => 3.2],
            ['code' => '20043', 'name' => 'Kano Municipal', 'state' => 'Kano', 'lat' => 11.983532, 'lng' => 8.526892, 'risk' => 5.6],
            ['code' => '20030', 'name' => 'Fagge', 'state' => 'Kano', 'lat' => 12.032122, 'lng' => 8.517379, 'risk' => 6.8],
            ['code' => '20024', 'name' => 'Dala', 'state' => 'Kano', 'lat' => 12.029646, 'lng' => 8.489673, 'risk' => 3.9],
            ['code' => '124', 'name' => 'Maiduguri', 'state' => 'Borno', 'lat' => 11.833519, 'lng' => 13.134205, 'risk' => 8.6],
            ['code' => '113', 'name' => 'Jere', 'state' => 'Borno', 'lat' => 11.940512, 'lng' => 13.183210, 'risk' => 8.2],
            ['code' => '123', 'name' => 'Monguno', 'state' => 'Borno', 'lat' => 12.577541, 'lng' => 13.628373, 'risk' => 5.2],
            ['code' => '18005', 'name' => 'Guri', 'state' => 'Jigawa', 'lat' => 12.642996, 'lng' => 10.474108, 'risk' => 8.4],
            // The source spells Birniwa "Biriniwa". GRID3 code 18021 identifies the polygon.
            ['code' => '18021', 'name' => 'Birniwa', 'state' => 'Jigawa', 'lat' => 12.818647, 'lng' => 10.072179, 'risk' => 7.6],
            ['code' => '18026', 'name' => 'Jahun', 'state' => 'Jigawa', 'lat' => 12.057900, 'lng' => 9.558002, 'risk' => 4.4],
            ['code' => '18020', 'name' => 'Ringim', 'state' => 'Jigawa', 'lat' => 12.165988, 'lng' => 9.110114, 'risk' => 3.4],
        ],
    ],
];
