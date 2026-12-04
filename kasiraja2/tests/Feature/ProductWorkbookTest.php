<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as WorkbookReader;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as WorkbookWriter;

test('XLSX import and export preserve identifiers and do not evaluate formulas', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $catalog = "/api/v1/catalog/{$merchant}";
    $headers = ['Origin' => 'http://localhost', 'Accept' => 'application/json'];
    $this->actingAs($admin);
    $category = $this->postJson($catalog.'/categories', [
        'name' => 'Minuman', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $headers)->assertCreated()->json('code');
    $template = $this->get($catalog.'/product-csv/template?format=xlsx', $headers)->assertOk()
        ->assertDownload('template-produk.xlsx')->streamedContent();
    $this->post($catalog.'/product-csv/preview', [
        'file' => UploadedFile::fake()->createWithContent('empty.xlsx', $template),
    ], $headers)->assertUnprocessable()->assertJsonValidationErrors('file');

    $path = tempnam(sys_get_temp_dir(), 'kasiraja-xlsx-');
    try {
        file_put_contents($path, $template);
        $workbook = (new WorkbookReader)->load($path);
        $sheet = $workbook->getSheet(0);
        $sheet->fromArray(['Kopi', 'KOPI-XLSX', null, null, $category, null, null, null, 1200.5, null, 'retail', true], null, 'A2');
        $sheet->setCellValueExplicit('C2', '000123', DataType::TYPE_STRING);
        $sheet->setCellValue('D2', '=1+1');
        $writer = new WorkbookWriter($workbook);
        $writer->setPreCalculateFormulas(false)->save($path);
        $this->post($catalog.'/product-csv/preview', [
            'file' => UploadedFile::fake()->createWithContent('formula.xlsx', file_get_contents($path)),
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('products', 0);

        $sheet->setCellValueExplicit('D2', '=literal', DataType::TYPE_STRING);
        $writer->save($path);
        $file = fn () => ['file' => UploadedFile::fake()->createWithContent('products.xlsx', file_get_contents($path))];
        $this->post($catalog.'/product-csv/preview', $file(), $headers)->assertOk()->assertJsonPath('can_import', true);
        $this->post($catalog.'/product-csv/import', $file(), $headers)->assertCreated()->assertJsonPath('imported', 1);
        $this->assertDatabaseHas('products', ['sku' => 'KOPI-XLSX', 'barcode' => '000123', 'description' => '=literal']);

        $export = $this->get($catalog.'/product-csv/export?format=xlsx', $headers)->assertOk()
            ->assertDownload('produk-kasiraja.xlsx')->streamedContent();
        file_put_contents($path, $export);
        $exportedWorkbook = (new WorkbookReader)->load($path);
        $output = $exportedWorkbook->getSheet(0);
        expect($output->getCell('C2')->getValue())->toBe('000123');
        expect($output->getCell('D2')->getDataType())->toBe(DataType::TYPE_STRING);
        expect($output->getCell('D2')->getValue())->toBe('=literal');
        expect($output->getCell('I2')->getValue())->toBe(1200.5);

        $output->setCellValue('I2', 1400.25);
        (new WorkbookWriter($exportedWorkbook))->save($path);
        $pricing = [...$file(), 'mode' => 'prices'];
        $token = $this->post($catalog.'/product-csv/preview', $pricing, $headers)->assertOk()
            ->assertJsonPath('rows.0.changes.after.selling_price', '1400.25')->json('preview_token');
        $this->post($catalog.'/product-csv/import', [...$pricing, 'preview_token' => $token], $headers)
            ->assertOk()->assertJsonPath('updated', 1);
        $this->assertDatabaseHas('products', ['sku' => 'KOPI-XLSX', 'selling_price' => 1400.25]);
    } finally {
        unlink($path);
    }
});
