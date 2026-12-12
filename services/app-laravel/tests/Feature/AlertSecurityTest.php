<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Country;
use App\Models\DistrictRiskAssessment;
use App\Models\District;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\ChirpsService;
use App\Services\Conflict\ConflictEventNormalizer;
use App\Services\RiskEngineService;
use App\Services\RiskScoringService;
use Carbon\Carbon;
use Database\Seeders\NigeriaPilotDistrictsSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_operator_can_generate_and_reopen_an_organization_scoped_demo_alert(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher'))),
            'inertia.pages.paths' => [resource_path('js/Pages')],
        ]);
        $this->withoutVite();
        $this->get('/alert-demo')->assertNotFound();

        config(['alert-demo.enabled' => true]);
        $this->createAlertTables();
        $districtId = (string) Str::uuid();
        DB::table('districts')->insert([
            'id' => $districtId,
            'name' => 'Test District',
            'country_id' => DB::table('countries')->where('iso3', 'CMR')->value('id'),
            'active' => true,
        ]);
        DB::table('hazard_types')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'Cholera',
            'code' => 'cholera',
            'category' => 'disease',
        ]);

        $operator = $this->createDemoOperator('operator@example.test');
        $otherOperator = $this->createDemoOperator('other@example.test');

        $this->mock(RiskEngineService::class)
            ->shouldReceive('evaluate')
            ->once()
            ->with(['district_id' => $districtId] + config('alert-demo.scenario'))
            ->andReturn([
                'score' => 8.4,
                'risk_level' => 'HIGH',
                'reason' => 'Heavy rainfall and low sanitation coverage.',
                'children_at_risk' => 420,
                'time_window_days' => 5,
                'message' => 'High cholera risk.',
                'action' => 'Pre-position ORS.',
            ]);

        $this->postJson('/alert-demo/generate', ['district_id' => $districtId])->assertUnauthorized();
        $this->actingAs(new User(['active' => true]), 'web');
        $this->get('/alert-demo')->assertForbidden();
        $this->postJson('/alert-demo/generate', ['district_id' => $districtId])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->post('/alert-demo/login', ['email' => $operator->email, 'password' => 'test-password'])
            ->assertRedirect('/alert-demo');
        $this->assertAuthenticatedAs($operator, 'web');

        $this->get('/alert-demo')->assertInertia(fn (Assert $page) => $page
            ->component('AlertDemo')
            ->where('districts.0.id', $districtId)
            ->has('savedAlerts', 0)
        );

        $response = $this->post('/alert-demo/generate', [
            'district_id' => $districtId,
            'rainfall_mm' => 10,
            'organization_id' => $otherOperator->organization_id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $alert = Alert::query()->sole();
        $this->assertSame($operator->organization_id, $alert->organization_id);
        $this->assertSame(RiskScore::DEMO_SOURCE, $alert->riskScore->calculation_source);

        $url = '/alert-demo/'.$alert->id;
        $response->assertRedirect($url);
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('AlertDemo')
            ->where('alert.score', 8.4)
            ->where('alert.children', 420)
            ->where('alert.reason', 'Heavy rainfall and low sanitation coverage.')
            ->where('savedAlerts.0.id', $alert->id)
        );

        $this->actingAs($otherOperator, 'web')->get($url)->assertNotFound();
        $this->get('/alert-demo')->assertInertia(fn (Assert $page) => $page
            ->component('AlertDemo')
            ->has('savedAlerts', 0)
        );
    }

    public function test_nigeria_geography_is_available_without_any_risk_or_alert_props(): void
    {
        $this->preparePilot();
        $nigeria = DB::table('countries')->where('iso3', 'NGA')->value('id');
        $pilot = District::where('country_id', $nigeria)->with('state')->get()->keyBy('id');
        $this->seed(NigeriaPilotDistrictsSeeder::class);
        $this->assertEqualsCanonicalizing($pilot->keys()->all(), District::where('country_id', $nigeria)->pluck('id')->all());

        foreach ([
            '2026_05_07_182121_create_data_sources_table.php',
            '2026_05_11_002613_create_population_groups_table.php',
            '2026_05_11_003653_create_indicators_table.php',
        ] as $migration) {
            (require database_path("migrations/{$migration}"))->up();
        }

        config(['alert-demo.enabled' => false]);
        foreach (['/?country=nigeria', '/map-demo', '/map-demo?country=nigeria', '/alert-demo'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/')->assertOk();

        config(['alert-demo.enabled' => true]);
        $this->get('/')->assertOk();
        $this->get('/alert-demo')->assertOk();
        $this->get('/alert-demo?country=nigeria')->assertNotFound();
        $this->get('/map-demo?country=nigeria', ['X-Inertia' => 'true'])
            ->assertOk()->assertJsonPath('props.initialCountry', 'NGA');
        $dashboard = $this->get('/?country=nigeria', ['X-Inertia' => 'true'])->assertOk()->json('props');
        $map = $this->get('/map-demo', ['X-Inertia' => 'true'])->assertOk()->json('props.nigeria');
        $this->assertSame($dashboard['mapDistricts'], $map['locations']);
        $this->assertSame($dashboard['boundarySource'], $map['source']);
        $this->assertSame(2020, $map['source']['credit_year']);
        $this->assertEqualsCanonicalizing($pilot->keys()->all(), array_column($map['locations'], 'id'));
        $this->assertSame(['total_districts' => 14, 'total_states' => 4], $dashboard['stats']);
        $this->assertEqualsCanonicalizing(
            ['errors', 'country', 'mapDistricts', 'boundarySource', 'stats'],
            array_keys($dashboard),
        );
        $this->assertSame([
            'Borno' => ['Jere', 'Maiduguri', 'Monguno'],
            'Jigawa' => ['Birniwa', 'Guri', 'Jahun', 'Ringim'],
            'Kaduna' => ['Chikun', 'Igabi', 'Kaduna North', 'Kaduna South'],
            'Kano' => ['Dala', 'Fagge', 'Kano Municipal'],
        ], collect($map['locations'])->groupBy('state')->map(fn ($group) => $group->pluck('name')->all())->all());
        foreach ($map['locations'] as $location) {
            $district = $pilot[$location['id']];
            $this->assertSame(['id', 'grid3Code', 'name', 'state', 'lat', 'lng'], array_keys($location));
            $this->assertSame('GRID3', $district->external_source);
            $this->assertSame($district->external_id, $location['grid3Code']);
            $this->assertSame($district->state->name, $location['state']);
            $this->assertEquals($district->centroid_lat, $location['lat']);
            $this->assertEquals($district->centroid_lng, $location['lng']);
            $this->assertFalse($district->active);
        }
    }

    public function test_nigerian_alert_requests_and_ordinary_history_are_blocked_without_writes(): void
    {
        [$mora, $jere] = $this->preparePilot();
        config(['alert-demo.enabled' => true]);
        $operator = $this->createDemoOperator('operator-review@example.test');
        $hazard = (string) Str::uuid();
        DB::table('hazard_types')->insert(['id' => $hazard, 'name' => 'Cholera', 'code' => 'cholera', 'category' => 'disease']);
        $score = RiskScore::create([
            'district_id' => $jere->id, 'hazard_type_id' => $hazard, 'score' => 8.4,
            'risk_level' => 'HIGH', 'calculation_source' => RiskScore::DEMO_SOURCE,
            'children_at_risk' => 420, 'calculated_at' => now(),
        ]);
        $historical = Alert::create([
            'district_id' => $jere->id, 'hazard_type_id' => $hazard, 'risk_score_id' => $score->id,
            'organization_id' => $operator->organization_id, 'title' => 'Historical Jere demo',
            'message' => 'Simulated', 'severity' => 'HIGH', 'priority' => 3, 'status' => 'pending',
        ]);

        $this->mock(RiskEngineService::class)->shouldNotReceive('evaluate');
        $this->actingAs($operator, 'web');
        // Active alone cannot promote a review location to an operational district.
        $jere->forceFill(['active' => true])->save();
        $this->postJson('/alert-demo/generate?country=nigeria', ['district_id' => $jere->id])->assertNotFound();
        $this->postJson('/alert-demo/generate', ['country' => 'nigeria', 'district_id' => $mora->id])->assertNotFound();
        $this->postJson('/alert-demo/login?country=nigeria', [])->assertNotFound();
        $this->postJson('/alert-demo/generate?country=cameroon', ['district_id' => $jere->id])
            ->assertUnprocessable()->assertJsonValidationErrors('district_id');
        $this->get('/alert-demo/'.$historical->id.'?country=nigeria')->assertNotFound();
        $this->get('/alert-demo/'.$historical->id)->assertNotFound();
        $this->get('/alert-demo')->assertInertia(fn (Assert $page) => $page
            ->where('districts.0.id', $mora->id)->has('savedAlerts', 0));
        $this->get('/?country=nigeria')->assertDontSee($historical->id);

        config(['alert-demo.enabled' => false]);
        $this->get('/?country=nigeria')->assertNotFound();
        $this->get('/map-demo')->assertNotFound();
        $this->postJson('/alert-demo/generate', ['district_id' => $mora->id])->assertNotFound();

        Sanctum::actingAs($operator);
        foreach ([false, true] as $enabled) {
            config(['alert-demo.enabled' => $enabled]);
            foreach ([
                ['district_id' => $jere->id],
                ['district_id' => $jere->id, 'country' => 'cameroon'],
                ['district_id' => $mora->id, 'country' => 'nigeria'],
            ] as $submission) {
                $this->postJson('/api/alerts/generate', $submission + config('alert-demo.scenario'))
                    ->assertUnprocessable()->assertJsonValidationErrors('district_id');
            }
        }

        $this->assertDatabaseCount('risk_scores', 1);
        $this->assertDatabaseCount('alerts', 1);
        $this->assertDatabaseHas('alerts', ['id' => $historical->id, 'district_id' => $jere->id]);
        $this->assertDatabaseHas('risk_scores', ['id' => $score->id, 'children_at_risk' => 420]);
    }

    public function test_operational_batch_and_explicit_selectors_use_the_same_eligibility(): void
    {
        [$mora, $jere] = $this->preparePilot();
        $inactive = District::create([
            'name' => 'Inactive Cameroon', 'country_id' => $mora->country_id,
        ]);
        $inactive->forceFill(['active' => false])->save();

        $scoring = $this->mock(RiskScoringService::class);
        $scoring->shouldReceive('assessDistrict')->times(3)
            ->withArgs(fn (District $district) => $district->id === $mora->id)
            ->andReturn(new DistrictRiskAssessment(['risk_level' => 'low']));
        $chirps = $this->mock(ChirpsService::class);
        $chirps->shouldReceive('getRainfallForDistrict')->times(3)
            ->withArgs(fn (District $district) => $district->id === $mora->id)
            ->andReturn(['period' => ['start' => '2026-01-01', 'end' => '2026-01-07'],
                'analysis' => ['total_rainfall_mm' => 0, 'max_48h_mm' => 0, 'flood_risk_level' => 'low']]);
        $chirps->shouldReceive('shouldGenerateFloodAlert')->times(3)->andReturn(false);

        foreach ([$jere, $inactive] as $district) {
            foreach ([$district->id, $district->name] as $selector) {
                $this->artisan('risk:assess', ['district' => $selector, '--force' => true])->assertExitCode(1);
                $this->artisan('chirps:ingest', ['--district' => $selector])->assertExitCode(1);
            }
        }
        $jere->forceFill(['active' => true])->save();
        $this->artisan('risk:assess', ['--force' => true])->assertSuccessful();
        $this->artisan('chirps:ingest')->assertSuccessful();
        foreach ([$mora->id, $mora->name] as $selector) {
            $this->artisan('risk:assess', ['district' => $selector, '--force' => true])->assertSuccessful();
            $this->artisan('chirps:ingest', ['--district' => $selector])->assertSuccessful();
        }
    }

    public function test_direct_operational_service_calls_reject_ineligible_districts(): void
    {
        [$mora, $jere] = $this->preparePilot();
        $staleMora = clone $mora;
        $mora->forceFill(['active' => false])->save();
        $jere->forceFill(['active' => true])->save();

        Http::preventStrayRequests();
        Http::fake();
        foreach ([$jere, $staleMora] as $district) {
            foreach ([
                fn () => (new RiskScoringService)->assessDistrict($district),
                fn () => (new RiskEngineService)->evaluate(['district_id' => $district->id]),
                fn () => (new ChirpsService)->getRainfallForDistrict($district, Carbon::today(), Carbon::today()),
            ] as $call) {
                try {
                    $call();
                    $this->fail('Expected the operational eligibility guard to reject the district.');
                } catch (\DomainException $exception) {
                    $this->assertSame('This district is ineligible for operational processing.', $exception->getMessage());
                }
            }
        }
        Http::assertNothingSent();
    }

    public function test_conflict_assignment_requires_an_eligible_district_and_unambiguous_country_evidence(): void
    {
        [$mora, $jere] = $this->preparePilot();
        // Register the two PostgreSQL scalar functions used by the distance query.
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('least', min(...), 2);
        $pdo->sqliteCreateFunction('greatest', max(...), 2);
        foreach (['acos' => acos(...), 'cos' => cos(...), 'radians' => deg2rad(...), 'sin' => sin(...)] as $name => $function) {
            $pdo->sqliteCreateFunction($name, $function, 1);
        }
        Schema::create('conflict_provider_sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code');
        });
        Schema::create('conflict_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code');
        });
        DB::table('conflict_provider_sources')->insert(['id' => (string) Str::uuid(), 'code' => 'ACLED']);
        DB::table('conflict_categories')->insert(['id' => (string) Str::uuid(), 'code' => 'BATTLES']);

        $cameroon = Country::findOrFail($mora->country_id);
        $nigeria = Country::findOrFail($jere->country_id);
        $mora->forceFill(['centroid_lat' => 12.03, 'centroid_lng' => 13.19])->save();
        District::create([
            'name' => 'Closer district in the wrong country', 'country_id' => $nigeria->id,
            'centroid_lat' => 11.940512, 'centroid_lng' => 13.183210,
        ]);
        $nearby = District::create([
            'name' => 'Closer inactive district', 'country_id' => $cameroon->id,
            'centroid_lat' => 11.940512, 'centroid_lng' => 13.183210,
        ]);
        $nearby->forceFill(['active' => false])->save();

        $event = [
            'event_id_cnty' => 'test-1', 'event_type' => 'Battles', 'event_date' => '2026-01-01',
            'latitude' => 11.940512, 'longitude' => 13.183210,
        ];
        $normalizer = new ConflictEventNormalizer('ACLED');
        $this->assertSame($mora->id, $normalizer->normalize($event + ['country' => 'Cameroon'], $cameroon)['district_id']);
        $this->assertNull($normalizer->normalize($event, $cameroon)['district_id']);
        $this->assertNull($normalizer->normalize($event + ['country' => 'Nigeria'], $cameroon)['district_id']);
        $this->assertNull($normalizer->normalize($event + ['country' => ['Cameroon', 'Nigeria']], $cameroon)['district_id']);
        $jere->forceFill(['active' => true])->save();
        $this->assertSame($mora->id, $normalizer->normalize($event + ['country' => 'CMR'], $cameroon)['district_id']);
        $nearby->forceFill(['country_id' => $nigeria->id])->save();
        $this->assertNotSame($jere->id, $normalizer->normalize($event + ['country' => 'Nigeria'], $nigeria)['district_id']);
        $nearby->forceFill([
            'country_id' => $cameroon->id, 'active' => true,
            'centroid_lat' => $mora->centroid_lat, 'centroid_lng' => $mora->centroid_lng,
        ])->save();
        $this->assertNull($normalizer->normalize($event + ['country' => 'Cameroon'], $cameroon)['district_id']);
    }

    private function preparePilot(): array
    {
        config([
            'app.key' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher'))),
            'inertia.pages.paths' => [resource_path('js/Pages')],
        ]);
        $this->withoutVite();
        $this->createAlertTables();
        $nigeria = Country::where('iso3', 'NGA')->sole();
        foreach (['Kaduna', 'Kano', 'Borno', 'Jigawa'] as $state) {
            DB::table('states')->insert(['id' => (string) Str::uuid(), 'name' => $state, 'country_id' => $nigeria->id]);
        }
        $this->seed(NigeriaPilotDistrictsSeeder::class);
        $mora = District::create([
            'name' => 'Mora', 'country_id' => Country::where('iso3', 'CMR')->value('id'),
        ]);

        return [$mora, District::where('name', 'Jere')->sole()];
    }

    private function createDemoOperator(string $email): User
    {
        $organizationId = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $organizationId]);
        $id = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $id,
            'name' => 'Demo Operator',
            'email' => $email,
            'password' => Hash::make('test-password'),
            'organization_id' => $organizationId,
            'active' => true,
        ]);

        $operator = User::findOrFail($id);
        $this->grantCreateAlerts($operator, $organizationId);

        return $operator;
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
        $roleId = (string) Str::uuid();
        $permissionId = DB::table('permissions')->where('name', 'create_alerts')->value('id');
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
        Schema::create('countries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('iso3');
            $table->string('name');
        });
        foreach (['CMR' => 'Cameroon', 'NGA' => 'Nigeria'] as $iso3 => $name) {
            DB::table('countries')->insert(['id' => Str::uuid()->toString(), 'iso3' => $iso3, 'name' => $name]);
        }
        Schema::create('states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('country_id');
            $table->string('name');
        });
        Schema::create('districts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('code')->nullable()->unique();
            $table->uuid('country_id')->nullable();
            $table->uuid('state_id')->nullable();
            $table->string('admin_level')->nullable();
            $table->string('district_type')->nullable();
            $table->string('external_source')->nullable();
            $table->string('external_id')->nullable();
            $table->double('centroid_lat')->nullable();
            $table->double('centroid_lng')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('active')->default(true);
            $table->softDeletes();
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

        DB::table('permissions')->insert([
            'id' => (string) Str::uuid(),
            'name' => 'create_alerts',
            'guard_name' => 'web',
        ]);
    }
}
