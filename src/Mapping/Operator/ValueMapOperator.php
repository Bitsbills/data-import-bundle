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

/** Translates the supplier's words into yours: "Red => red", "Rot => red". Upper and lower case don't matter. */
final class ValueMapOperator extends AbstractOperator implements SheetHintInterface
{
    public static function type(): string
    {
        return 'valueMap';
    }

    public function label(): string
    {
        return 'Translate values';
    }

    public function settings(): array
    {
        return [
            new SettingsField('map', 'Translations', 'textarea', '', help: 'One per line: from => to'),
            new SettingsField('strict', 'Refuse values that are not listed', 'checkbox', false),
        ];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        $map = self::parse((string) ($settings['map'] ?? ''));
        $strict = self::bool($settings, 'strict', false);

        return Values::each($value, static function ($v) use ($map, $strict) {
            if (Values::isEmpty($v)) {
                return $v;
            }
            $key = mb_strtolower(trim(Values::text($v)));
            if (\array_key_exists($key, $map)) {
                return $map[$key];
            }
            if ($strict) {
                throw new ValueRefusedException(\sprintf('is not allowed (allowed: %s)', implode(', ', array_keys($map))));
            }

            return $v;
        });
    }

    /** @return array<string, string> lower-case source => target */
    public static function parse(string $map): array
    {
        $out = [];
        foreach (preg_split('/\R/', $map) ?: [] as $line) {
            if (!str_contains($line, '=>')) {
                continue;
            }
            [$from, $to] = array_map('trim', explode('=>', $line, 2));
            if ($from !== '') {
                $out[mb_strtolower($from)] = $to;
            }
        }

        return $out;
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        if (self::bool($settings, 'strict', false)) {
            $sources = [];
            foreach (preg_split('/\R/', (string) ($settings['map'] ?? '')) ?: [] as $line) {
                if (str_contains($line, '=>')) {
                    $sources[] = trim(explode('=>', $line, 2)[0]);
                }
            }
            $hint->list = array_values(array_filter($sources, static fn ($s) => $s !== ''));
            $hint->strict = true;
        }
    }
}
