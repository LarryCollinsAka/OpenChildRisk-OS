<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\District;
use App\Models\RiskScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class AlertDemoLocations
{
    public const COUNTRIES = ['cameroon' => 'CMR', 'nigeria' => 'NGA'];

    public static function country(Request $request): string
    {
        return $request->validate(['country' => ['sometimes', 'required', Rule::in(array_keys(self::COUNTRIES))]])['country']
            ?? 'cameroon';
    }

    public static function nigeriaFixtures(): array
    {
        return collect(config('map-demo.nigeria.locations'))
            ->keyBy(fn (array $location) => 'NG-GRID3-'.$location['code'])
            ->all();
    }

    public static function nigeriaMapLocations(): Collection
    {
        $districts = self::districts('nigeria')->get()->keyBy('code');

        return collect(self::nigeriaFixtures())->map(function (array $fixture, string $code) use ($districts) {
            $district = $districts->get($code);

            return $district ? [
                'id' => $district->id,
                'name' => $fixture['name'],
                'state' => $fixture['state'],
                'lat' => $district->centroid_lat,
                'lng' => $district->centroid_lng,
                'risk' => $fixture['risk'],
                'factors' => $fixture['factors'] ?? 'Demo score; contributing factors not recorded.',
            ] : null;
        })->filter()->values();
    }

    public static function districts(string $country): Builder
    {
        $districts = District::query()->whereHas('country', fn (Builder $query) =>
            $query->where('iso3', self::COUNTRIES[$country]));

        // Pilot locations are inactive for operational ingestion and assessment.
        return $country === 'nigeria'
            ? $districts->whereIn('code', array_keys(self::nigeriaFixtures()))
            : $districts->where('active', true);
    }

    public static function alerts(string $country, User $operator): Builder
    {
        return Alert::query()
            ->where('organization_id', $operator->organization_id)
            ->whereIn('district_id', self::districts($country)->select('id'))
            ->whereHas('riskScore', fn (Builder $query) =>
                $query->where('calculation_source', RiskScore::DEMO_SOURCE));
    }

    public static function alertDetails(Alert $alert): array
    {
        return [
            'id' => $alert->id,
            'district_id' => $alert->district_id,
            'district' => $alert->district->name,
            'state' => $alert->district->state?->name,
            'status' => $alert->status,
            'score' => $alert->riskScore->score,
            'severity' => $alert->severity,
            'reason' => $alert->riskScore->reason,
            'children' => $alert->riskScore->children_at_risk,
            'action' => $alert->recommended_action,
        ];
    }

    public static function routeCountry(string $country): array
    {
        return $country === 'nigeria' ? ['country' => $country] : [];
    }
}
