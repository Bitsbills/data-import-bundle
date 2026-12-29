<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\DataObject\ClassDefinition;

/** Strict number: "12.5" -> 12.5, empty -> empty, "abc" refuses the row (never turned into 0 or null). */
final class NumericOperator extends AbstractOperator implements SheetHintInterface
{
    public static function type(): string
    {
        return 'numeric';
    }

    public function label(): string
    {
        return 'Number (strict)';
    }

    public function settings(): array
    {
        return [
            new SettingsField('min', 'Smallest allowed', 'number', 0, help: 'Leave empty for no limit.'),
            new SettingsField('max', 'Largest allowed', 'number'),
            new SettingsField('integer', 'Whole numbers only', 'checkbox', false),
            new SettingsField('decimalSeparator', 'Decimal separator', 'select', '.', ['.' => '1234.56', ',' => '1234,56']),
        ];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        $min = \array_key_exists('min', $settings) ? self::float($settings, 'min') : 0.0;
        $max = self::float($settings, 'max');
        $integer = self::bool($settings, 'integer', false);
        $separator = (string) ($settings['decimalSeparator'] ?? '.');

        return Values::each($value, static function ($v) use ($min, $max, $integer, $separator) {
            try {
                return Values::number($v, $min, $max, $integer, $separator);
            } catch (ValueRefusedException $e) {
                throw new ValueRefusedException($e->getMessage());
            }
        });
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        $hint->number = true;
        $hint->integer = self::bool($settings, 'integer', false);
        $hint->min = \array_key_exists('min', $settings) ? self::float($settings, 'min') : 0.0;
        $hint->max = self::float($settings, 'max');
        $hint->note(ucfirst(substr(Values::numberRule($hint->min, $hint->max, $hint->integer), 7)).'.');
    }
}
