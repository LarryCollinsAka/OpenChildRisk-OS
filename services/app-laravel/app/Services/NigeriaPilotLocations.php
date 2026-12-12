<?php

namespace App\Services;

use App\Models\District;
use Illuminate\Support\Collection;

class NigeriaPilotLocations
{
    public static function configured(): array
    {
        return collect(config('map-demo.nigeria.locations'))
            ->keyBy(fn (array $location) => District::NIGERIA_PILOT_CODE_PREFIX.$location['code'])
            ->all();
    }

    public static function geography(): Collection
    {
        $locations = self::configured();

        return District::query()->inCountry('NGA')->whereIn('code', array_keys($locations))
            ->whereNotNull('centroid_lat')->whereNotNull('centroid_lng')
            ->get(['id', 'code', 'centroid_lat', 'centroid_lng'])
            ->map(fn (District $district) => [
                'id' => $district->id,
                'grid3Code' => $locations[$district->code]['code'],
                'name' => $locations[$district->code]['name'],
                'state' => $locations[$district->code]['state'],
                'lat' => $district->centroid_lat,
                'lng' => $district->centroid_lng,
            ])
            ->sortBy([['state', 'asc'], ['name', 'asc']])->values();
    }
}
