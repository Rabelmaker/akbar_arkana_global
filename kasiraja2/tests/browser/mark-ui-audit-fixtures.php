<?php
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->isLocal())exit(2);
$ids=Illuminate\Support\Facades\DB::table('users as u')->where('u.email','like','ui-audit-%@example.test')->where('u.name','like','UI Audit %')->where('u.account_type','marketing')
 ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('tenants as t')->whereColumn('t.owner_id','u.id')->where('t.is_sandbox',false))->pluck('u.id');
Illuminate\Support\Facades\DB::transaction(function()use($ids){Illuminate\Support\Facades\DB::table('users')->whereIn('id',$ids)->update(['is_demo_account'=>true]);Illuminate\Support\Facades\DB::table('referral_codes')->whereIn('referrer_user_id',$ids)->update(['is_demo'=>true]);});
echo 'Marked '.count($ids).' UI audit fixtures as demo. No history deleted.'.PHP_EOL;
