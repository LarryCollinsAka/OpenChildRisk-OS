<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Services\AlertDemoLocations;
use Inertia\Inertia;
use Inertia\Response;

class MapDemoController extends Controller
{
    public function __invoke(): Response
    {
        $cameroon = AlertDemoLocations::districts('cameroon')
            ->whereNotNull('centroid_lat')
            ->whereNotNull('centroid_lng')
            ->with('state:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'state_id', 'centroid_lat', 'centroid_lng'])
            ->map(fn (District $district) => [
                'id' => $district->id,
                'name' => $district->name,
                'state' => $district->state?->name,
                'lat' => $district->centroid_lat,
                'lng' => $district->centroid_lng,
            ]);

        return Inertia::render('MapDemo', [
            'cameroon' => $cameroon,
            'nigeria' => [
                'source' => config('map-demo.nigeria.source'),
                'locations' => AlertDemoLocations::nigeriaMapLocations()
                    ->sortBy([['state', 'asc'], ['name', 'asc']])->values(),
            ],
        ]);
    }
}
