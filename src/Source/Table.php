<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Source;

use Catlyn\DataImportBundle\Import\RowData;

/** The rows of a file. Row numbers are the ones the editor sees in Excel (the header row is 1 in most sheets). */
final class Table
{
    /**
     * @param list<string>                $headers
     * @param iterable<int, list<mixed>> $rows    row number => cells
     */
    public function __construct(public readonly array $headers, private readonly iterable $rows)
    {
    }

    /** @return \Generator<int, RowData> */
    public function rows(?int $limit = null): \Generator
    {
        $count = 0;
        foreach ($this->rows as $number => $values) {
            $row = new RowData($this->headers, array_values($values));
            if ($row->isEmpty()) {
                continue;
            }
            if ($limit !== null && $count >= $limit) {
                return;
            }
            ++$count;
            yield $number => $row;
        }
    }
}
