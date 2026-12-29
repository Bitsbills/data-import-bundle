<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Target;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Lookup\ObjectFinder;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\DataImportBundle\Sheet\ObjectValueList;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\Element\ElementInterface;

/**
 * Relations to objects found by path, id or a field ("Brand: ACME", "Categories: Walkers | Rollators").
 * A value that finds nothing refuses the row.
 */
final class RelationTarget extends AbstractTarget implements SheetHintInterface
{
    public function __construct(private readonly ObjectFinder $finder, private readonly ?ObjectValueList $lists = null)
    {
    }

    public static function type(): string
    {
        return 'relation';
    }

    public function label(): string
    {
        return 'Relation to objects';
    }

    public function settings(): array
    {
        return [
            new SettingsField('field', 'Relation field', 'field', required: true),
            new SettingsField('by', 'Find by', 'select', 'field', ['field' => 'A field', 'path' => 'Full path', 'id' => 'ID']),
            new SettingsField('class', 'Class of the related objects', 'class'),
            new SettingsField('lookupField', 'Field', 'field', help: 'The field of the related class that holds the value.'),
            new SettingsField('language', 'Language', 'language', help: 'For a localized lookup field.'),
            new SettingsField('separator', 'Separator for several values', 'text', '|'),
            new SettingsField('mode', 'Existing relations', 'select', 'replace', ['replace' => 'Replaced', 'append' => 'Kept, new ones added']),
            new SettingsField('emptyCell', 'Empty cell', 'select', 'keep', ['keep' => 'Keeps the current relations', 'clear' => 'Removes all relations']),
        ];
    }

    public function validate(array $settings, ClassDefinition $class): void
    {
        [$field] = self::field($class, (string) ($settings['field'] ?? ''));
        if (!$field instanceof Data\ManyToOneRelation && !$field instanceof Data\ManyToManyObjectRelation && !$field instanceof Data\ManyToManyRelation) {
            throw new InvalidTemplateException(\sprintf('"%s" is not a relation field.', $field->getName()));
        }
        if (($settings['by'] ?? 'field') === 'field' && (empty($settings['class']) || empty($settings['lookupField']))) {
            throw new InvalidTemplateException(\sprintf('Relation "%s": choose the class and the field that finds the related objects.', $field->getName()));
        }
    }

    public function assign(Concrete $object, mixed $value, array $settings, RowContext $context): void
    {
        $name = (string) ($settings['field'] ?? '');
        [$field, $localized] = self::field($object->getClass(), $name);
        $language = self::language('', $localized);
        if (Values::isEmpty($value)) {
            if (!self::keepEmpty($settings)) {
                $object->set($name, $field instanceof Data\ManyToOneRelation ? null : [], $language);
            }

            return;
        }
        $separator = (string) ($settings['separator'] ?? '|') ?: '|';
        $items = [];
        foreach ((array) $value as $item) {
            if ($item instanceof ElementInterface) {
                $items[] = $item;
                continue;
            }
            foreach (explode($separator, Values::text($item)) as $part) {
                if (trim($part) !== '') {
                    $items[] = trim($part);
                }
            }
        }

        $found = [];
        foreach ($items as $item) {
            if ($item instanceof ElementInterface) {
                $found[] = $item;
                continue;
            }
            $matches = $this->finder->find($item, (string) ($settings['by'] ?? 'field'), (string) ($settings['class'] ?? '') ?: null, (string) ($settings['lookupField'] ?? '') ?: null, (string) ($settings['language'] ?? '') ?: null);
            if ($matches === []) {
                throw new ValueRefusedException('not found', $item);
            }
            if (\count($matches) > 1) {
                throw new ValueRefusedException(\sprintf('matches %d objects, use a unique value', \count($matches)), $item);
            }
            $found[] = $matches[0];
        }

        if ($field instanceof Data\ManyToOneRelation) {
            if (\count($found) > 1) {
                throw new ValueRefusedException('has several values, the field takes one');
            }
            $object->set($name, $found[0] ?? null, $language);

            return;
        }
        if (($settings['mode'] ?? 'replace') === 'append') {
            $found = [...((array) ($object->get($name, $language) ?? [])), ...$found];
        }
        $unique = [];
        foreach ($found as $element) {
            $unique[$element->getType().$element->getId()] = $element;
        }
        $object->set($name, array_values($unique), $language);
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        $values = $this->lists?->values((string) ($settings['by'] ?? 'field'), (string) ($settings['class'] ?? ''), (string) ($settings['lookupField'] ?? ''), (string) ($settings['language'] ?? '') ?: null);
        if ($values === null) {
            return;
        }
        $hint->list = $values;
        try {
            [$field] = $class ? self::field($class, (string) ($settings['field'] ?? '')) : [null];
        } catch (\Throwable) {
            $field = null;
        }
        if (!$field instanceof Data\ManyToOneRelation) {
            $hint->strict = false;
            $hint->note(\sprintf('Several values: separate them with %s.', (string) ($settings['separator'] ?? '|') ?: '|'));
        }
    }
}
