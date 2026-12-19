<?php

namespace App\Console\Commands;

use App\Domains\Subscription\PersonalReferral;
use App\Models\User;
use Database\Seeders\KasirAjaSaasSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepareRejifyLocal extends Command
{
    protected $signature = 'rejify:prepare-local {--apply}';

    protected $description = 'Report local fixture conflicts and prepare current rejify demo accounts';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Hanya lokal/pengujian.');

            return self::FAILURE;
        }
        $groups = DB::table('merchants as m')->join('tenants as t', 't.id', '=', 'm.tenant_id')->join('users as u', 'u.id', '=', 't.owner_id')
            ->where('t.is_sandbox', false)->whereNull('m.archived_at')->groupBy('u.id', 'u.is_demo_account')->havingRaw('count(*)>1')->selectRaw('u.id,u.is_demo_account,count(*) as stores')->get();
        $this->info('Konflik admin dengan beberapa toko aktif: '.$groups->count());
        $this->info('Akun tanpa kode referral: '.User::whereNotIn('id', DB::table('referral_codes')->select('referrer_user_id'))->count());
        if (! $this->option('apply')) {
            return self::SUCCESS;
        }
        DB::transaction(function () use ($groups) {
            foreach ($groups as $group) {
                if (! $group->is_demo_account) {
                    $this->warn('Konflik akun nyata #'.$group->id.' memerlukan tinjauan.');

                    continue;
                }
                $ids = DB::table('merchants as m')->join('tenants as t', 't.id', '=', 'm.tenant_id')->where('t.owner_id', $group->id)->where('t.is_sandbox', false)->whereNull('m.archived_at')->orderBy('m.id')->pluck('m.id');
                $extras = $ids->slice(1);
                DB::table('merchants')->whereIn('id', $extras)->update(['archived_at' => now()]);
                DB::table('users')->whereIn('assigned_merchant_id', $extras)->update(['assigned_merchant_id' => null]);
                $this->line('Arsip fixture toko lama: '.$extras->implode(', '));
            }
            User::orderBy('id')->each(fn ($user) => app(PersonalReferral::class)->ensure($user));
            app(KasirAjaSaasSeeder::class)->run();
        });
        $this->info('Selesai. Histori tetap tersimpan.');

        return self::SUCCESS;
    }
}
