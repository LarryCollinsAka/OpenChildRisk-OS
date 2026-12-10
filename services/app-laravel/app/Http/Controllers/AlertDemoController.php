<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\User;
use App\Services\AlertDemoLocations;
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
        $country = AlertDemoLocations::country($request);
        $user = $request->user('web');

        if (! $user) {
            return Inertia::render('AlertDemo', ['country' => $country]);
        }

        abort_unless($user->active && $user->canCreateAlerts(), 403);

        $alerts = AlertDemoLocations::alerts($country, $user)->with(['district.state', 'riskScore']);

        $selected = $alertId ? (clone $alerts)->findOrFail($alertId) : null;
        $districts = AlertDemoLocations::districts($country)->with('state:id,name')->orderBy('name')->get();

        return Inertia::render('AlertDemo', [
            'country' => $country,
            'operator' => $user->name,
            'districts' => $districts->map(fn (District $district) => [
                'id' => $district->id,
                'name' => $district->name,
                'state' => $district->state?->name,
            ]),
            'scenario' => config('alert-demo.scenario'),
            'savedAlerts' => $alerts->latest()->orderByDesc('id')->limit(10)->get()->map(AlertDemoLocations::alertDetails(...)),
            'alert' => $selected ? AlertDemoLocations::alertDetails($selected) : null,
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $country = AlertDemoLocations::country($request);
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

        return to_route('alert-demo.show', AlertDemoLocations::routeCountry($country));
    }

    public function logout(Request $request): RedirectResponse
    {
        $country = AlertDemoLocations::country($request);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('alert-demo.show', AlertDemoLocations::routeCountry($country));
    }
}
