<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\User;
use App\Services\RiskEngineService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\PermissionRegistrar;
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

    public function test_alert_generation_requires_a_stored_organization(): void
    {
        Sanctum::actingAs(new User);
        $this->mock(RiskEngineService::class)->shouldNotReceive('evaluate');

        $this->postJson('/api/alerts/generate', [])->assertForbidden();
    }

    public function test_alert_generation_rejects_permission_from_another_organization(): void
    {
        $this->createAlertTables();

        $user = new User;
        $user->id = (string) Str::uuid();
        $user->organization_id = (string) Str::uuid();
        $otherOrganizationId = (string) Str::uuid();
        $this->grantCreateAlerts($user, $otherOrganizationId);

        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($otherOrganizationId);
        $user->load('roles');
        Sanctum::actingAs($user);

        $this->mock(RiskEngineService::class)->shouldNotReceive('evaluate');

        $this->postJson('/api/alerts/generate', ['organization_id' => $otherOrganizationId])
            ->assertForbidden();

        $this->assertSame($otherOrganizationId, $registrar->getPermissionsTeamId());
        $this->assertDatabaseCount('risk_scores', 0);
        $this->assertDatabaseCount('alerts', 0);
    }

    public function test_user_with_permission_in_their_organization_can_generate_an_alert(): void
    {
        $this->createAlertTables();

        [$districtId, $hazardTypeId] = $this->createAuthorizedScenario();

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

    public function test_unavailable_engine_leaves_no_partial_alert(): void
    {
        $this->createAlertTables();
        [$districtId] = $this->createAuthorizedScenario();
        Http::preventStrayRequests();
        Http::fake(['*/api/v1/risk/evaluate' => Http::failedConnection()]);

        $this->postJson('/api/alerts/generate', [
            'district_id' => $districtId,
            'rainfall_mm' => 200,
            'temperature' => 40,
            'sanitation_coverage' => 0.3,
            'under5_population' => 1000,
        ])->assertServiceUnavailable();

        Http::assertSentCount(1);
        $this->assertDatabaseCount('risk_scores', 0);
        $this->assertDatabaseCount('alerts', 0);
    }

    #[Group('alert-workflow')]
    public function test_alert_workflow_with_the_running_python_engine(): void
    {
        $engineUrl = getenv('ALERT_WORKFLOW_ENGINE_URL');

        if (! $engineUrl) {
            $this->markTestSkipped('Set ALERT_WORKFLOW_ENGINE_URL to run against a local risk engine.');
        }

        config(['services.risk_engine.url' => $engineUrl]);
        $this->createAlertTables();
        [$districtId, $hazardTypeId] = $this->createAuthorizedScenario();

        $payload = [
            'district_id' => $districtId,
            'rainfall_mm' => 200,
            'temperature' => 40,
            'sanitation_coverage' => 0.3,
            'under5_population' => 1000,
        ];

        $this->postJson('/api/alerts/generate', array_replace($payload, ['rainfall_mm' => -1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rainfall_mm');
        $this->assertDatabaseCount('risk_scores', 0);
        $this->assertDatabaseCount('alerts', 0);

        $response = $this->postJson('/api/alerts/generate', $payload)
            ->assertCreated()
            ->assertJsonPath('risk_level', 'HIGH')
            ->assertJsonPath('score', 8.4)
            ->assertJsonPath('children_affected', 420);

        $alert = Alert::findOrFail($response->json('alert_id'));
        $this->assertSame($districtId, $alert->district_id);
        $this->assertSame($hazardTypeId, $alert->hazard_type_id);
        $this->assertSame('pending', $alert->status);
        $this->assertStringContainsString('Pre-position ORS', $alert->recommended_action);
        $this->assertSame($districtId, $alert->riskScore->district_id);
        $this->assertSame(8.4, (float) $alert->riskScore->score);
        $this->assertDatabaseCount('risk_scores', 1);
        $this->assertDatabaseCount('alerts', 1);
    }

    private function createAuthorizedScenario(): array
    {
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
        $user->organization_id = (string) Str::uuid();
        $this->grantCreateAlerts($user, $user->organization_id);
        Sanctum::actingAs($user);

        return [$districtId, $hazardTypeId];
    }

    private function grantCreateAlerts(User $user, string $organizationId): void
    {
        $permissionId = (string) Str::uuid();
        $roleId = (string) Str::uuid();

        DB::table('permissions')->insert([
            'id' => $permissionId,
            'name' => 'create_alerts',
            'guard_name' => 'web',
        ]);
        DB::table('roles')->insert([
            'id' => $roleId,
            'name' => 'Field Officer',
            'guard_name' => 'web',
            'organization_id' => $organizationId,
        ]);
        DB::table('role_has_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
            'organization_id' => $organizationId,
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
            '2026_05_06_094000_create_permission_tables.php',
        ];
        foreach ($migrations as $migration) {
            (require database_path("migrations/{$migration}"))->up();
        }
    }
}
