<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\DataObject\ClassDefinition;

/** The value of an empty cell. */
final class DefaultOperator extends AbstractOperator implements SheetHintInterface
{
    public static function type(): string
    {
        return 'default';
    }

    public function label(): string
    {
        return 'Default when empty';
    }

    public function settings(): array
    {
        return [new SettingsField('value', 'Value', 'text', '')];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        return Values::isEmpty($value) ? ($settings['value'] ?? null) : $value;
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        $hint->note(\sprintf('Empty means "%s".', (string) ($settings['value'] ?? '')));
    }
}
