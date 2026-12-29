<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\SettingsField;

/** Always the same value, whatever the cell holds. A mapping with this operator needs no column. */
final class StaticOperator extends AbstractOperator
{
    public static function type(): string
    {
        return 'static';
    }

    public function label(): string
    {
        return 'Fixed value';
    }

    public function settings(): array
    {
        return [new SettingsField('value', 'Value', 'text', '')];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        return $settings['value'] ?? null;
    }
}
