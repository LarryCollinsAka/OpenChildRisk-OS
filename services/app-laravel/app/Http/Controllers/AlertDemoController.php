<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\District;
use App\Models\RiskScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AlertDemoController extends Controller
{
    public function show(Request $request, ?string $alertId = null): Response
    {
        $user = $request->user('web');

        if (! $user) {
            return Inertia::render('AlertDemo');
        }

        abort_unless($user->active && $user->canCreateAlerts(), 403);

        $alerts = Alert::query()
            ->where('organization_id', $user->organization_id)
            ->whereHas('riskScore', fn (Builder $query) => $query
                ->where('calculation_source', RiskScore::DEMO_SOURCE));

        $selected = $alertId
            ? (clone $alerts)->with(['district', 'riskScore'])->findOrFail($alertId)
            : null;

        return Inertia::render('AlertDemo', [
            'operator' => $user->name,
            'districts' => District::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'scenario' => config('alert-demo.scenario'),
            'savedAlerts' => $alerts->latest()->orderByDesc('id')->limit(10)->get(['id', 'title']),
            'alert' => $selected ? [
                'id' => $selected->id,
                'district' => $selected->district->name,
                'status' => $selected->status,
                'score' => $selected->riskScore->score,
                'severity' => $selected->severity,
                'reason' => $selected->riskScore->reason,
                'children' => $selected->riskScore->children_at_risk,
                'action' => $selected->recommended_action,
            ] : null,
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->attemptWhen($credentials, fn (User $user) => $user->active && $user->canCreateAlerts())) {
            throw ValidationException::withMessages([
                'email' => 'Sign in with an active account that can create alerts.',
            ]);
        }

        $request->session()->regenerate();

        return to_route('alert-demo.show');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('alert-demo.show');
    }
}
