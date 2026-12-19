<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->isLocal() || ! in_array(DB::connection()->getConfig('host'), ['localhost', '127.0.0.1'], true)) {
    exit(2);
}
$conflicts = DB::table('merchant_memberships as mm')->join('merchants as m', 'mm.merchant_id', '=', 'm.id')
    ->join('tenants as t', 'm.tenant_id', '=', 't.id')->join('users as u', 'u.id', '=', 'mm.user_id')
    ->whereNull('m.archived_at')->where('t.is_sandbox', false)->where('u.is_platform_admin', false)
    ->whereNull('u.assigned_merchant_id')->groupBy('mm.user_id')->havingRaw('count(distinct m.id)>1')->select('mm.user_id');
echo json_encode([
    'unassigned_multi' => DB::query()->fromSub($conflicts, 'conflicts')->count(),
    'legacy_plans' => DB::table('subscription_plans')->where('merchant_limit', '>', 1)->count(),
    'geoip' => function_exists('geoip_record_by_name'),
    'mfa_required' => config('fortify.platform_require_2fa'),
    'scheduler' => cache()->get('platform.scheduler'), 'worker' => cache()->get('platform.worker'),
    'failed_jobs' => DB::table('failed_jobs')->count(),
    'mail' => config('mail.default'),
]).PHP_EOL;
if (in_array('--heartbeat', $argv, true) && (! cache()->has('platform.scheduler') || ! cache()->has('platform.worker'))) {
    exit(3);
}
$mail = Mail::mailer('array');
$mail->raw('Synthetic beta check', fn ($m) => $m->to('fixture@example.test')->subject('rejify beta'));
if ($mail->getSymfonyTransport()->messages()->count() !== 1) {
    exit(4);
}
echo "PASS local mail (array)\n";
