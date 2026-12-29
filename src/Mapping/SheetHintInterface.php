<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

use Catlyn\Model\DataObject\ClassDefinition;

/**
 * Implemented by operators and targets that know what a valid cell looks like, for the template's Excel sheet.
 */
interface SheetHintInterface
{
    /** @param array<string, mixed> $settings */
    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void;
}
