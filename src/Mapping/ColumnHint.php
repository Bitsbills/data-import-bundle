<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

/**
 * What the Excel sheet of a template shows for one column: a dropdown, number validation, a note.
 * Targets, operators and list providers fill it in.
 */
final class ColumnHint
{
    /** @var list<string>|null values for a dropdown */
    public ?array $list = null;

    /** Whether Excel refuses values that are not in the list (off for lists that allow several values). */
    public bool $strict = true;

    public bool $number = false;

    public bool $integer = false;

    public ?float $min = null;

    public ?float $max = null;

    public bool $date = false;

    /** @var list<string> */
    public array $notes = [];

    public function note(string $note): void
    {
        if ($note !== '' && !\in_array($note, $this->notes, true)) {
            $this->notes[] = $note;
        }
    }
}
