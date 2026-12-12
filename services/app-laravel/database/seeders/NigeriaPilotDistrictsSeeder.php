<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\District;
use App\Models\State;
use App\Services\NigeriaPilotLocations;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class NigeriaPilotDistrictsSeeder extends Seeder
{
    public function run(): void
    {
        $country = Country::query()->where('iso3', 'NGA')->firstOrFail();
        $states = State::query()->where('country_id', $country->id)->pluck('id', 'name');

        DB::transaction(function () use ($country, $states) {
            foreach (NigeriaPilotLocations::configured() as $code => $location) {
                $stateId = $states->get($location['state'])
                    ?? throw new \RuntimeException('Missing Nigerian state: '.$location['state']);
                $district = District::firstOrNew(['code' => $code]);

                if (! $district->exists) {
                    $district->id = Uuid::uuid5(Uuid::NAMESPACE_URL, config('map-demo.nigeria.source.url').'/'.$location['code'])->toString();
                }

                $district->forceFill([
                    'name' => $location['name'],
                    'country_id' => $country->id,
                    'state_id' => $stateId,
                    'admin_level' => 'ADM2',
                    'district_type' => 'LGA',
                    'external_source' => 'GRID3',
                    'external_id' => $location['code'],
                    'centroid_lat' => $location['lat'],
                    'centroid_lng' => $location['lng'],
                    'active' => false,
                ])->save();
            }
        });
    }
}
