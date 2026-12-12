<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\District;
use App\Models\RiskScore;
use App\Services\AlertDemoLocations;
use App\Services\RiskEngineService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AlertController extends Controller
{
    public function __construct(protected RiskEngineService $riskEngine) {}

    public function generate(Request $request): JsonResponse
    {
        abort_unless($request->user()->canCreateAlerts(), 403);

        [$district, $alert, $result] = $this->createAlert($request, 'api');

        return response()->json([
            'alert_id'          => $alert->id,
            'district'          => $district->name,
            'risk_level'        => $result['risk_level'],
            'score'             => $result['score'],
            'children_affected' => $result['children_at_risk'],
            'message'           => $result['message'],
            'priority_score'    => $result['score'],
            'access_level'      => 'unknown',
            'capacity_status'   => 'unknown',
        ], 201);
    }

    public function generateDemo(Request $request): RedirectResponse
    {
        $user = $request->user('web');

        abort_unless($user, 401);
        abort_unless($user->active && $user->canCreateAlerts(), 403);

        $request->merge(config('alert-demo.scenario'));

        [, $alert] = $this->createAlert($request, RiskScore::DEMO_SOURCE, $user->organization_id);

        return to_route('alert-demo.show', ['alertId' => $alert->id]);
    }

    private function createAlert(
        Request $request,
        string $source,
        ?string $organizationId = null,
    ): array {
        $data = $request->validate([
            'district_id'         => ['required', 'uuid', Rule::exists('districts', 'id')],
            'country'             => ['sometimes', 'required', 'string'],
            'rainfall_mm'         => 'required|numeric|min:0',
            'temperature'         => 'required|numeric',
            'sanitation_coverage' => 'required|numeric|between:0,1',
            'under5_population'   => 'required|integer|min:0',
        ]);

        $country = match (strtolower($data['country'] ?? '')) {
            '' => null,
            'cameroon' => 'CMR',
            'nigeria' => 'NGA',
            default => strtoupper($data['country']),
        };
        $eligible = $source === RiskScore::DEMO_SOURCE
            ? AlertDemoLocations::districts()
            : District::query()->operational();
        if ($country !== null) {
            $eligible->inCountry($country);
        }

        $district = $eligible->find($data['district_id']);
        if (! $district) {
            throw ValidationException::withMessages(['district_id' => 'Select an eligible district in the requested country.']);
        }
        unset($data['country']);

        // Resolve hazard_type_id from hazard_types table
        $hazardTypeId = DB::table('hazard_types')
            ->where('name', 'like', '%Cholera%')
            ->value('id');

        try {
            $result = $this->riskEngine->evaluate($data);
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages(['district_id' => $exception->getMessage()]);
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            if ($source === RiskScore::DEMO_SOURCE) {
                throw ValidationException::withMessages(['district_id' => 'The risk engine is unavailable. Try again shortly.']);
            }

            abort(503, 'The risk engine is unavailable.');
        }

        // Map risk_level → severity (varchar) and priority (int 1-5)
        $severity = match ($result['risk_level']) {
            'HIGH'   => 'HIGH',
            'MEDIUM' => 'MEDIUM',
            default  => 'LOW',
        };
        $priority = match ($result['risk_level']) {
            'HIGH'   => 3,
            'MEDIUM' => 2,
            default  => 1,
        };

        $alert = DB::transaction(function () use (
            $data, $district, $result, $hazardTypeId, $severity, $priority, $source, $organizationId
        ) {
            $riskScore = RiskScore::create([
                'district_id'        => $district->id,
                'hazard_type_id'     => $hazardTypeId,
                'score'              => $result['score'],
                'risk_level'         => $result['risk_level'],
                'reason'             => $result['reason'],
                'children_at_risk'   => $result['children_at_risk'],
                'time_window_days'   => $result['time_window_days'],
                'input_data'         => $data,
                'risk_engine'        => 'cholera_v1',
                'calculation_source' => $source,
                'calculated_at'      => now(),
                'metadata'           => $result,
            ]);

            return Alert::create([
                'district_id'        => $district->id,
                'hazard_type_id'     => $hazardTypeId,
                'risk_score_id'      => $riskScore->id,
                'organization_id'   => $organizationId,
                'title'              => "{$result['risk_level']} cholera risk in {$district->name}",
                'message'            => $result['message'],
                'recommended_action' => $result['action'],
                'severity'           => $severity,
                'priority'           => $priority,
                'status'             => 'pending',
                'metadata'           => $result,
            ]);
        });

        return [$district, $alert, $result];
    }
}
