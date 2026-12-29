<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\DataObject\ClassDefinition;

/** Strict date: Excel dates and the formats you list; anything else refuses the row. */
final class DateOperator extends AbstractOperator implements SheetHintInterface
{
    public static function type(): string
    {
        return 'date';
    }

    public function label(): string
    {
        return 'Date (strict)';
    }

    public function settings(): array
    {
        return [new SettingsField('formats', 'Formats', 'text', 'Y-m-d, d.m.Y', help: 'PHP date formats, tried in this order. Excel dates always work.')];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        $formats = self::list($settings['formats'] ?? '');

        return Values::each($value, static fn ($v) => Values::date($v, $formats));
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        $hint->date = true;
        $hint->note('A date, e.g. '.date(self::list($settings['formats'] ?? '')[0] ?? 'Y-m-d', mktime(0, 0, 0, 12, 31, 2026)).'.');
    }
}
