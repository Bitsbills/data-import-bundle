<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Unit\Source;

use Catlyn\DataImportBundle\Exception\SourceException;
use Catlyn\DataImportBundle\Source\FileReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

final class FileReaderTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/di-reader-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    private function rows(string $path, array $source = []): array
    {
        $table = (new FileReader())->read($path, $source + ['headerRow' => 1]);
        $out = [];
        foreach ($table->rows() as $number => $row) {
            $out[$number] = $row->toAssoc();
        }

        return [$table->headers, $out];
    }

    public function testCsvWithSemicolonAndBom(): void
    {
        file_put_contents($this->dir.'/a.csv', "\xEF\xBB\xBFSKU;Name\nA-1;Walker\n;\nA-2;\"Roll;ator\"\n");
        [$headers, $rows] = $this->rows($this->dir.'/a.csv', ['delimiter' => 'auto']);
        self::assertSame(['SKU', 'Name'], $headers);
        self::assertSame([2 => ['SKU' => 'A-1', 'Name' => 'Walker'], 4 => ['SKU' => 'A-2', 'Name' => 'Roll;ator']], $rows, 'empty rows are skipped, row numbers kept');
    }

    public function testCsvEncoding(): void
    {
        file_put_contents($this->dir.'/w.csv', mb_convert_encoding("Name\nGrün\n", 'Windows-1252', 'UTF-8'));
        [, $rows] = $this->rows($this->dir.'/w.csv', ['encoding' => 'Windows-1252']);
        self::assertSame('Grün', $rows[2]['Name']);
        $this->expectException(SourceException::class);
        $this->rows($this->dir.'/w.csv');
    }

    public function testHeaderRowFurtherDown(): void
    {
        file_put_contents($this->dir.'/h.csv', "Supplier price list\n\nSKU,Price\nA-1,10\n");
        [$headers, $rows] = $this->rows($this->dir.'/h.csv', ['headerRow' => 3]);
        self::assertSame(['SKU', 'Price'], $headers);
        self::assertSame([4 => ['SKU' => 'A-1', 'Price' => '10']], $rows);
    }

    public function testNoHeaderRow(): void
    {
        file_put_contents($this->dir.'/n.csv', "A-1,10\nA-2,20,x\n");
        [$headers, $rows] = $this->rows($this->dir.'/n.csv', ['headerRow' => 0]);
        self::assertSame(['Column 1', 'Column 2', 'Column 3'], $headers);
        self::assertCount(2, $rows);
    }

    public function testJson(): void
    {
        file_put_contents($this->dir.'/p.json', json_encode(['data' => ['items' => [['sku' => 'A-1', 'price' => 10], ['sku' => 'A-2', 'tags' => ['a', 'b']]]]]));
        [$headers, $rows] = $this->rows($this->dir.'/p.json', ['jsonPath' => 'data.items']);
        self::assertSame(['sku', 'price', 'tags'], $headers);
        self::assertSame(['sku' => 'A-2', 'price' => null, 'tags' => ['a', 'b']], $rows[2]);
        $this->expectExceptionMessage('must hold a list of records');
        $this->rows($this->dir.'/p.json');
    }

    public function testXlsxSheetByName(): void
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle('Instructions')->fromArray([['Read me']]);
        $book->createSheet()->setTitle('Products')->fromArray([['SKU', 'Price', 'EAN'], ['A-1', 9.5, 4006381333931]]);
        (new Xlsx($book))->save($this->dir.'/b.xlsx');

        [$headers, $rows] = $this->rows($this->dir.'/b.xlsx', ['sheet' => 'products']);
        self::assertSame(['SKU', 'Price', 'EAN'], $headers);
        self::assertSame('A-1', $rows[2]['SKU']);
        self::assertEquals(9.5, $rows[2]['Price']);
        self::assertSame(['Instructions', 'Products'], (new FileReader())->sheetNames($this->dir.'/b.xlsx'));

        $this->expectExceptionMessage('The file has no sheet "Prices" (it has: Instructions, Products)');
        $this->rows($this->dir.'/b.xlsx', ['sheet' => 'Prices']);
    }

    public function testMissingFile(): void
    {
        $this->expectException(SourceException::class);
        (new FileReader())->read($this->dir.'/nope.xlsx', []);
    }
}
