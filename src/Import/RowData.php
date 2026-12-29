<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Import;

/**
 * One row of the source file: the header texts and the cell values in column order.
 */
final class RowData
{
    /** @var array<string, int> header text (trimmed, lower case) => position */
    private array $index = [];

    /**
     * @param list<string> $headers
     * @param list<mixed>  $values
     */
    public function __construct(public readonly array $headers, public readonly array $values)
    {
        foreach ($headers as $i => $header) {
            $key = self::key($header);
            if ($key !== '' && !isset($this->index[$key])) {
                $this->index[$key] = $i;
            }
        }
    }

    public static function key(string $header): string
    {
        return mb_strtolower(trim(rtrim(trim($header), '*')));
    }

    /** Whether the file has this column (by header text or position). */
    public function has(int|string $column): bool
    {
        return \is_int($column) ? $column >= 0 && $column < max(\count($this->headers), \count($this->values)) : isset($this->index[self::key($column)]);
    }

    /** The cell of a column, by header text ("Price", "Price *" matches too) or position (0 = first). Null if missing. */
    public function get(int|string $column): mixed
    {
        $position = \is_int($column) ? $column : ($this->index[self::key($column)] ?? null);

        return $position === null ? null : ($this->values[$position] ?? null);
    }

    /** @return array<string, mixed> header => value, for the run log */
    public function toAssoc(): array
    {
        $out = [];
        foreach ($this->values as $i => $value) {
            $header = trim($this->headers[$i] ?? '');
            $out[$header !== '' ? $header : '#'.($i + 1)] = $value;
        }

        return $out;
    }

    public function isEmpty(): bool
    {
        foreach ($this->values as $value) {
            if ($value !== null && trim((string) (\is_scalar($value) ? $value : json_encode($value))) !== '') {
                return false;
            }
        }

        return true;
    }
}
