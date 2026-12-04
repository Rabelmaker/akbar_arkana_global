<?php

namespace App\Domains\Catalog;

use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductTransfer
{
    private const LIMIT = 100;

    private const COLUMNS = [
        'name', 'sku', 'barcode', 'description', 'category_code', 'category_name', 'subcategory_code',
        'subcategory_name', 'selling_price', 'cost_price', 'type', 'is_active',
    ];

    public function __construct(
        private CatalogAccess $access,
        private TenantEntitlements $entitlements,
        private ProductAttributes $attributes,
        private ProductWorkbook $workbook,
    ) {}

    public function template(Request $request, int $merchant): StreamedResponse
    {
        $this->access->tenant($request, $merchant);

        return $request->query('format') === 'xlsx'
            ? $this->workbook->download('template-produk.xlsx', self::COLUMNS, [])
            : $this->download('template-produk.csv', []);
    }

    public function export(Request $request, int $merchant): StreamedResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $records = DB::table('products')
            ->join('product_categories as classification', 'classification.id', '=', 'products.category_id')
            ->leftJoin('product_categories as parent', 'parent.id', '=', 'classification.parent_id')
            ->whereNull('products.deleted_at')->where('products.tenant_id', $tenant)->orderBy('products.id')
            ->select('products.name', 'products.sku', 'products.barcode', 'products.description',
                'products.selling_price', 'products.cost_price', 'products.type', 'products.is_active')
            ->selectRaw('coalesce(parent.code, classification.code) as category_code, coalesce(parent.name, classification.name) as category_name')
            ->selectRaw('case when parent.id is not null then classification.code end as subcategory_code')
            ->selectRaw('case when parent.id is not null then classification.name end as subcategory_name')
            ->cursor();

        if ($request->query('format') === 'xlsx') {
            abort_if(DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->count() > 5000, 422, __('Gunakan CSV untuk mengekspor lebih dari 5.000 produk.'));

            return $this->workbook->download('produk-kasiraja.xlsx', self::COLUMNS, $records);
        }

        return $this->download('produk-kasiraja.csv', $records);
    }

    public function preview(Request $request, int $merchant): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $raw = $this->read($this->file($request));
        $prices = $request->input('mode') === 'prices';

        return response()->json($this->previewRows($this->check($tenant, $raw, $prices)));
    }

    public function import(Request $request, int $merchant): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $raw = $this->read($this->file($request));
        $prices = $request->input('mode') === 'prices';
        $token = $prices ? $request->validate(['preview_token' => ['required', 'string', 'size:64']])['preview_token'] : null;

        try {
            return DB::transaction(function () use ($request, $merchant, $tenant, $raw, $prices, $token): JsonResponse {
                $this->access->lockTenant($request, $merchant, $tenant);
                $result = $this->check($tenant, $raw, $prices);
                if (! $result['can_import']) {
                    return response()->json($this->previewRows($result), 422);
                }

                $now = now();
                if ($prices) {
                    if (! hash_equals($result['preview_token'], $token)) {
                        return response()->json([
                            ...$this->previewRows($result),
                            'code' => 'product_price_preview_changed',
                        ], 409);
                    }

                    $updated = 0;
                    foreach ($result['rows'] as $row) {
                        if ($row['changes']['before'] !== $row['changes']['after']) {
                            DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('id', $row['product_id'])
                                ->update([...$row['changes']['after'], 'updated_at' => $now]);
                            $updated++;
                        }
                    }

                    return response()->json(['updated' => $updated, 'unchanged' => count($result['rows']) - $updated]);
                }

                $values = array_map(fn (array $row) => [
                    ...$row['values'], 'tenant_id' => $tenant, 'created_at' => $now, 'updated_at' => $now,
                ], $result['rows']);
                DB::table('products')->insert($values);

                return response()->json(['imported' => count($values)], 201);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['file' => __('Impor dibatalkan karena ada SKU atau barcode yang sama.')]);
        }
    }

    private function previewRows(array $result): array
    {
        foreach ($result['rows'] as &$row) {
            unset($row['values'], $row['product_id']);
        }

        return $result;
    }

    private function file(Request $request): UploadedFile
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:csv,xlsx', 'max:1024'],
            'mode' => ['sometimes', 'in:create,prices'],
        ]);

        return $request->file('file');
    }

    private function read(UploadedFile $file): array
    {
        if (Str::lower($file->getClientOriginalExtension()) === 'xlsx') {
            return $this->workbook->read($file->getPathname(), self::COLUMNS, self::LIMIT);
        }

        $text = $file->get();
        if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            throw ValidationException::withMessages(['file' => __('Gunakan berkas CSV UTF-8.')]);
        }

        $stream = fopen('php://temp', 'w+b');
        try {
            fwrite($stream, str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text);
            rewind($stream);
            $header = fgetcsv($stream, escape: '');
            if ($header !== self::COLUMNS) {
                throw ValidationException::withMessages(['file' => __('Kolom CSV harus sesuai dengan template KasirAja.')]);
            }

            $rows = [];
            while (($row = fgetcsv($stream, escape: '')) !== false) {
                if ($row === [null]) {
                    continue;
                }
                foreach ([0, 1, 2, 3] as $column) {
                    if (isset($row[$column]) && preg_match("/^'\\s*[-+=@]/", $row[$column])) {
                        $row[$column] = substr($row[$column], 1);
                    }
                }
                $rows[count($rows) + 2] = $row;
                if (count($rows) > self::LIMIT) {
                    throw ValidationException::withMessages(['file' => __('Maksimum 100 produk per berkas CSV.')]);
                }
            }
            if ($rows === []) {
                throw ValidationException::withMessages(['file' => __('CSV belum berisi produk.')]);
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private function check(int $tenant, array $raw, bool $prices): array
    {
        if ($prices) {
            return $this->checkPrices($tenant, $raw);
        }

        $quota = $this->entitlements->productQuota($tenant);
        $categories = DB::table('product_categories')->where('tenant_id', $tenant)->pluck('id', 'code');
        $seenSku = [];
        $seenBarcode = [];
        $rows = [];

        foreach ($raw as $index => $cells) {
            $result = ['row' => $index, 'sku' => null, 'errors' => []];
            if (count($cells) !== count(self::COLUMNS)) {
                $rows[] = [...$result, 'errors' => [__('Jumlah kolom tidak sesuai template.')]];

                continue;
            }
            $data = array_combine(self::COLUMNS, array_map(fn ($cell) => trim((string) $cell), $cells));
            $data['sku'] = Str::upper($data['sku']);
            $result['sku'] = $data['sku'];
            $data['barcode'] = $data['barcode'] === '' ? null : $data['barcode'];
            $data['description'] = $data['description'] === '' ? null : $data['description'];
            $data['cost_price'] = $data['cost_price'] === '' ? null : $data['cost_price'];
            $data['category_id'] = $categories->get(Str::upper($data['category_code']));
            $data['subcategory_id'] = $data['subcategory_code'] === '' ? null : $categories->get(Str::upper($data['subcategory_code']));

            try {
                if ($data['subcategory_code'] !== '' && $data['subcategory_id'] === null) {
                    throw ValidationException::withMessages(['subcategory_code' => __('Kode subkategori tidak ditemukan di tenant ini.')]);
                }
                $valid = Validator::make($data, (new ProductRequest)->rules())->validate();
                $barcodeKey = $valid['barcode'] === null ? null : Str::lower($valid['barcode']);
                if (isset($seenSku[$valid['sku']]) || ($barcodeKey !== null && isset($seenBarcode[$barcodeKey]))) {
                    throw ValidationException::withMessages(['sku' => __('SKU atau barcode berulang di berkas ini.')]);
                }
                $result['values'] = $this->attributes->prepare($tenant, $valid);
                $seenSku[$valid['sku']] = true;
                if ($barcodeKey !== null) {
                    $seenBarcode[$barcodeKey] = true;
                }
            } catch (ValidationException $error) {
                $result['errors'] = array_merge(...array_values($error->errors()));
            }

            $rows[] = $result;
        }
        $canWrite = $quota['enabled'] && $quota['limit'] >= $quota['used'] + count($raw);
        $hasErrors = collect($rows)->contains(fn (array $row) => $row['errors'] !== []);

        return [
            'can_import' => $canWrite && ! $hasErrors,
            'quota_ok' => $canWrite,
            'rows' => $rows,
        ];
    }

    private function checkPrices(int $tenant, array $raw): array
    {
        $rows = [];
        $seen = [];
        foreach ($raw as $index => $cells) {
            $row = ['row' => $index, 'sku' => null, 'errors' => []];
            if (count($cells) !== count(self::COLUMNS)) {
                $rows[] = [...$row, 'errors' => [__('Jumlah kolom tidak sesuai template.')]];

                continue;
            }

            $data = array_combine(self::COLUMNS, array_map(fn ($cell) => trim((string) $cell), $cells));
            $sku = Str::upper($data['sku']);
            $row['sku'] = $sku;
            try {
                if (isset($seen[$sku])) {
                    throw ValidationException::withMessages(['sku' => __('SKU berulang di berkas ini.')]);
                }
                $seen[$sku] = true;
                $price = Validator::make([
                    'selling_price' => $data['selling_price'],
                    'cost_price' => $data['cost_price'] === '' ? null : $data['cost_price'],
                ], ProductRequest::priceRules())->validate();
                $product = DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('sku', $sku)
                    ->first(['id', 'selling_price', 'cost_price']);
                if ($product === null) {
                    throw ValidationException::withMessages(['sku' => __('SKU tidak ditemukan di tenant ini.')]);
                }
                $row['product_id'] = $product->id;
                $row['changes'] = [
                    'before' => [
                        'selling_price' => $this->money($product->selling_price),
                        'cost_price' => $this->money($product->cost_price),
                    ],
                    'after' => [
                        'selling_price' => $this->money($price['selling_price']),
                        'cost_price' => $this->money($price['cost_price'] ?? $product->cost_price),
                    ],
                ];
            } catch (ValidationException $error) {
                $row['errors'] = array_merge(...array_values($error->errors()));
            }
            $rows[] = $row;
        }

        $enabled = $this->entitlements->catalogWritable($tenant);
        $valid = $enabled && ! collect($rows)->contains(fn (array $row) => $row['errors'] !== []);

        return [
            'can_import' => $valid,
            'quota_ok' => $enabled,
            'rows' => $rows,
            'preview_token' => $valid ? hash('sha256', json_encode([$tenant, $rows], JSON_THROW_ON_ERROR)) : null,
        ];
    }

    private function money(int|float|string|null $price): ?string
    {
        return $price === null ? null : number_format((float) $price, 2, '.', '');
    }

    private function download(string $name, iterable $records): StreamedResponse
    {
        return response()->streamDownload(function () use ($records): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS, escape: '');
            foreach ($records as $record) {
                $row = [];
                foreach (self::COLUMNS as $column) {
                    $value = $record->{$column};
                    $row[] = is_string($value) && preg_match('/^\s*[-+=@]|^[\t\r]/u', $value) ? "'".$value : $value;
                }
                fputcsv($out, $row, escape: '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
