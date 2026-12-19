# Northern Nigeria map demo

The pilot map opens on Cameroon. The Nigeria dashboard and pilot map share 14 seeded LGAs and district IDs. Both surfaces display geography while risk assessment and alerts are pending local validation.

| State | Pilot LGAs and GRID3 codes |
| --- | --- |
| Borno | Jere (113), Maiduguri (124), Monguno (123) |
| Jigawa | Birniwa (18021), Guri (18005), Jahun (18026), Ringim (18020) |
| Kaduna | Chikun (19002), Igabi (19004), Kaduna North (19009), Kaduna South (19010) |
| Kano | Dala (20024), Fagge (20030), Kano Municipal (20043) |

The [configuration](../services/app-laravel/config/map-demo.php) displays Birniwa for the source label Biriniwa. Identifier 18021 links them. The First Schedule lists each LGA under the state shown. The demo points were derived with PostGIS `ST_PointOnSurface` from the corresponding GRID3 administrative level 2 polygons in EPSG:4326. Each point rounded to six decimal places was checked with `ST_Contains` against its source polygon. The pins represent locations within the LGAs. The boundary layer credits eHealth Africa and Proxy Logics (2020) for GRID3. The basemap is OpenStreetMap. [Constitution of Nigeria, First Schedule](https://lawsofnigeria.placng.org/laws/C23.pdf#page=134), [GRID3 polygon layer](https://services3.arcgis.com/BU6Aadhn6tbBEdyk/ArcGIS/rest/services/NGA_LGA_Boundaries_2/FeatureServer/0).

On the dashboard, select **Nigeria** in the country menu. The four cards count LGAs by state. Choose a blue marker, a named LGA button or **Find an LGA on the map** to see the selected point, GRID3 identifier and coordinates. **All locations** clears the selection and fits the map to the pilot. Switching back to Cameroon clears the selection too. The blue shades distinguish selection only. The points do not outline LGA boundaries.

## Run the walkthrough

1. Set up the root environment file and application key. Use a fresh isolated local database. The following commands start a new stack and explicitly authorize local fixture users for the sign-in walkthrough. Skip the last command for map-only review. [README quick start](../README.md#quick-start).
2. Start Compose with the demo enabled, then migrate and seed the database.

   ```bash
   ALERT_DEMO_ENABLED=true docker compose up -d --build --wait
   docker compose exec -T app php artisan migrate --no-interaction
   docker compose exec -T app php artisan db:seed --no-interaction
   docker compose exec -T -e OCR_ALLOW_LOCAL_USERS=1 app php artisan db:seed --class=UserSeeder --no-interaction
   ```

3. Open the dashboard and choose **Open pilot map demo**. Select **Nigeria** to fit the map to all 14 LGAs. Choose a **Pilot LGA** to center its pin and show its state and coordinates. Choose **All locations** to restore the full view.
4. Select Jere or another LGA using the list or its marker. Check the state, GRID3 identifier and coordinates, and pan and zoom the map. Nigeria has no alert action. The map and Nigeria dashboard require `ALERT_DEMO_ENABLED=true`. With the flag unset or false both return 404, and the Cameroon dashboard remains available. The flag leaves the operational eligibility rules in force.
5. Switch back to **Cameroon**. With `ALERT_DEMO_ENABLED=true`, choose **Run the simulated Cameroon alert**, sign in as an authorized demo operator, and generate and reopen the Mora alert. The fixed simulation produces **8.4 / 10** and **420** as an uncalibrated illustration. [Cameroon alert walkthrough](../services/app-laravel/README.md#run-the-dashboard-alert-demo).

The automated [local production Compose check](VERIFY-PRODUCTION-COMPOSE.md) enables the demo and checks the Cameroon and Nigeria map data over HTTPS before running the existing alert workflow.

## How the locations fit the district model

The Cameroon seeders create Far North and East records in `districts` and link them to the existing country and state catalog. The operational dashboard reads active district coordinates and joins them to risk scores. The pilot map uses the same stored Cameroon locations and shows their state names.

An LGA fits the district model as an administrative level 2 area. The existing schema can link a Nigerian district to its country and state, store a point in `centroid_lat` and `centroid_lng`, record an external source and code, and later hold a polygon in `geom`. The [pilot configuration](../services/app-laravel/config/map-demo.php) records the GRID3 codes and points. The seeder creates geographic records for the map and dashboard. GRID3 lists Birniwa as Biriniwa under code `18021`.

Inactive districts and the pilot's `NG-GRID3-` records are excluded from operational assessment, CHIRPS ingestion, conflict district assignment and alert generation. Conflict assignment requires event country evidence that matches the ingestion country, plus an eligible nearby district in that country. Existing Nigeria demo alerts are retained in storage and omitted from ordinary views. The public development proxy exposes the Python health check while Laravel handles district scoring and alert authorization.

Nigerian scoring remains deferred until local partners and the project agree on evidence sources, coverage, seasonality, denominators, outcome definitions, model validation and operational release criteria. Eastern Nigeria remains out of scope.

## Map tiles and privacy

Both dashboards and the pilot map use the [OpenStreetMap standard tile service](https://operations.osmfoundation.org/policies/tiles/). Leaflet sends the site origin on cross-origin tile requests. The URL path, selected district and query parameters stay out of the referrer. The tile provider can still see the requested map area and client IP. Keep attribution visible and let the browser cache tiles normally.

The browser check intercepts tile requests and serves a local placeholder. It tests the requested URL, referrer and attribution without depending on the public service. For a live smoke check, open each map once with normal browser caching and confirm the background renders without a block notice. Check that the tile request Referer contains only the site origin. Keep the staging no-referrer policy for other requests.

## Regression checks

Run the Laravel tests with SQLite in memory, array cache and sessions and a synchronous queue. For the browser test, make `playwright-core` and its Chromium available and run against a seeded disposable Compose project. Run the browser check with the flag enabled for the walkthrough, and use `--disabled` when the flag is unset or false to verify the route and navigation gates.

```bash
cd services/app-laravel
php artisan test --filter AlertSecurityTest
cd ../..
node infrastructure/verification/check-pilot-map.cjs https://localhost:18443
bash infrastructure/verification/verify-production-compose.sh
```
