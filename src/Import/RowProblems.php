<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Import;

/**
 * Everything wrong with one row. A row with problems is not saved; the import goes on with the next row.
 * Listeners of PreSaveRowEvent add their own problems here, as many as they find.
 */
final class RowProblems implements \Countable
{
    /** @var list<string> */
    private array $problems = [];

    public function add(string $problem): void
    {
        $problem = trim($problem);
        if ($problem !== '' && !\in_array($problem, $this->problems, true)) {
            $this->problems[] = $problem;
        }
    }

    /** "Price "abc" is not a number" / "Name is required for a new object" */
    public function addForColumn(string $label, mixed $value, string $message): void
    {
        $shown = self::show($value);
        $this->add($shown === '' ? $label.' '.$message : \sprintf('%s "%s" %s', $label, $shown, $message));
    }

    public static function show(mixed $value): string
    {
        if (\is_array($value)) {
            return implode(' | ', array_map(self::show(...), $value));
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (\is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (\is_object($value)) {
            return method_exists($value, '__toString') ? (string) $value : $value::class;
        }
        $text = trim((string) $value);

        return mb_strlen($text) > 80 ? mb_substr($text, 0, 77).'...' : $text;
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->problems;
    }

    public function isEmpty(): bool
    {
        return $this->problems === [];
    }

    public function count(): int
    {
        return \count($this->problems);
    }
}
