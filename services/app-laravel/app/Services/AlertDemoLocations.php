<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\District;
use App\Models\RiskScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AlertDemoLocations
{
    public static function districts(): Builder
    {
        return District::query()->operational()->inCountry('CMR');
    }

    public static function alerts(User $operator): Builder
    {
        return Alert::query()
            ->where('organization_id', $operator->organization_id)
            ->whereIn('district_id', self::districts()->select('id'))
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
}
