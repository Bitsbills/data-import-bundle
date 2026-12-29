<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Mapping\OperatorInterface;

abstract class AbstractOperator implements OperatorInterface
{
    public function settings(): array
    {
        return [];
    }

    /** @param array<string, mixed> $settings */
    protected static function bool(array $settings, string $name, bool $default): bool
    {
        $value = $settings[$name] ?? $default;

        return \is_bool($value) ? $value : \in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    /** @param array<string, mixed> $settings */
    protected static function float(array $settings, string $name): ?float
    {
        $value = $settings[$name] ?? null;

        return $value === null || $value === '' ? null : (float) $value;
    }

    /** @return list<string> "a, b" or ["a","b"] */
    protected static function list(mixed $value): array
    {
        if (\is_array($value)) {
            return array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $value), static fn ($v) => $v !== ''));
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $value)), static fn ($v) => $v !== ''));
    }
}
