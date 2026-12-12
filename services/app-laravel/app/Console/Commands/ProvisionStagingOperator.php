<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class ProvisionStagingOperator extends Command
{
    protected $signature = 'staging:provision-operator {--authorize : Create one synthetic operator on a fresh staging database}';

    protected $description = 'Read a generated operator password from redirected standard input';

    public function handle(): int
    {
        if (! app()->environment('staging') || getenv('APP_ENV') !== 'staging'
            || ! $this->option('authorize') || stream_isatty(STDIN)) {
            $this->error('Requires staging, explicit authorization and redirected standard input.');

            return self::FAILURE;
        }

        $secret = stream_get_contents(STDIN, 68);
        if (! is_string($secret) || ! preg_match('/\A[a-f0-9]{64}\r?\n?\z/', $secret)) {
            $this->error('Supply exactly one randomly generated 32-byte lowercase hex password.');

            return self::FAILURE;
        }

        try {
            $hash = Hash::make(trim($secret));
            unset($secret);
            DB::transaction(function () use ($hash) {
                if (DB::table('users')->exists()) {
                    throw new \RuntimeException('Expected an empty user table.');
                }

                $organization = DB::table('organizations')->where('code', 'UNICEF-CM')->sole();
                $permission = DB::table('permissions')->where('name', 'create_alerts')
                    ->where('guard_name', 'web')->sole();
                $id = (string) Str::uuid();
                DB::table('users')->insert([
                    'id' => $id,
                    'user_type' => 'organization',
                    'organization_id' => $organization->id,
                    'name' => 'Staging operator',
                    'email' => 'operator@example.invalid',
                    'password' => $hash,
                    'active' => true,
                    'receive_sms_alerts' => false,
                    'receive_email_alerts' => false,
                    'receive_whatsapp_alerts' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('model_has_permissions')->insert([
                    'permission_id' => $permission->id,
                    'organization_id' => $organization->id,
                    'model_type' => User::class,
                    'model_id' => $id,
                ]);
            });
        } catch (Throwable) {
            // Database exception text can contain bound credential fields.
            $this->error('Provisioning failed. Check isolation, reference fixtures and schema.');

            return self::FAILURE;
        }

        $this->info('Staging operator created.');

        return self::SUCCESS;
    }
}
