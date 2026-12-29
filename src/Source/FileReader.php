<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Source;

use Catlyn\DataImportBundle\Exception\SourceException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads Excel (xlsx, xls, ods), CSV and JSON files into a Table, with the source settings of a template:
 * sheet name and header row for Excel, delimiter and encoding for CSV, the path to the list for JSON.
 */
class FileReader
{
    /** @param array<string, mixed> $source */
    public function read(string $path, array $source): Table
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new SourceException('The file can\'t be found or read. Upload it again.');
        }
        $format = self::format($path, (string) ($source['format'] ?? ''));

        return match ($format) {
            'csv' => $this->csv($path, $source),
            'json' => $this->json($path, $source),
            default => $this->spreadsheet($path, $source),
        };
    }

    /** @return list<string> */
    public function sheetNames(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);

            return method_exists($reader, 'listWorksheetNames') ? array_values($reader->listWorksheetNames($path)) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    public static function format(string $path, string $configured = ''): string
    {
        $extension = strtolower(pathinfo($path, \PATHINFO_EXTENSION));
        if (\in_array($extension, ['csv', 'txt', 'tsv'], true)) {
            return 'csv';
        }
        if ($extension === 'json') {
            return 'json';
        }
        if (\in_array($extension, ['xlsx', 'xls', 'ods', 'xlsm'], true)) {
            return 'xlsx';
        }

        return $configured !== '' ? $configured : 'xlsx';
    }

    /** @param array<string, mixed> $source */
    private function spreadsheet(string $path, array $source): Table
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
        } catch (\Throwable) {
            throw new SourceException('This is not an Excel file. Save it as .xlsx, or choose CSV or JSON in the template.');
        }
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        $sheetName = trim((string) ($source['sheet'] ?? ''));
        if ($sheetName !== '' && method_exists($reader, 'listWorksheetNames')) {
            $names = $reader->listWorksheetNames($path);
            $match = null;
            foreach ($names as $name) {
                if (strcasecmp(trim($name), $sheetName) === 0) {
                    $match = $name;
                }
            }
            if ($match === null) {
                throw new SourceException(\sprintf('The file has no sheet "%s" (it has: %s).', $sheetName, implode(', ', $names)));
            }
            $reader->setLoadSheetsOnly([$match]);
        }
        try {
            $book = $reader->load($path, IReader::IGNORE_EMPTY_CELLS);
        } catch (\Throwable $e) {
            throw new SourceException('The Excel file can\'t be read: '.$e->getMessage());
        }
        $sheet = $book->getSheet(0);

        return $this->fromRows($this->sheetRows($sheet), (int) ($source['headerRow'] ?? 1));
    }

    /** @return \Generator<int, list<mixed>> */
    private function sheetRows(Worksheet $sheet): \Generator
    {
        $highestColumn = $sheet->getHighestDataColumn();
        foreach ($sheet->getRowIterator() as $row) {
            $number = $row->getRowIndex();
            $values = $sheet->rangeToArray('A'.$number.':'.$highestColumn.$number, null, true, false, false)[0] ?? [];
            yield $number => array_map(static fn ($v) => \is_string($v) ? str_replace("\r\n", "\n", $v) : $v, array_values($values));
        }
    }

    /** @param array<string, mixed> $source */
    private function csv(string $path, array $source): Table
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new SourceException('The file can\'t be read.');
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $encoding = strtoupper(trim((string) ($source['encoding'] ?? 'UTF-8')) ?: 'UTF-8');
        if ($encoding !== 'UTF-8') {
            $converted = @mb_convert_encoding($content, 'UTF-8', $encoding);
            if ($converted === false) {
                throw new SourceException(\sprintf('The file can\'t be read as %s.', $encoding));
            }
            $content = $converted;
        } elseif (!mb_check_encoding($content, 'UTF-8')) {
            throw new SourceException('The file is not UTF-8. Choose its encoding in the template (e.g. Windows-1252).');
        }
        $delimiter = (string) ($source['delimiter'] ?? ',');
        if ($delimiter === 'auto' || $delimiter === '') {
            $delimiter = self::guessDelimiter($content);
        } elseif ($delimiter === '\t' || $delimiter === 'tab') {
            $delimiter = "\t";
        }
        $enclosure = (string) ($source['enclosure'] ?? '"') ?: '"';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $rows = (static function () use ($handle, $delimiter, $enclosure) {
            $number = 0;
            while (($cells = fgetcsv($handle, null, $delimiter, $enclosure, '')) !== false) {
                ++$number;
                if ($cells === [null]) {
                    continue;
                }
                yield $number => $cells;
            }
            fclose($handle);
        })();

        return $this->fromRows($rows, (int) ($source['headerRow'] ?? 1));
    }

    public static function guessDelimiter(string $content): string
    {
        $firstLine = strtok($content, "\n") ?: '';
        $best = ',';
        $bestCount = 0;
        foreach ([',', ';', "\t", '|'] as $candidate) {
            $count = substr_count($firstLine, $candidate);
            if ($count > $bestCount) {
                [$best, $bestCount] = [$candidate, $count];
            }
        }

        return $best;
    }

    /** @param array<string, mixed> $source */
    private function json(string $path, array $source): Table
    {
        try {
            $data = json_decode((string) file_get_contents($path), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SourceException('The JSON file can\'t be read: '.$e->getMessage());
        }
        $jsonPath = trim((string) ($source['jsonPath'] ?? ''));
        if ($jsonPath !== '') {
            foreach (explode('.', $jsonPath) as $part) {
                if (!\is_array($data) || !\array_key_exists($part, $data)) {
                    throw new SourceException(\sprintf('The JSON file has no "%s".', $jsonPath));
                }
                $data = $data[$part];
            }
        }
        if (!\is_array($data) || !array_is_list($data)) {
            throw new SourceException('The JSON file must hold a list of records'.($jsonPath === '' ? ' (or set the path to the list in the template)' : '').'.');
        }
        $headers = [];
        foreach ($data as $record) {
            foreach (array_keys((array) $record) as $key) {
                $headers[(string) $key] = true;
            }
        }
        $headers = array_keys($headers);
        $rows = [];
        foreach ($data as $i => $record) {
            $record = (array) $record;
            $rows[$i + 1] = array_map(static fn ($h) => $record[$h] ?? null, $headers);
        }

        return new Table(array_map('strval', $headers), $rows);
    }

    /**
     * @param iterable<int, list<mixed>> $rows
     */
    private function fromRows(iterable $rows, int $headerRow): Table
    {
        $iterator = (static fn () => yield from $rows)();
        $headers = [];
        if ($headerRow > 0) {
            while ($iterator->valid()) {
                $number = $iterator->key();
                $values = $iterator->current();
                $iterator->next();
                if ($number === $headerRow) {
                    $headers = array_map(static fn ($h) => trim((string) $h), $values);
                    break;
                }
                if ($number > $headerRow) {
                    break;
                }
            }
            if ($headers === []) {
                throw new SourceException(\sprintf('Row %d (the header row) is empty.', $headerRow));
            }
            while ($headers !== [] && end($headers) === '') {
                array_pop($headers);
            }
        }

        $data = (static function () use ($iterator, &$headers, $headerRow) {
            while ($iterator->valid()) {
                $number = $iterator->key();
                $values = $iterator->current();
                $iterator->next();
                if ($number <= $headerRow) {
                    continue;
                }
                yield $number => $values;
            }
        })();

        if ($headerRow === 0) {
            // no header row: "Column 1", "Column 2", ... from the widest of the first rows
            $buffer = [];
            $width = 0;
            foreach ($data as $number => $values) {
                $buffer[$number] = $values;
                $width = max($width, \count($values));
            }
            $headers = array_map(static fn ($i) => 'Column '.($i + 1), range(0, max(0, $width - 1)));

            return new Table($headers, $buffer);
        }

        return new Table($headers, $data);
    }
}
