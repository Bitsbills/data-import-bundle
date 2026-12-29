<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Sheet;

use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Template\Template;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Adds or changes what the Excel sheet of a template offers for a column, e.g. the category paths of one website.
 * Runs after the targets and operators gave their hints. Tagged "catlyn_data_import.sheet_list" automatically.
 */
#[AutoconfigureTag('catlyn_data_import.sheet_list')]
interface ListProviderInterface
{
    /** @param array<string, mixed> $mapping the normalized mapping (label, columns, operators, target) */
    public function hint(array $mapping, Template $template, ColumnHint $hint): void;
}
