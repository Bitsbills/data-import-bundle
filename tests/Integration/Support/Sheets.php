<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Integration\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class Sheets
{
    /**
     * @param list<string>      $headers
     * @param list<list<mixed>> $rows
     */
    public static function xlsx(string $path, array $headers, array $rows, string $sheet = 'Products'): string
    {
        $book = new Spreadsheet();
        $ws = $book->getActiveSheet();
        $ws->setTitle($sheet);
        $ws->fromArray([$headers, ...$rows], null, 'A1', true);
        (new Xlsx($book))->save($path);

        return $path;
    }
}
