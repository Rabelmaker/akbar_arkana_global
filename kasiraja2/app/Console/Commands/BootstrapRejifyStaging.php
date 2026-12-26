<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\AdministrativeRegionSeeder;
use Database\Seeders\InventoryUnitSeeder;
use Database\Seeders\RejifyShowcaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class BootstrapRejifyStaging extends Command
{
    protected $signature = 'rejify:staging-bootstrap {--email=operator@rejify.akbararkana.com}';

    protected $description = 'Initialize explicitly enabled isolated staging; password is read from stdin';

    public function handle(): int
    {
        if (! app()->environment('staging') || ! config('staging.showcase_enabled')) {
            $this->error('Hanya staging terisolasi yang diaktifkan.');

            return self::FAILURE;
        }
        $email = $this->option('email');
        $password = trim(stream_get_contents(STDIN));
        Validator::make(compact('email', 'password'), ['email' => 'required|email', 'password' => 'required|string|min:20'])->validate();
        $user = User::where('email', $email)->first();
        if ($user && (! $user->is_platform_admin || ! $user->is_demo_account)) {
            $this->error('Akun yang ada tidak diubah.');

            return self::FAILURE;
        }
        if (! $user) {
            $user = new User(['name' => 'Operator Staging rejify', 'email' => $email, 'password' => $password]);
            $user->forceFill(['email_verified_at' => now(), 'is_platform_admin' => true, 'is_demo_account' => true])->save();
        }
        $this->call('db:seed', ['--class' => InventoryUnitSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => AdministrativeRegionSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => RejifyShowcaseSeeder::class, '--force' => true]);
        $this->info('Staging initialized. Existing passwords and histories preserved.');

        return self::SUCCESS;
    }
}
