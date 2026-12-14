-- Apply after Laravel migrations. No runtime grants on provider secrets or tokens.
\set ON_ERROR_STOP on
BEGIN;
GRANT SELECT ON countries, states, districts, district_translations, languages,
    indicators, population_groups, users, organizations, permissions, roles, model_has_permissions,
    model_has_roles, role_has_permissions, hazard_types, hazard_categories,
    risk_scores, alerts TO ocr_runtime;
GRANT SELECT (active, deleted_at) ON data_sources TO ocr_runtime;
GRANT INSERT ON risk_scores, alerts TO ocr_runtime;
COMMIT;
