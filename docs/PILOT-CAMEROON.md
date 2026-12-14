# Cameroon demonstration

The map starts in the Far North. The dashboard count, snapshot and authorized simulation selector include 11 active Cameroon fixtures.

| Region | Districts in the seed data |
| --- | --- |
| [Far North](../services/app-laravel/database/seeders/FarNorthCameroonDistrictsSeeder.php) | Mora, Makary, Kousseri, Yagoua, Maroua, Kolofata, Logone-Birni |
| [East](../services/app-laravel/database/seeders/BertouaDistrictsSeeder.php) | Bertoua, Batouri, Yokadouma, Abong-Mbang |

These are application labels. The fixtures do not establish current administrative coverage, population, conflict severity, facility status or water, sanitation and hygiene conditions. The [eligibility filter](../services/app-laravel/app/Models/District.php) requires an active district outside the reserved Nigerian pilot codes. The Cameroon demo adds a country check.

## Follow a simulated alert

1. Enable the demonstration and [sign in](../services/app-laravel/README.md#run-the-dashboard-alert-demo) as an authorized operator. Select Mora.
2. Submit the [fixed scenario](../services/app-laravel/config/alert-demo.php) once. It supplies 200 mm rainfall, 40 °C, 30% sanitation coverage and 1,000 children under five. These are invented inputs.
3. Inspect the explanation and reopen the saved result. The Python example returns 8.4/10 and an illustrative 420 children. No message is sent and no case is confirmed.

The operator sees their organization's demo history. Sample dashboard alerts are separate. Simulated results stay outside ordinary assessments and alert totals. [Calculation limits and classification differences](RISK_ENGINE.md).
