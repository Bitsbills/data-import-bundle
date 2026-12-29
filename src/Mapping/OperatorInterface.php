<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One step of a mapping's pipeline: gets the value of the step before (the cell, or a list of cells for a mapping
 * with several columns) and returns the changed value.
 *
 * Services implementing this interface are tagged "catlyn_data_import.operator" automatically.
 */
#[AutoconfigureTag('catlyn_data_import.operator')]
interface OperatorInterface
{
    /** The id stored in templates, e.g. "numeric". */
    public static function type(): string;

    /** The name shown in the editor, e.g. "Number (strict)". */
    public function label(): string;

    /** @return list<SettingsField> */
    public function settings(): array;

    /**
     * @param array<string, mixed> $settings
     *
     * @throws ValueRefusedException when the value can't be read: the row is refused with this message
     */
    public function apply(mixed $value, array $settings, RowContext $context): mixed;
}
