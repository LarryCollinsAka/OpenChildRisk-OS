<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConflictProviderAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')))]);
    }

    public function test_provider_routes_deny_guests_and_organization_users_before_binding(): void
    {
        $this->assertRoutesDenied(403);
        $this->actingAs((new User)->forceFill([
            'active' => true, 'user_type' => 'organization', 'organization_id' => Str::uuid()->toString(),
        ]));
        $this->assertRoutesDenied(403);
    }

    public function test_only_active_global_web_admins_are_allowed_and_staging_stays_closed(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::statement('CREATE TABLE roles (id TEXT, name TEXT, guard_name TEXT, organization_id TEXT)');
        DB::statement('CREATE TABLE model_has_roles (role_id TEXT, model_id TEXT, model_type TEXT, organization_id TEXT)');
        $user = (new User)->forceFill([
            'id' => Str::uuid()->toString(), 'active' => true, 'user_type' => 'platform', 'organization_id' => null,
        ]);
        $this->actingAs($user);
        $url = '/admin/conflict-providers';
        $this->getJson($url)->assertForbidden();

        DB::table('roles')->insert([
            'id' => 'admin', 'name' => 'Platform Super Admin', 'guard_name' => 'web', 'organization_id' => 'other',
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => 'admin', 'model_type' => User::class, 'model_id' => $user->id, 'organization_id' => null,
        ]);
        $this->getJson($url)->assertForbidden();
        DB::table('roles')->update(['organization_id' => null]);
        DB::table('model_has_roles')->update(['organization_id' => 'other']);
        $this->getJson($url)->assertForbidden();
        DB::table('model_has_roles')->update(['organization_id' => null]);
        DB::table('roles')->update(['guard_name' => 'api']);
        $this->getJson($url)->assertForbidden();
        DB::table('roles')->update(['guard_name' => 'web', 'name' => 'Operator']);
        $this->getJson($url)->assertForbidden();
        DB::table('roles')->update(['name' => 'Platform Super Admin']);
        $user->active = false;
        $this->getJson($url)->assertForbidden();
        $user->active = true;

        DB::statement('CREATE TABLE conflict_provider_sources (id TEXT, code TEXT)');
        DB::statement('CREATE TABLE conflict_events (source_provider TEXT)');
        $this->getJson($url, ['X-Inertia' => 'true'])->assertOk()
            ->assertJsonPath('component', 'Admin/ConflictProviders/Index');

        $this->app['env'] = 'staging';
        $token = Str::random(40);
        $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', $token);
        $this->assertRoutesDenied(404);
    }

    private function assertRoutesDenied(int $status): void
    {
        $base = '/admin/conflict-providers';
        $provider = $base.'/'.Str::uuid();
        $configs = $provider.'/configurations';
        $item = $configs.'/'.Str::uuid();
        foreach ([
            ['GET', $base], ['GET', $configs], ['POST', $configs],
            ['PUT', $item], ['DELETE', $item], ['POST', $provider.'/toggle'],
        ] as [$method, $url]) {
            $this->json($method, $url)->assertStatus($status);
        }
    }
}
