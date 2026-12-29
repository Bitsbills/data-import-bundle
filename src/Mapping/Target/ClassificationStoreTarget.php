<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Mapping\Target;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\ColumnHint;
use Catlyn\DataImportBundle\Mapping\FieldConverter;
use Catlyn\DataImportBundle\Mapping\SettingsField;
use Catlyn\DataImportBundle\Mapping\SheetHintInterface;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Classificationstore;
use Catlyn\Model\DataObject\Concrete;

/**
 * A key of a Classification Store field. The key's group is switched on for the object. By default an empty cell
 * keeps the current value, so a supplier sheet only changes the attributes it fills in.
 */
final class ClassificationStoreTarget extends AbstractTarget implements SheetHintInterface
{
    /** @var array<string, array{0: Classificationstore\GroupConfig, 1: Classificationstore\KeyConfig, 2: Data}> */
    private array $resolved = [];

    public function __construct(private readonly FieldConverter $converter)
    {
    }

    public static function type(): string
    {
        return 'classificationStore';
    }

    public function label(): string
    {
        return 'Classification Store key';
    }

    public function settings(): array
    {
        return [
            new SettingsField('field', 'Classification Store field', 'field', required: true),
            new SettingsField('group', 'Group', 'csGroup', help: 'Name or id of the group.', required: true),
            new SettingsField('key', 'Key', 'csKey', help: 'Name or id of the key.', required: true),
            new SettingsField('language', 'Language', 'language', help: 'Empty: the value for all languages.'),
            new SettingsField('emptyCell', 'Empty cell', 'select', 'keep', ['keep' => 'Keeps the current value', 'clear' => 'Clears the value']),
        ];
    }

    public function validate(array $settings, ClassDefinition $class): void
    {
        $this->resolve($class, $settings);
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return array{0: Classificationstore\GroupConfig, 1: Classificationstore\KeyConfig, 2: Data}
     */
    public function resolve(ClassDefinition $class, array $settings): array
    {
        $fieldName = (string) ($settings['field'] ?? '');
        $cacheKey = $class->getName().'|'.$fieldName.'|'.($settings['group'] ?? '').'|'.($settings['key'] ?? '');
        if (isset($this->resolved[$cacheKey])) {
            return $this->resolved[$cacheKey];
        }
        $field = $class->getFieldDefinition($fieldName);
        if (!$field instanceof Data\Classificationstore) {
            throw new InvalidTemplateException(\sprintf('"%s" is not a Classification Store field of class %s.', $fieldName, $class->getName()));
        }
        $storeId = $field->getStoreId();
        $groupRef = trim((string) ($settings['group'] ?? ''));
        $keyRef = trim((string) ($settings['key'] ?? ''));
        if (preg_match('/^(\d+)-(\d+)$/', $keyRef, $m)) { // "groupId-keyId", as the Pimcore Data Importer stores it
            [$groupRef, $keyRef] = [$m[1], $m[2]];
        }
        $group = ctype_digit($groupRef) ? Classificationstore\GroupConfig::getById((int) $groupRef) : Classificationstore\GroupConfig::getByName($groupRef, $storeId);
        if (!$group instanceof Classificationstore\GroupConfig) {
            throw new InvalidTemplateException(\sprintf('Classification Store group "%s" not found.', $groupRef));
        }
        $key = ctype_digit($keyRef) ? Classificationstore\KeyConfig::getById((int) $keyRef) : Classificationstore\KeyConfig::getByName($keyRef, $storeId);
        if (!$key instanceof Classificationstore\KeyConfig) {
            throw new InvalidTemplateException(\sprintf('Classification Store key "%s" not found.', $keyRef));
        }
        if (!Classificationstore\KeyGroupRelation::getByGroupAndKeyId((int) $group->getId(), (int) $key->getId())) {
            throw new InvalidTemplateException(\sprintf('Key "%s" is not in group "%s".', $key->getName(), $group->getName()));
        }
        $definition = Classificationstore\Service::getFieldDefinitionFromKeyConfig($key);
        if (!$definition instanceof Data) {
            throw new InvalidTemplateException(\sprintf('Key "%s" has no valid definition.', $key->getName()));
        }

        return $this->resolved[$cacheKey] = [$group, $key, $definition];
    }

    public function assign(Concrete $object, mixed $value, array $settings, RowContext $context): void
    {
        [$group, $key, $definition] = $this->resolve($object->getClass(), $settings);
        if (Values::isEmpty($value) && self::keepEmpty($settings)) {
            return;
        }
        $fieldName = (string) $settings['field'];
        $store = $object->get($fieldName);
        if (!$store instanceof Classificationstore) {
            $store = new Classificationstore();
            $store->setObject($object);
            $store->setFieldname($fieldName);
        }
        $converted = Values::isEmpty($value) ? null : $this->converter->convert($definition, $value, $object);
        $language = (string) ($settings['language'] ?? '');
        $store->setLocalizedKeyValue((int) $group->getId(), (int) $key->getId(), $converted, $language !== '' ? $language : 'default');
        $active = $store->getActiveGroups();
        if (empty($active[$group->getId()])) {
            $active[$group->getId()] = true;
            $store->setActiveGroups($active);
        }
        $object->set($fieldName, $store);
    }

    public function sheetHint(array $settings, ?ClassDefinition $class, ColumnHint $hint): void
    {
        if ($class === null) {
            return;
        }
        try {
            [, $key, $definition] = $this->resolve($class, $settings);
        } catch (\Throwable) {
            return;
        }
        self::hintForField($definition, $this->converter, $hint);
        $hint->note((string) $key->getDescription());
    }
}
