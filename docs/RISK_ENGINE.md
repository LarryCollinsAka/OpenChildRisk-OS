# Experimental risk calculations

The conceptual combination of hazard, vulnerability, exposure and capacity is a design goal. Two distinct paths exist today.

- Laravel calls the [FastAPI service](../services/risk-engine-python/main.py) for a [cholera simulation](../services/risk-engine-python/engines/cholera.py) using district identity, rainfall, temperature, sanitation and under-five population. Laravel persists the result. The fixed Mora example returns 8.4/10 and 420. These are regression fixtures, not a probability or a count of observed cases.
- The [Laravel district assessment](../services/app-laravel/app/Services/RiskScoringService.php) combines climate (30%), conflict (25%), vulnerability (30%) and access (15%). These are model assumptions. The [CHIRPS rules](../services/app-laravel/app/Services/ChirpsService.php) are another distinct hazard calculation.

## Reading the Mora result

The [fixed example](PILOT-CAMEROON.md) combines rainfall (40%), sanitation gap (40%) and temperature (20%). The Python classifier uses High from 7, Medium from 4 and Low below 4. The illustrative under-five estimate multiplies the scenario population by the score divided by 20. For 1,000 children and 8.4 points this gives 420.

The [dashboard bands](../services/app-laravel/app/Http/Controllers/DashboardController.php) use Critical from 8, High from 6, Medium from 4 and Low from 0. A missing score remains unavailable. The simulated Mora result does not set a district band. Sample alert cards have separate example severities.

## Outstanding Phase 2 findings

1. Numeric substitutions can turn missing observations into apparent coverage. Completeness cannot establish confidence.
2. Partial periods and duplicate rainfall dates can distort anomalies against a full-period expectation.
3. Adjacent rows can span gaps rather than 48 hours. Current rule ordering makes the Medium category unreachable.
4. The Python score/20 exposure heuristic and separate population-based estimates lack outcome calibration. Do not interpret them as measured children affected.
5. Source, quality, freshness, simulation status and transformations do not reliably follow the evidence through scoring, storage and presentation.

Independent validation needs defined outcomes, denominators, representative observations, coverage and temporal checks, calibration and reproducible evidence lineage. No geography should use these outputs for operational decisions on the basis of software tests alone.
