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
    private const RISK_BANDS = [
        ['status' => 'Critical', 'minimum' => 8],
        ['status' => 'High', 'minimum' => 6],
        ['status' => 'Medium', 'minimum' => 4],
        ['status' => 'Low', 'minimum' => 0],
    ];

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
            'riskBands' => self::RISK_BANDS,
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
                'factors' => $fixture['factors'] ?? 'Demo score; contributing factors not recorded.',
            ] : null;
        })->filter()->values();

        $operator = $request->user('web');
        $alerts = $operator?->active && $operator->canCreateAlerts()
            ? AlertDemoLocations::alerts('nigeria', $operator)
            : null;

        $savedAlerts = $alerts?->with(['district.state', 'riskScore'])->latest()->orderByDesc('id')
            ->limit(10)->get() ?? collect();
        $now = now();
        $today = $now->copy()->startOfDay();

        return Inertia::render('Dashboard', [
            'country' => 'nigeria',
            'riskBands' => self::RISK_BANDS,
            'alertDemoEnabled' => true,
            'mapDistricts' => $locations,
            'boundarySource' => config('map-demo.nigeria.source'),
            'stats' => [
                'total_districts' => $locations->count(),
                'total_states' => $locations->pluck('state')->unique()->count(),
                'total_alerts' => $alerts?->count(),
            ],
            'savedAlerts' => $savedAlerts->map(AlertDemoLocations::alertDetails(...)),
            'recentActivity' => $savedAlerts->filter(fn (Alert $alert) => $alert->created_at?->between($today, $now))
                ->map(fn (Alert $alert) => [
                    'id' => $alert->id,
                    'location' => $alert->district->name,
                    'state' => $alert->district->state?->name,
                    'recordedAt' => $alert->created_at->toISOString(),
                ])->values(),
            'latestAlertAt' => $savedAlerts->first()?->created_at?->toISOString(),
        ]);
    }

    private static function riskStatus(?float $score): string
    {
        foreach (self::RISK_BANDS as $band) {
            if ($score !== null && $score >= $band['minimum']) {
                return $band['status'];
            }
        }

        return 'No data';
    }
}
