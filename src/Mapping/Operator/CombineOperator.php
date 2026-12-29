<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\Values;

/** Joins a list (several columns, or a split value) into one text. */
final class CombineOperator extends AbstractOperator
{
    public static function type(): string
    {
        return 'combine';
    }

    public function label(): string
    {
        return 'Combine into one text';
    }

    public function settings(): array
    {
        return [
            new SettingsField('glue', 'Put between', 'text', ' '),
            new SettingsField('skipEmpty', 'Leave out empty values', 'checkbox', true),
        ];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        $parts = array_map(Values::text(...), $value);
        if (self::bool($settings, 'skipEmpty', true)) {
            $parts = array_filter($parts, static fn ($p) => trim($p) !== '');
        }

        return $parts === [] ? null : implode(str_replace('\n', "\n", (string) ($settings['glue'] ?? ' ')), $parts);
    }
}
