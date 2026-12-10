<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Indicator;
use App\Models\PopulationGroup;
use App\Models\DataSource;
use App\Models\RiskScore;
use App\Services\AlertDemoLocations;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $country = AlertDemoLocations::country($request);

        if ($country === 'nigeria') {
            abort_unless(config('alert-demo.enabled'), 404);

            return $this->nigeria($request);
        }

        // Latest risk score per district (one query, no N+1)
        $latestScores = RiskScore::select('district_id', 'score', 'risk_level', 'reason')
            ->whereIn('id', function ($sub) {
                $sub->select('id')
                    ->from('risk_scores as rs2')
                    ->whereNull('deleted_at')
                    ->where(function ($query) {
                        $query->whereNull('calculation_source')
                            ->orWhere('calculation_source', '!=', RiskScore::DEMO_SOURCE);
                    })
                    ->whereRaw('rs2.calculated_at = (
                        SELECT MAX(rs3.calculated_at)
                        FROM risk_scores rs3
                        WHERE rs3.district_id = rs2.district_id
                        AND rs3.deleted_at IS NULL
                        AND (rs3.calculation_source IS NULL OR rs3.calculation_source != ?)
                    )', [RiskScore::DEMO_SOURCE]);
            })
            ->get()
            ->keyBy('district_id');

        $districts = AlertDemoLocations::districts($country)
            ->select('id', 'name', 'code', 'centroid_lat', 'centroid_lng', 'population')
            ->get()
            ->map(function ($district) use ($latestScores) {
                $rs    = $latestScores->get($district->id);
                $score = $rs ? (float) $rs->score : null;
                $level = $rs ? $rs->risk_level : 'Unknown';

                return [
                    'id'         => $district->id,
                    'name'       => $district->name,
                    'lat'        => (float) $district->centroid_lat,
                    'lng'        => (float) $district->centroid_lng,
                    'risk'       => $score,
                    'risk_level' => $level,
                    'status'     => self::riskStatus($score),
                    'population' => $district->population
                        ? number_format($district->population / 1000, 1) . 'K'
                        : 'Unknown',
                    'factors'    => $rs?->reason ?? 'No assessment yet',
                ];
            });

        $stats = [
            'total_districts'        => $districts->count(),
            'total_indicators'       => Indicator::where('active', true)->count(),
            'total_population_groups'=> PopulationGroup::where('active', true)->count(),
            'total_data_sources'     => DataSource::where('active', true)->count(),
            'total_alerts'           => Alert::where('status', 'pending')
                ->whereIn('district_id', AlertDemoLocations::districts($country)->select('id'))
                ->whereDoesntHave('riskScore', fn ($query) => $query
                    ->where('calculation_source', RiskScore::DEMO_SOURCE))
                ->count(),
        ];

        return Inertia::render('Dashboard', [
            'country' => $country,
            'alertDemoEnabled' => config('alert-demo.enabled'),
            'mapDistricts' => $districts,
            'stats'        => $stats,
        ]);
    }

    private function nigeria(Request $request)
    {
        $fixtures = AlertDemoLocations::nigeriaFixtures();
        $districts = AlertDemoLocations::districts('nigeria')->get()->keyBy('code');
        $locations = collect($fixtures)->map(function (array $fixture, string $code) use ($districts) {
            $district = $districts->get($code);

            return $district ? [
                'id' => $district->id,
                'name' => $fixture['name'],
                'state' => $fixture['state'],
                'lat' => $district->centroid_lat,
                'lng' => $district->centroid_lng,
                'risk' => $fixture['risk'],
                'status' => self::riskStatus($fixture['risk']),
                'population' => null,
            ] : null;
        })->filter()->values();

        $operator = $request->user('web');
        $alerts = $operator?->active && $operator->canCreateAlerts()
            ? AlertDemoLocations::alerts('nigeria', $operator)
            : null;

        return Inertia::render('Dashboard', [
            'country' => 'nigeria',
            'alertDemoEnabled' => true,
            'mapDistricts' => $locations,
            'boundarySource' => config('map-demo.nigeria.source'),
            'stats' => [
                'total_districts' => $locations->count(),
                'total_states' => $locations->pluck('state')->unique()->count(),
                'total_alerts' => $alerts?->count(),
            ],
            'savedAlerts' => $alerts?->with(['district.state', 'riskScore'])->latest()->orderByDesc('id')
                ->limit(10)->get()->map(AlertDemoLocations::alertDetails(...)) ?? [],
        ]);
    }

    private static function riskStatus(?float $score): string
    {
        return match (true) {
            $score >= 8 => 'Critical',
            $score >= 6 => 'High',
            $score >= 4 => 'Medium',
            $score !== null => 'Low',
            default => 'No data',
        };
    }
}
