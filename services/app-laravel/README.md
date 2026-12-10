<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Run the dashboard alert demo

Use a disposable demo database with the Laravel migrations applied and the Cameroon district and cholera hazard fixtures loaded. Sign in with an active operator account that has `create_alerts` in its stored organization. [Database setup and seed verification](../../docs/VERIFY-LARAVEL-MIGRATIONS.md).

1. Start the Python risk engine and set `RISK_ENGINE_URL` in the Laravel environment to its base URL, for example `http://127.0.0.1:18749`.
2. Set `ALERT_DEMO_ENABLED=true` in the Laravel environment. If configuration is cached, run `php artisan config:clear`.
3. Build the frontend with `npm ci` and `npm run build`. Run Laravel with its application key and a working session store.
4. Open the dashboard and choose **Open alert demo**. Sign in, select a district, and choose **Generate demo alert**.
5. The fixed scenario should show **8.4 / 10** and **420** children under five estimated at risk. Refresh the alert page or reopen the alert from **Saved demo alerts** to confirm it was saved.

Demo alerts belong to the operator's organization and are excluded from the dashboard's operational map scores and pending-alert count.

## Run the Nigeria dashboard demo

With `ALERT_DEMO_ENABLED=true`, open the dashboard, switch **Country** to **Nigeria**, then choose **Open alert demo**. Sign in as a demo operator and select an LGA. The saved alert shows the simulated cholera scenario result and belongs to the operator’s organization. The dashboard shows fixed simulated flood-risk scores. It uses the existing dashboard bands of Critical at 8, High at 6, Medium at 4, and Low below 4. The Nigerian results display child-count estimates as unavailable.

A fresh `db:seed` loads all 14 pilot LGAs. To add only those locations to a local database that already has the seeded geography and accounts, run this from the repository root.

```bash
docker compose exec -T app php artisan db:seed --class=NigeriaPilotDistrictsSeeder --no-interaction
```

The [pilot configuration](config/map-demo.php) records GRID3 codes and the boundary source. The existing Kaduna North, Kano Municipal, and Maiduguri points were reused. The other points were derived from their matching GRID3 polygons with PostGIS `ST_PointOnSurface` in EPSG:4326. All 14 six-decimal points passed `ST_Contains` against their source polygons. GRID3 lists Birniwa as Biriniwa under code `18021`. The seeded districts are available to the demo workflow and excluded from active operational district lists.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
