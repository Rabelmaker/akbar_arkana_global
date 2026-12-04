<?php

namespace App\Domains\Catalog;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as WorkbookReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as WorkbookWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ProductWorkbook
{
    public function read(string $path, array $columns, int $limit): array
    {
        $this->validateArchive($path);
        $reader = new WorkbookReader;
        $reader->setReadDataOnly(true)->setReadEmptyCells(false);

        try {
            $sheets = $reader->listWorksheetInfo($path);
            if (count($sheets) !== 1 || $sheets[0]['totalRows'] > $limit + 1 || $sheets[0]['totalColumns'] > count($columns)) {
                throw ValidationException::withMessages(['file' => __('Gunakan satu sheet sesuai template dan isi paling banyak 100 baris produk.')]);
            }
            $workbook = $reader->load($path);
        } catch (Exception) {
            throw ValidationException::withMessages(['file' => __('Berkas XLSX tidak dapat dibaca.')]);
        }

        try {
            $sheet = $workbook->getSheet(0);
            $rows = [];
            $last = $sheet->getHighestDataRow();
            for ($r = 1; $r <= $last; $r++) {
                $values = [];
                foreach ($columns as $offset => $column) {
                    $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($offset + 1).$r);
                    if ($cell->getDataType() === DataType::TYPE_FORMULA || $cell->getDataType() === DataType::TYPE_ERROR) {
                        throw ValidationException::withMessages(['file' => __('Baris :row berisi rumus atau kesalahan Excel. Gunakan nilai tetap.', ['row' => $r])]);
                    }

                    $value = $cell->getValue();
                    $values[] = is_bool($value) ? (int) $value : $value;
                }

                if ($r === 1) {
                    if ($values !== $columns) {
                        throw ValidationException::withMessages(['file' => __('Kolom XLSX harus sesuai dengan template KasirAja.')]);
                    }

                    continue;
                }
                if (collect($values)->contains(fn ($value) => $value !== null && $value !== '')) {
                    $rows[$r] = $values;
                }
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['file' => __('XLSX belum berisi produk.')]);
            }

            return $rows;
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    public function download(string $name, array $columns, iterable $records): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $records): void {
            $workbook = new Spreadsheet;
            try {
                $sheet = $workbook->getActiveSheet();
                $sheet->setTitle('Produk');
                $sheet->freezePane('A2');
                $lastColumn = Coordinate::stringFromColumnIndex(count($columns));

                foreach ($columns as $offset => $column) {
                    $letter = Coordinate::stringFromColumnIndex($offset + 1);
                    $sheet->setCellValueExplicit($letter.'1', $column, DataType::TYPE_STRING);
                    $sheet->getColumnDimension($letter)->setWidth(in_array($column, ['description', 'name', 'category_code', 'subcategory_code'], true) ? 28 : 18);
                    if (in_array($column, ['barcode', 'sku', 'category_code', 'subcategory_code'], true)) {
                        $sheet->getStyle($letter.':'.$letter)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                    }
                }
                $sheet->getStyle('A1:'.$lastColumn.'1')->getFont()->setBold(true);

                $row = 2;
                foreach ($records as $record) {
                    foreach ($columns as $offset => $column) {
                        $value = $record->{$column};
                        if ($value === null) {
                            continue;
                        }
                        $address = Coordinate::stringFromColumnIndex($offset + 1).$row;
                        if (in_array($column, ['selling_price', 'cost_price', 'is_active'], true)) {
                            $sheet->setCellValueExplicit($address, (string) $value, DataType::TYPE_NUMERIC);
                        } else {
                            $sheet->setCellValueExplicit($address, (string) $value, DataType::TYPE_STRING);
                        }
                    }

                    $row++;
                }

                (new WorkbookWriter($workbook))->save('php://output');
            } finally {
                $workbook->disconnectWorksheets();
            }
        }, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function validateArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['file' => __('Berkas XLSX tidak valid.')]);
        }

        try {
            $bytes = 0;
            if ($zip->numFiles > 128) {
                throw ValidationException::withMessages(['file' => __('Struktur XLSX terlalu besar.')]);
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if ($entry === false) {
                    throw ValidationException::withMessages(['file' => __('Berkas XLSX tidak valid.')]);
                }

                $bytes += $entry['size'];
                if ($bytes > 16 * 1024 * 1024) {
                    throw ValidationException::withMessages(['file' => __('Struktur XLSX terlalu besar.')]);
                }
            }
        } finally {
            $zip->close();
        }
    }
}
