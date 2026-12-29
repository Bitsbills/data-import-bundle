<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\DataObject\ClassDefinition;

/** Strict Yes/No: yes, no, true, false, 1, 0, y, n (and your own words). Anything else refuses the row. */
final class BooleanOperator extends AbstractOperator implements SheetHintInterface
{
    public static function type(): string
    {
        return 'boolean';
    }

    public function label(): string
    {
        return 'Yes / No (strict)';
    }

    public function settings(): array
    {
        return [
            new SettingsField('trueWords', 'Also read as Yes', 'text', '', help: 'Comma separated, e.g. "available, in stock".'),
            new SettingsField('falseWords', 'Also read as No', 'text', ''),
        ];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        $true = self::list($settings['trueWords'] ?? '');
        $false = self::list($settings['falseWords'] ?? '');

        return Values::each($value, static fn ($v) => Values::boolean($v, $true, $false));
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        $hint->list = ['Yes', 'No'];
        $hint->strict = true;
    }
}
