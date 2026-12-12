<?php

namespace App\Services;

use App\Models\District;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RiskEngineService
{
    protected string $baseUrl;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.risk_engine.url'), '/');
    }

    /**
     * Send climate inputs to the Python risk engine and return the assessment.
     *
     * @throws RequestException
     */
    public function evaluate(array $payload): array
    {
        $districtId = $payload['district_id'] ?? null;
        if (! is_string($districtId) || ! Str::isUuid($districtId)
            || ! District::query()->operational()->whereKey($districtId)->exists()) {
            throw new \DomainException('This district is ineligible for operational processing.');
        }

        return Http::timeout(10)
            ->post("{$this->baseUrl}/api/v1/risk/evaluate", $payload)
            ->throw()
            ->json();
    }
}
