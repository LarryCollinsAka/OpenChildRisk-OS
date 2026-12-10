<?php

namespace App\Http\Controllers;

use App\Models\District;
use Inertia\Inertia;
use Inertia\Response;

class MapDemoController extends Controller
{
    public function __invoke(): Response
    {
        $cameroon = District::query()
            ->where('active', true)
            ->whereHas('country', fn ($query) => $query->where('iso3', 'CMR'))
            ->whereNotNull('centroid_lat')
            ->whereNotNull('centroid_lng')
            ->with('state:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'state_id', 'centroid_lat', 'centroid_lng'])
            ->map(fn (District $district) => [
                'code' => $district->id,
                'name' => $district->name,
                'state' => $district->state?->name,
                'lat' => $district->centroid_lat,
                'lng' => $district->centroid_lng,
            ]);

        $nigeria = config('map-demo.nigeria');
        $nigeria['locations'] = array_values(array_filter($nigeria['locations'], fn (array $location) =>
            in_array($location['code'], $nigeria['original_sample_codes'], true)));

        return Inertia::render('MapDemo', [
            'cameroon' => $cameroon,
            'nigeria' => $nigeria,
        ]);
    }
}
