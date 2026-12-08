# Northern Nigeria map demo

The dashboard demo opens on Cameroon. The Nigeria option is a small geography sample spanning Kaduna, Kano, and Borno. Each state contributes one LGA a presenter can identify by name.

| LGA | State | GRID3 LGA code | WGS84 latitude, longitude |
| --- | --- | --- | --- |
| Kaduna North | Kaduna | `19009` | `10.553996, 7.453010` |
| Kano Municipal | Kano | `20043` | `11.983532, 8.526892` |
| Maiduguri | Borno | `124` | `11.833519, 13.134205` |

The First Schedule lists each LGA under the state shown. The demo points were derived with PostGIS `ST_PointOnSurface` from the corresponding GRID3 administrative level 2 polygons in EPSG:4326. Each point rounded to six decimal places was checked with `ST_Contains` against its source polygon. The pins represent locations within the LGAs. The boundary layer credits eHealth Africa and Proxy Logics (2020) for GRID3. The basemap is OpenStreetMap. [Constitution of Nigeria, First Schedule](https://lawsofnigeria.placng.org/laws/C23.pdf#page=134), [GRID3 polygon layer](https://services3.arcgis.com/BU6Aadhn6tbBEdyk/ArcGIS/rest/services/NGA_LGA_Boundaries_2/FeatureServer/0).

## Run the walkthrough

1. Set up the root environment file and application key. Use a fresh local Compose database for the seeded accounts. [README quick start](../README.md#-quick-start).
2. Start Compose with the demo enabled, then migrate and seed the database.

   ```bash
   ALERT_DEMO_ENABLED=true docker compose up -d --build --wait
   docker compose exec -T app php artisan migrate --no-interaction
   docker compose exec -T app php artisan db:seed --no-interaction
   ```

3. Open the dashboard and choose **Open pilot map demo**. Select **Nigeria**, then choose a **Sample LGA**. The map centers the selected pin and shows its state and coordinates.
4. Switch back to **Cameroon**. Choose **Run the simulated Cameroon alert**, sign in as an authorized demo operator, and generate and reopen the Mora alert. The established result is **8.4 / 10** and **420** children estimated at risk in the simulated scenario. [Cameroon alert walkthrough](../services/app-laravel/README.md#run-the-dashboard-alert-demo).

The automated [local production Compose check](VERIFY-PRODUCTION-COMPOSE.md) enables the demo and checks the Cameroon and Nigeria map data over HTTPS before running the existing alert workflow.

## How the locations fit the district model

The Cameroon seeders create Far North and East records in `districts` and link them to the existing country and state catalog. The operational dashboard reads active district coordinates and joins them to risk scores. The pilot map uses the same stored Cameroon locations and shows their state names.

An LGA fits the district model as an administrative level 2 area. The existing schema can link a Nigerian district to its country and state, store a point in `centroid_lat` and `centroid_lng`, record an external source and code, and later hold a polygon in `geom`. This demo keeps the GRID3 sample in [map configuration](../services/app-laravel/config/map-demo.php) so the points stay outside operational district tables, alerts, scoring, and ingestion until reviewed.

The Nigerian pins represent real geography. The Cameroon alert uses fixed rainfall, temperature, sanitation, and under-five population inputs from [the alert demo configuration](../services/app-laravel/config/alert-demo.php). Those inputs and the resulting score are illustrative. Observed conditions, reports verified by local partners, and uncertain forecasts are future evidence categories for the service-access workflow. Nigeria-specific scoring and Eastern Nigeria are outside this ticket.
