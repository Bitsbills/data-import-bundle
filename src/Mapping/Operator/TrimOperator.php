<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\Values;

/** Removes spaces (also non-breaking ones) around the text. */
final class TrimOperator extends AbstractOperator
{
    public static function type(): string
    {
        return 'trim';
    }

    public function label(): string
    {
        return 'Trim spaces';
    }

    public function settings(): array
    {
        return [new SettingsField('mode', 'Where', 'select', 'both', ['both' => 'Both sides', 'left' => 'Left', 'right' => 'Right'])];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        $mode = (string) ($settings['mode'] ?? 'both');
        $chars = " \t\n\r\0\x0B\u{00A0}";

        return Values::each($value, static function ($v) use ($mode, $chars) {
            if (!\is_string($v)) {
                return $v;
            }
            $original = $v;
            $v = match ($mode) {
                'left' => preg_replace('/^[\s\x{00A0}]+/u', '', $v),
                'right' => preg_replace('/[\s\x{00A0}]+$/u', '', $v),
                default => preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $v),
            };

            return $v ?? trim($original, $chars);
        });
    }
}
