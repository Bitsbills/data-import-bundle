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
use Catlyn\Model\DataObject\Data\QuantityValue;
use Catlyn\Model\DataObject\QuantityValue\Unit;

/**
 * "12.5" + unit kg -> 12.5 kg. The unit is fixed, comes from another column, or is written in the cell ("12.5 kg").
 */
final class QuantityValueOperator extends AbstractOperator implements SheetHintInterface
{
    public static function type(): string
    {
        return 'quantityValue';
    }

    public function label(): string
    {
        return 'Quantity with unit';
    }

    public function settings(): array
    {
        return [
            new SettingsField('unitSource', 'Unit comes from', 'select', 'static', ['static' => 'Always the same unit', 'column' => 'From another column', 'value' => 'Written in the cell (12 kg)']),
            new SettingsField('unit', 'Unit', 'unit', help: 'Abbreviation or id of the unit, for "always the same unit". Also the unit when the cell has none.'),
            new SettingsField('unitColumn', 'Unit column', 'column'),
            new SettingsField('min', 'Smallest allowed', 'number', 0),
            new SettingsField('decimalSeparator', 'Decimal separator', 'select', '.', ['.' => '1234.56', ',' => '1234,56']),
        ];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        return Values::each($value, fn ($v) => $this->one($v, $settings, $context));
    }

    /** @param array<string, mixed> $settings */
    private function one(mixed $value, array $settings, RowContext $context): ?QuantityValue
    {
        if ($value instanceof QuantityValue) {
            return $value;
        }
        if (Values::isEmpty($value)) {
            return null;
        }
        $source = (string) ($settings['unitSource'] ?? 'static');
        $unitText = (string) ($settings['unit'] ?? '');
        $text = trim(Values::text($value));
        if ($source === 'value' && preg_match('/^([-+]?[\d\s.,\']+)\s*(\S.*)?$/u', $text, $m)) {
            $text = trim($m[1]);
            $unitText = trim($m[2] ?? '') !== '' ? trim($m[2]) : $unitText;
        } elseif ($source === 'column') {
            $unitText = trim(Values::text($context->row->get(\is_numeric($settings['unitColumn'] ?? null) ? (int) $settings['unitColumn'] : (string) ($settings['unitColumn'] ?? '')))) ?: $unitText;
        }
        $min = \array_key_exists('min', $settings) ? self::float($settings, 'min') : 0.0;
        $number = Values::number($text, $min, null, false, (string) ($settings['decimalSeparator'] ?? '.'));
        $unit = $unitText === '' ? null : self::unit($unitText);
        if ($unitText !== '' && $unit === null) {
            throw new ValueRefusedException(\sprintf('has an unknown unit "%s"', $unitText));
        }

        return new QuantityValue($number, $unit);
    }

    public static function unit(string $text): ?Unit
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        return Unit::getById($text) ?? Unit::getByAbbreviation($text) ?? Unit::getByReference($text);
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        $source = (string) ($settings['unitSource'] ?? 'static');
        $unit = (string) ($settings['unit'] ?? '');
        if ($source === 'static') {
            $hint->number = true;
            $hint->min = \array_key_exists('min', $settings) ? self::float($settings, 'min') : 0.0;
            $abbr = $unit !== '' ? (self::unit($unit)?->getAbbreviation() ?? $unit) : '';
            if (!array_filter($hint->notes, static fn ($n) => str_starts_with($n, 'A number'))) {
                $hint->note('A number'.($abbr !== '' ? ' in '.$abbr : '').'.');
            }
        } elseif ($source === 'value') {
            $hint->note('A number and its unit, e.g. 12.5 kg.');
        }
    }
}
