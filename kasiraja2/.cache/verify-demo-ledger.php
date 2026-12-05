<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$shops = Illuminate\Support\Facades\DB::table('merchants as m')->join('tenants as t','t.id','=','m.tenant_id')->where('t.name','KasirAja Demo')->pluck('m.id');
$rows = Illuminate\Support\Facades\DB::table('cashflow_entries')->whereIn('merchant_id',$shops)->where('direction','out')->where('source','manual')->selectRaw('CASE WHEN voided_at IS NULL THEN 0 ELSE 1 END as voided, COUNT(*) as records, SUM(amount_minor) as amount_minor')->groupBy('voided')->get();
echo json_encode($rows);
