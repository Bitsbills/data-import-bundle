<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Operator;

use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Lookup\ObjectFinder;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\DataImportBundle\Sheet\ObjectValueList;
use Catlyn\Model\DataObject\ClassDefinition;

/**
 * "ACME" -> the Brand object whose name is ACME. Missing objects are never created: the row is refused, so a typo in
 * the sheet can't add a new brand. Use it before a direct target on a relation field.
 */
final class LookupOperator extends AbstractOperator implements SheetHintInterface
{
    public function __construct(private readonly ObjectFinder $finder, private readonly ?ObjectValueList $lists = null)
    {
    }

    public static function type(): string
    {
        return 'lookup';
    }

    public function label(): string
    {
        return 'Find object';
    }

    public function settings(): array
    {
        return [
            new SettingsField('by', 'Find by', 'select', 'field', ['field' => 'A field', 'path' => 'Full path', 'id' => 'ID']),
            new SettingsField('class', 'Class', 'class'),
            new SettingsField('field', 'Field', 'field', help: 'A field of the class chosen above.'),
            new SettingsField('language', 'Language', 'language', help: 'For localized fields.'),
            new SettingsField('ignoreMissing', 'Leave out values that are not found (instead of refusing the row)', 'checkbox', false),
            new SettingsField('sheetList', 'Dropdown in the Excel sheet', 'checkbox', true),
        ];
    }

    public function apply(mixed $value, array $settings, RowContext $context): mixed
    {
        $by = (string) ($settings['by'] ?? 'field');
        $class = (string) ($settings['class'] ?? '');
        $field = (string) ($settings['field'] ?? '');
        $language = (string) ($settings['language'] ?? '') ?: null;
        $ignore = self::bool($settings, 'ignoreMissing', false);

        $one = function ($v) use ($by, $class, $field, $language, $ignore) {
            if (Values::isEmpty($v)) {
                return null;
            }
            if (\is_object($v)) {
                return $v;
            }
            $found = $this->finder->find(Values::text($v), $by, $class ?: null, $field ?: null, $language);
            if (\count($found) === 1) {
                return $found[0];
            }
            if ($found === [] && $ignore) {
                return null;
            }
            throw new ValueRefusedException($found === [] ? 'not found' : \sprintf('matches %d objects, use a unique value', \count($found)));
        };

        if (\is_array($value)) {
            $out = [];
            foreach ($value as $v) {
                try {
                    $found = $one($v);
                } catch (ValueRefusedException $e) {
                    throw new ValueRefusedException($e->getMessage(), Values::text($v));
                }
                if ($found !== null) {
                    $out[] = $found;
                }
            }

            return $out;
        }

        return $one($value);
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        if (!self::bool($settings, 'sheetList', true) || $this->lists === null) {
            return;
        }
        $values = $this->lists->values((string) ($settings['by'] ?? 'field'), (string) ($settings['class'] ?? ''), (string) ($settings['field'] ?? ''), (string) ($settings['language'] ?? '') ?: null);
        if ($values !== null) {
            $hint->list = $values;
        }
    }
}
