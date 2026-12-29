<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Migration;

/**
 * What a converter knows while one Pimcore configuration is converted, and where it reports what it could not convert.
 */
final class ConversionContext
{
    /** @var list<string> */
    public array $notes = [];

    /**
     * @param array<string, mixed> $pimcore   the whole Pimcore configuration
     * @param string               $className the class of the imported objects
     * @param bool                 $positions columns are referenced by position (xlsx, csv), not by key (json)
     * @param string               $where     the part being converted, e.g. 'Mapping "Price"', for notes
     */
    public function __construct(
        public readonly array $pimcore,
        public readonly string $className,
        public readonly bool $positions = true,
        public string $where = '',
    ) {
    }

    /** A column reference from a Pimcore dataSourceIndex: a position (0 = first column) or a JSON key. */
    public function column(mixed $dataSourceIndex): int|string
    {
        if (\is_array($dataSourceIndex)) {
            $dataSourceIndex = $dataSourceIndex[0] ?? '';
        }
        $text = trim((string) $dataSourceIndex);

        return $this->positions && ctype_digit($text) ? (int) $text : $text;
    }

    public function note(string $note): void
    {
        $note = ($this->where !== '' ? $this->where.': ' : '').$note;
        if (!\in_array($note, $this->notes, true)) {
            $this->notes[] = $note;
        }
    }
}
