<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Services\AlertDemoLocations;
use App\Services\NigeriaPilotLocations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MapDemoController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $cameroon = AlertDemoLocations::districts()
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
            'initialCountry' => $request->query('country') === 'nigeria' ? 'NGA' : 'CMR',
            'cameroon' => $cameroon,
            'nigeria' => [
                'source' => config('map-demo.nigeria.source'),
                'locations' => NigeriaPilotLocations::geography(),
            ],
        ]);
    }
}
