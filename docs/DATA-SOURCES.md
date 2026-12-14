# Data sources and provenance

| Input | Current use and limits |
| --- | --- |
| [GRID3 and OpenStreetMap](NORTHERN-NIGERIA-MAP-DEMO.md) | Representative pilot points and map tiles. A point inside an LGA does not measure population or risk. External tile requests can disclose viewport information. |
| [Cameroon seed data](PILOT-CAMEROON.md) | Demonstration geography and scenarios. Treat fixed values as fixtures. |
| CHIRPS | Rainfall ingestion and derived hazard rules exist. Confirm dates, coverage, duplicates and units before interpreting any anomaly. |
| Conflict providers | [Ontology](CONFLICT_ONTOLOGY.md) and normalization code describe categories and matching. Provider confidence and deduplication are distinct from human verification. |

The bundled country, state and city registry supplies reference records. Verified pilot coverage is limited to the [Cameroon example](PILOT-CAMEROON.md) and [Nigerian geography](NORTHERN-NIGERIA-MAP-DEMO.md). Population, sanitation and conflict values in fixtures have no verified observation date.

A source catalog entry does not demonstrate live ingestion. Before adding data document license, geographic identifier, observation time, retrieval time, transformation, quality, verification and missingness. Never commit identifiable health data or provider credentials. See [lineage limitations](RISK_ENGINE.md).
