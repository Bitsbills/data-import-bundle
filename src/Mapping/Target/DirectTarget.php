<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Target;

use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\FieldConverter;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\DataImportBundle\Sheet\ObjectValueList;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;

/** A field of the object, also a localized field in one language. */
final class DirectTarget extends AbstractTarget implements SheetHintInterface
{
    public function __construct(private readonly FieldConverter $converter, private readonly ?ObjectValueList $lists = null)
    {
    }

    public static function type(): string
    {
        return 'direct';
    }

    public function label(): string
    {
        return 'Field';
    }

    public function settings(): array
    {
        return [
            new SettingsField('field', 'Field', 'field', required: true),
            new SettingsField('language', 'Language', 'language', help: 'For localized fields. Empty: the default language.'),
            new SettingsField('emptyCell', 'Empty cell', 'select', 'keep', ['keep' => 'Keeps the current value', 'clear' => 'Clears the field']),
        ];
    }

    public function validate(array $settings, ClassDefinition $class): void
    {
        [, $localized] = self::field($class, (string) ($settings['field'] ?? ''));
        self::language((string) ($settings['language'] ?? ''), $localized);
    }

    public function assign(Concrete $object, mixed $value, array $settings, RowContext $context): void
    {
        $name = (string) ($settings['field'] ?? '');
        [$field, $localized] = self::field($object->getClass(), $name);
        if (Values::isEmpty($value) && self::keepEmpty($settings)) {
            return;
        }
        $converted = Values::isEmpty($value) ? null : $this->converter->convert($field, $value, $object);
        $object->set($name, $converted, self::language((string) ($settings['language'] ?? ''), $localized));
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        if ($class === null) {
            return;
        }
        try {
            [$field] = self::field($class, (string) ($settings['field'] ?? ''));
        } catch (\Throwable) {
            return;
        }
        self::hintForField($field, $this->converter, $hint, $this->lists);
    }
}
