# Cameroon demonstration

Far North and East district fixtures support the dashboard. The [operational selector](../services/app-laravel/app/Models/District.php) requires an active district and excludes pilot-prefixed codes. Country filtering is a separate constraint. Eligibility describes software behavior only.

For Mora, [sign in through the demonstration](../services/app-laravel/README.md) with an active operator authorized to create alerts in their organization. Only that organization's demo history is available through the workflow. Demo scores and alerts are excluded from ordinary dashboard totals. The [simulation outputs](RISK_ENGINE.md) are unvalidated.
