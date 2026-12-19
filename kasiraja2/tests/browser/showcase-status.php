<?php
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../../vendor/autoload.php';$app=require __DIR__.'/../../bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(!app()->environment('local','testing'))exit(2);
$cleanup=json_decode(file_get_contents(storage_path('app/private/rejify/qa-cleanup-apply.json')),true);
$owners=DB::table('users')->where('email','like','%@rejify.test')->whereNull('deleted_at')->get();
$tenants=DB::table('tenants')->whereIn('owner_id',$owners->pluck('id'))->where('is_sandbox',false)->pluck('id');$shops=DB::table('merchants')->whereIn('tenant_id',$tenants)->pluck('id');
$e=['accounts'=>$owners->count(),'marketing'=>$owners->where('account_type','marketing')->count(),'stores'=>count($shops),'qa_retired'=>count($cleanup['accounts']),'qa_orders_before'=>$cleanup['preserved_orders'],'qa_orders_after'=>DB::table('sales_orders')->whereIn('merchant_id',$cleanup['stores'])->count()];
foreach(['products','sales_orders','sales_order_lines','inventory_items','ingredient_receipts','table_reservations','asset_events','cashflow_entries','loyalty_accounts'] as $table){if(!Illuminate\Support\Facades\Schema::hasTable($table))continue;$e[$table]=DB::table($table)->when($table==='products',fn($q)=>$q->whereIn('tenant_id',$tenants))->when($table==='sales_order_lines',fn($q)=>$q->whereIn('order_id',DB::table('sales_orders')->whereIn('merchant_id',$shops)->pluck('id')))->when(!in_array($table,['products','sales_order_lines','ingredient_receipts']),fn($q)=>$q->whereIn('merchant_id',$shops))->count();}
file_put_contents('.cache/showcase-fixture-evidence.json',json_encode($e,JSON_PRETTY_PRINT));echo json_encode($e).PHP_EOL;
