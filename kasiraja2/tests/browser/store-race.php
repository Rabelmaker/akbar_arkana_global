<?php

use App\Domains\Tenancy\CreateMerchant;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';$app->make(Kernel::class)->bootstrap();
$config=DB::connection()->getConfig();
if(!$app->isLocal() || DB::connection()->getDriverName()!=='mysql' || !in_array($config['host'],['127.0.0.1','localhost'],true))exit(2);
if(in_array('--worker',$argv,true)){
 if(!preg_match('/^rejify_race_[a-f0-9]{16}$/D',$config['database']))exit(3);
 try{app(CreateMerchant::class)->forOwner(User::firstOrFail(),1,'Concurrent fixture','Asia/Jakarta');echo 'created';}
 catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){if($e->getStatusCode()!==409)throw $e;echo 'conflict';}
 exit;
}
$schema='rejify_race_'.bin2hex(random_bytes(8));$original=$config['database'];
DB::statement("CREATE DATABASE $schema CHARACTER SET utf8mb4");
$children=[];
try{
 config(['database.connections.mysql.database'=>$schema]);DB::purge('mysql');
 Artisan::call('migrate',['--force'=>true]);
 $user=User::create(['name'=>'Race fixture','email'=>'race@example.test','password'=>'SyntheticFixture123!']);
 DB::table('tenants')->insert(['id'=>1,'owner_id'=>$user->id,'name'=>'Race fixture','locale'=>'id','created_at'=>now(),'updated_at'=>now()]);
 foreach([1,2] as $i){$p=new Process([PHP_BINARY,__FILE__,'--worker'],base_path(),['DB_DATABASE'=>$schema,'BCRYPT_ROUNDS'=>'4']);$p->setTimeout(45);$p->start();$children[]=$p;}
 $results=[];
 foreach($children as $p){$p->wait();if(!$p->isSuccessful())throw new RuntimeException($p->getErrorOutput());$results[]=trim($p->getOutput());}
 sort($results);
 if($results!==['conflict','created'] || DB::table('merchants')->count()!==1 || DB::table('merchant_memberships')->where('user_id',$user->id)->count()!==1)throw new RuntimeException('Race invariant failed');
 echo "PASS MySQL concurrent owner creation, exactly one store
";
}finally{
 foreach($children as $p)if($p->isRunning())$p->stop();
 DB::purge('mysql');config(['database.connections.mysql.database'=>$original]);DB::purge('mysql');
 if(preg_match('/^rejify_race_[a-f0-9]{16}$/D',$schema))DB::statement("DROP DATABASE $schema");
}
