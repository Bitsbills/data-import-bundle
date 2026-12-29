<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\Values;

/** "a | b | c" -> ["a", "b", "c"]. Empty parts are dropped, each part is trimmed. */
final class ExplodeOperator extends AbstractOperator
{
    public static function type(): string
    {
        return 'explode';
    }

    public function label(): string
    {
        return 'Split into a list';
    }

    public function settings(): array
    {
        return [new SettingsField('separator', 'Separator', 'text', '|', help: 'Use \n for a line break.')];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        $separator = str_replace('\n', "\n", (string) ($settings['separator'] ?? '|'));
        if ($separator === '') {
            $separator = '|';
        }
        $parts = [];
        foreach ((array) $value as $item) {
            if (Values::isEmpty($item)) {
                continue;
            }
            foreach (explode($separator, Values::text($item)) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $parts[] = $part;
                }
            }
        }

        return $parts;
    }
}
