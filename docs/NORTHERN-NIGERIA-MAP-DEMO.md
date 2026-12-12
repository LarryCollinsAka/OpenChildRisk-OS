# Northern Nigeria map demo

The pilot map opens on Cameroon. Nigeria uses the same 14 seeded LGAs and district IDs as the main dashboard.

| State | Pilot LGAs |
| --- | --- |
| Borno | Jere, Maiduguri, Monguno |
| Jigawa | Birniwa, Guri, Jahun, Ringim |
| Kaduna | Chikun, Igabi, Kaduna North, Kaduna South |
| Kano | Dala, Fagge, Kano Municipal |

The First Schedule lists each LGA under the state shown. The demo points were derived with PostGIS `ST_PointOnSurface` from the corresponding GRID3 administrative level 2 polygons in EPSG:4326. Each point rounded to six decimal places was checked with `ST_Contains` against its source polygon. The pins represent locations within the LGAs. The boundary layer credits eHealth Africa and Proxy Logics (2020) for GRID3. The basemap is OpenStreetMap. [Constitution of Nigeria, First Schedule](https://lawsofnigeria.placng.org/laws/C23.pdf#page=134), [GRID3 polygon layer](https://services3.arcgis.com/BU6Aadhn6tbBEdyk/ArcGIS/rest/services/NGA_LGA_Boundaries_2/FeatureServer/0).

## Run the walkthrough

1. Set up the root environment file and application key. Use a fresh local Compose database for the seeded accounts. [README quick start](../README.md#-quick-start).
2. Start Compose with the demo enabled, then migrate and seed the database.

   ```bash
   ALERT_DEMO_ENABLED=true docker compose up -d --build --wait
   docker compose exec -T app php artisan migrate --no-interaction
   docker compose exec -T app php artisan db:seed --no-interaction
   ```

3. Open the dashboard and choose **Open pilot map demo**. Select **Nigeria** to fit the map to all 14 LGAs. Choose a **Pilot LGA** to center its pin and show its state and coordinates. Choose **All locations** to restore the full view.
4. With an LGA selected, choose **Run the simulated Nigeria alert**. Sign in if prompted, review the selected LGA, and choose **Generate demo alert**. Starting from **All locations** leaves the form at **Select an LGA**.
5. Switch back to **Cameroon**. Choose **Run the simulated Cameroon alert**, sign in as an authorized demo operator, and generate and reopen the Mora alert. The established result is **8.4 / 10** and **420** children estimated at risk in the simulated scenario. [Cameroon alert walkthrough](../services/app-laravel/README.md#run-the-dashboard-alert-demo).

The automated [local production Compose check](VERIFY-PRODUCTION-COMPOSE.md) enables the demo and checks the Cameroon and Nigeria map data over HTTPS before running the existing alert workflow.

## How the locations fit the district model

The Cameroon seeders create Far North and East records in `districts` and link them to the existing country and state catalog. The operational dashboard reads active district coordinates and joins them to risk scores. The pilot map uses the same stored Cameroon locations and shows their state names.

An LGA fits the district model as an administrative level 2 area. The existing schema can link a Nigerian district to its country and state, store a point in `centroid_lat` and `centroid_lng`, record an external source and code, and later hold a polygon in `geom`. The [pilot configuration](../services/app-laravel/config/map-demo.php) records the GRID3 codes and points. The Nigeria pilot seeder creates district records for the shared demo map and alert workflows. The pilot districts are inactive for operational ingestion and assessment. The commands and their services enforce active status and exclude `NG-GRID3-` pilot records independently of the demo configuration. Conflict assignment also requires matching event country evidence and an eligible nearby district in that country.

The Nigerian pins represent real geography. The Cameroon and Nigeria demo alerts use fixed rainfall, temperature, sanitation, and under-five population inputs from [the alert demo configuration](../services/app-laravel/config/alert-demo.php). Those inputs and the resulting score are illustrative. Observed conditions, reports verified by local partners, and uncertain forecasts are future evidence categories for the service-access workflow. Nigeria-specific scoring and Eastern Nigeria are outside this ticket.
