<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_dashboard_renders_with_an_empty_database(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher'))),
            'database.default' => 'dashboard_testing',
            'inertia.pages.paths' => [resource_path('js/Pages')],
            'database.connections.dashboard_testing' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
        ]);

        $this->withoutVite();
        $this->createDashboardTables();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('mapDistricts', 0)
                ->where('stats.total_districts', 0)
                ->where('stats.total_indicators', 0)
                ->where('stats.total_population_groups', 0)
                ->where('stats.total_data_sources', 0)
                ->where('stats.total_alerts', 0)
            );
    }

    private function createDashboardTables(): void
    {
        // The full districts migration uses PostGIS. Include the columns
        // selected by the dashboard and the keys referenced by its migrations.
        Schema::create('countries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('iso3');
        });
        Schema::create('districts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('code');
            $table->uuid('country_id')->nullable();
            $table->decimal('centroid_lat', 10, 8)->nullable();
            $table->decimal('centroid_lng', 11, 8)->nullable();
            $table->integer('population')->nullable();
            $table->boolean('active')->default(true);
        });
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
        });
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
        });

        $migrations = [
            '2026_05_06_093604_create_hazard_types_table.php',
            '2026_05_06_093608_create_risk_scores_table.php',
            '2026_05_06_093610_create_alerts_table.php',
            '2026_05_07_182121_create_data_sources_table.php',
            '2026_05_11_002613_create_population_groups_table.php',
            '2026_05_11_003653_create_indicators_table.php',
        ];
        foreach ($migrations as $migration) {
            (require database_path("migrations/{$migration}"))->up();
        }
    }
}
