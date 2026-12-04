<?php
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$order=(object)['id'=>900001,'paid_at'=>now(),'cashier_name'=>'Kasir Fixture','customer_name'=>'Pelanggan Sintetis','table_name'=>'Meja 01','payment_status'=>'paid','customer_id'=>null,'method'=>'cash','received_minor'=>10000000,'subtotal_minor'=>7200000,'discount_minor'=>280000,'tax_rate_bps'=>1100,'tax_minor'=>761200,'total_minor'=>7681200];
$branch=['name'=>'Toko Fixture Visual','address'=>'Jalan Contoh No. 1','city'=>'Bandung','phone'=>'0220000000','timezone'=>'Asia/Jakarta'];
$lines=collect([(object)['product_name'=>'Kopi Susu Aren','variant_name'=>'Dingin','packaging_name'=>'Gelas','quantity'=>2,'unit_minor'=>2800000,'total_minor'=>5600000,'addons'=>'[]'],(object)['product_name'=>'Butter Croissant','variant_name'=>null,'packaging_name'=>'Piring','quantity'=>1,'unit_minor'=>1600000,'total_minor'=>1600000,'addons'=>'[]']]);
foreach(['png','pdf'] as $format){$response=app(App\Domains\Operations\DigitalReceipt::class)->render($order,$branch,null,$lines,collect(),false,0,$format,false);file_put_contents(base_path('docs/screenshots/store-experience/struk-fixture.'.$format),$response->getContent());}
echo 'Struk fixture PNG/PDF dibuat.';
