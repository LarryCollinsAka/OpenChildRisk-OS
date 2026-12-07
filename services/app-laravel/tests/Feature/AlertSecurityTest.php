<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RiskEngineService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class AlertSecurityTest extends TestCase
{
    public function test_alert_generation_requires_authentication_before_running_the_risk_engine(): void
    {
        $riskEngine = Mockery::mock(RiskEngineService::class);
        $riskEngine->shouldNotReceive('evaluate');
        $this->app->instance(RiskEngineService::class, $riskEngine);

        $response = $this->postJson('/api/alerts/generate', []);

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_generate_an_alert(): void
    {
        $this->createAlertTables();

        $districtId = (string) Str::uuid();
        $hazardTypeId = (string) Str::uuid();
        DB::table('districts')->insert(['id' => $districtId, 'name' => 'Test District']);
        DB::table('hazard_types')->insert([
            'id' => $hazardTypeId,
            'name' => 'Cholera',
            'code' => 'cholera',
            'category' => 'disease',
        ]);

        $user = new User;
        $user->id = (string) Str::uuid();
        Sanctum::actingAs($user);

        $payload = [
            'district_id' => $districtId,
            'rainfall_mm' => 120,
            'temperature' => 30,
            'sanitation_coverage' => 0.4,
            'under5_population' => 1000,
        ];

        $this->mock(RiskEngineService::class)
            ->shouldReceive('evaluate')
            ->once()
            ->with($payload)
            ->andReturn([
                'score' => 8.5,
                'risk_level' => 'HIGH',
                'reason' => 'Heavy rainfall and low sanitation coverage.',
                'children_at_risk' => 250,
                'time_window_days' => 7,
                'message' => 'High cholera risk in Test District.',
                'action' => 'Pre-position oral rehydration supplies.',
            ]);

        $response = $this->postJson('/api/alerts/generate', $payload);

        $response->assertCreated()
            ->assertJsonPath('district', 'Test District')
            ->assertJsonPath('risk_level', 'HIGH')
            ->assertJsonPath('score', 8.5);

        $this->assertDatabaseHas('risk_scores', [
            'district_id' => $districtId,
            'hazard_type_id' => $hazardTypeId,
            'risk_level' => 'HIGH',
            'score' => 8.5,
        ]);

        $this->assertDatabaseHas('alerts', [
            'id' => $response->json('alert_id'),
            'district_id' => $districtId,
            'hazard_type_id' => $hazardTypeId,
            'risk_score_id' => DB::table('risk_scores')->where('district_id', $districtId)->value('id'),
            'severity' => 'HIGH',
            'status' => 'pending',
        ]);
    }

    private function createAlertTables(): void
    {
        config([
            'database.default' => 'alert_testing',
            'database.connections.alert_testing' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
        ]);

        // The full schema requires PostGIS. Provide only the referenced tables
        // needed by the portable hazard, risk score, and alert migrations.
        Schema::create('districts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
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
        ];
        foreach ($migrations as $migration) {
            (require database_path("migrations/{$migration}"))->up();
        }
    }
}
