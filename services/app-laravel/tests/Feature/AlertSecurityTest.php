<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Country;
use App\Models\District;
use App\Models\DistrictRiskAssessment;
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
            ->where('alert.reason', 'Heavy rainfall and low sanitation coverage.')
            ->where('savedAlerts.0.id', $alert->id)
        );

        $this->actingAs($otherOperator, 'web')->get($url)->assertNotFound();
        $this->get('/alert-demo')->assertInertia(fn (Assert $page) => $page
            ->component('AlertDemo')
            ->has('savedAlerts', 0)
        );
    }

    public function test_nigeria_demo_locations_share_ids_and_can_all_save_country_scoped_alerts(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher'))),
            'inertia.pages.paths' => [resource_path('js/Pages')],
            'alert-demo.enabled' => true,
        ]);
        $this->withoutVite();
        $this->createAlertTables();

        $nigeria = DB::table('countries')->where('iso3', 'NGA')->value('id');
        $expectedStates = ['Kaduna' => 4, 'Kano' => 3, 'Borno' => 3, 'Jigawa' => 4];
        foreach (array_keys($expectedStates) as $state) {
            DB::table('states')->insert(['id' => Str::uuid()->toString(), 'name' => $state, 'country_id' => $nigeria]);
        }
        $this->seed(NigeriaPilotDistrictsSeeder::class);
        $pilot = District::where('country_id', $nigeria)->with('state')->get();
        $this->assertCount(14, $pilot->pluck('id')->unique());
        $this->assertSame($expectedStates, $pilot->countBy('state.name')->all());
        $this->seed(NigeriaPilotDistrictsSeeder::class);
        $this->assertEqualsCanonicalizing($pilot->pluck('id')->all(), District::where('country_id', $nigeria)->pluck('id')->all());

        $cameroonDistrict = Str::uuid()->toString();
        DB::table('districts')->insert([
            'id' => $cameroonDistrict,
            'name' => 'Mora',
            'country_id' => DB::table('countries')->where('iso3', 'CMR')->value('id'),
        ]);
        DB::table('hazard_types')->insert([
            'id' => Str::uuid()->toString(),
            'name' => 'Cholera',
            'code' => 'cholera',
            'category' => 'disease',
        ]);

        $engine = $this->mock(RiskEngineService::class);
        $url = '/alert-demo/generate?country=nigeria';
        $this->postJson($url, ['district_id' => $pilot->first()->id])->assertUnauthorized();

        $this->actingAs(new User(['active' => true]), 'web')
            ->postJson($url, ['district_id' => $pilot->first()->id])->assertForbidden();

        $operator = $this->createDemoOperator('nigeria-operator@example.test');
        $otherOperator = $this->createDemoOperator('other-nigeria-operator@example.test');
        $jere = $pilot->firstWhere('name', 'Jere');
        $handoff = '?country=nigeria&district_id='.$jere->id;

        $this->app['auth']->forgetGuards();
        $this->get('/alert-demo'.$handoff)->assertInertia(fn (Assert $page) => $page
            ->where('country', 'nigeria')->where('preselectedDistrictId', $jere->id)->missing('operator'));
        $this->post('/alert-demo/login'.$handoff, [
            'email' => $operator->email,
            'password' => 'test-password',
        ])->assertRedirect('/alert-demo'.$handoff);
        $this->assertAuthenticatedAs($operator, 'web');
        $this->get('/alert-demo'.$handoff)->assertInertia(fn (Assert $page) => $page
            ->where('operator', $operator->name)->where('preselectedDistrictId', $jere->id)->has('savedAlerts', 0));
        foreach ([
            '?country=nigeria',
            '?country=nigeria&district_id=invalid',
            '?country=nigeria&district_id='.$cameroonDistrict,
            '?country=cameroon&district_id='.$jere->id,
        ] as $query) {
            $this->get('/alert-demo'.$query)->assertInertia(fn (Assert $page) => $page->where('preselectedDistrictId', null));
        }

        $this->postJson($url, ['district_id' => $cameroonDistrict])->assertUnprocessable()
            ->assertJsonValidationErrors('district_id');
        $this->postJson('/alert-demo/generate?country=cameroon', ['district_id' => $pilot->first()->id])
            ->assertUnprocessable()->assertJsonValidationErrors('district_id');
        $this->postJson('/alert-demo/generate?country=invalid', ['district_id' => $pilot->first()->id])
            ->assertUnprocessable()->assertJsonValidationErrors('country');
        $this->assertDatabaseCount('risk_scores', 0);
        $this->assertDatabaseCount('alerts', 0);

        $dashboard = $this->get('/?country=nigeria')->assertOk()->viewData('page')['props'];
        $selector = $this->get('/alert-demo?country=nigeria')->assertOk()->viewData('page')['props'];
        $pilotMap = $this->get('/map-demo')->assertOk()->viewData('page')['props']['nigeria'];
        $sharedFields = ['id' => true, 'name' => true, 'state' => true, 'lat' => true, 'lng' => true];
        $expected = collect($dashboard['mapDistricts'])->keyBy('id')->map(fn (array $location) =>
            array_intersect_key($location, $sharedFields))->sortKeys()->all();
        $actual = collect($pilotMap['locations'])->keyBy('id')->map(fn (array $location) =>
            array_intersect_key($location, $sharedFields))->sortKeys()->all();
        $this->assertSame($expected, $actual);
        $this->assertSame($dashboard['boundarySource'], $pilotMap['source']);
        $this->assertSame([
            'Borno' => ['Jere', 'Maiduguri', 'Monguno'],
            'Jigawa' => ['Birniwa', 'Guri', 'Jahun', 'Ringim'],
            'Kaduna' => ['Chikun', 'Igabi', 'Kaduna North', 'Kaduna South'],
            'Kano' => ['Dala', 'Fagge', 'Kano Municipal'],
        ], collect($pilotMap['locations'])->groupBy('state')->map(fn ($group) => $group->pluck('name')->all())->all());
        $this->assertEqualsCanonicalizing($pilot->pluck('id')->all(), array_column($dashboard['mapDistricts'], 'id'));
        $this->assertEqualsCanonicalizing($pilot->pluck('id')->all(), array_column($selector['districts'], 'id'));
        $this->assertSame([], $dashboard['recentActivity']);
        $this->assertNull($dashboard['latestAlertAt']);
        $this->assertSame(2020, $dashboard['boundarySource']['credit_year']);
        foreach ($dashboard['mapDistricts'] as $location) {
            $status = collect($dashboard['riskBands'])->first(fn (array $band) => $location['risk'] >= $band['minimum'])['status'];
            $this->assertSame($status, $location['status']);
            $this->assertSame('Demo score; contributing factors not recorded.', $location['factors']);
            $this->assertNull($location['population']);
        }

        foreach ($pilot as $location) {
            $engine->shouldReceive('evaluate')->once()
                ->with(['district_id' => $location->id] + config('alert-demo.scenario'))
                ->andReturn([
                    'score' => 8.4,
                    'risk_level' => 'HIGH',
                    'reason' => 'Simulated rainfall and sanitation.',
                    'children_at_risk' => 420,
                    'time_window_days' => 5,
                    'message' => 'Simulated cholera risk.',
                    'action' => 'Pre-position ORS.',
                ]);
            $response = $this->post($url, ['district_id' => $location->id])->assertSessionHasNoErrors();
            $alert = Alert::where('district_id', $location->id)->sole();
            $result = '/alert-demo/'.$alert->id.'?country=nigeria';
            $response->assertRedirect($result);
            $this->get($result)->assertInertia(fn (Assert $page) => $page
                ->where('alert.id', $alert->id)
                ->where('alert.district_id', $location->id)
                ->where('alert.district', $location->name)
                ->where('alert.state', $location->state->name)
                ->where('alert.action', 'Pre-position ORS.'));
            $this->get('/alert-demo/'.$alert->id)->assertNotFound();
        }

        $this->get('/alert-demo')->assertInertia(fn (Assert $page) => $page
            ->has('districts', 1)
            ->where('districts.0.id', $cameroonDistrict)
            ->has('savedAlerts', 0));
        $jereAlert = Alert::where('district_id', $jere->id)->sole();
        $this->travelTo(now()->startOfDay()->addHours(12));
        $recordedAt = now()->subHour();
        Alert::query()->update(['created_at' => now()->subDay()]);
        $jereAlert->forceFill(['created_at' => $recordedAt])->save();

        $engine->shouldReceive('evaluate')->once()
            ->with(['district_id' => $cameroonDistrict] + config('alert-demo.scenario'))
            ->andReturn([
                'score' => 8.4,
                'risk_level' => 'HIGH',
                'reason' => 'Simulated rainfall and sanitation.',
                'children_at_risk' => 420,
                'time_window_days' => 5,
                'message' => 'Simulated cholera risk.',
                'action' => 'Pre-position ORS.',
            ]);
        $this->post('/alert-demo/generate', ['district_id' => $cameroonDistrict])->assertSessionHasNoErrors();

        $this->get('/?country=nigeria')->assertInertia(fn (Assert $page) => $page
            ->where('stats.total_districts', 14)
            ->where('stats.total_states', 4)
            ->where('stats.total_alerts', 14)
            ->where('savedAlerts.0.id', $jereAlert->id)
            ->where('latestAlertAt', $recordedAt->toISOString())
            ->has('recentActivity', 1, fn (Assert $event) => $event
                ->where('id', $jereAlert->id)
                ->where('location', 'Jere')
                ->where('state', 'Borno')
                ->where('recordedAt', $recordedAt->toISOString())));
        $this->actingAs($otherOperator, 'web')->get('/alert-demo?country=nigeria')
            ->assertInertia(fn (Assert $page) => $page->has('savedAlerts', 0));
        $this->get('/?country=nigeria')->assertInertia(fn (Assert $page) => $page
            ->has('savedAlerts', 0)->has('recentActivity', 0)->where('latestAlertAt', null));

        $this->assertDatabaseCount('risk_scores', 15);
        $this->assertDatabaseCount('alerts', 15);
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
