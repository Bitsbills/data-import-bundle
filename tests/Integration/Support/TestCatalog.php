<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Integration\Support;

use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\ClassDefinition\Layout;
use Catlyn\Model\DataObject\Classificationstore;
use Catlyn\Model\DataObject\QuantityValue\Unit;

/**
 * The classes, Classification Store and units the integration tests import into. Created once, kept afterwards.
 *
 * DiProduct: sku, name (localized), price (>= 0), stock (whole), active, color (select), brand (-> DiBrand),
 * categories (-> DiCategory), attributes (Classification Store "DI test": group DME), gallery, released (date).
 */
final class TestCatalog
{
    public const STORE = 'DI test';
    public const GROUP = 'DME';

    public static function ensure(): void
    {
        $kg = self::unit('di-kg', 'kg', 'Kilogram');
        self::unit('di-g', 'g', 'Gram', 'di-kg', 0.001);

        self::makeClass('DiBrand', [self::input('name', 'Name')]);
        self::makeClass('DiCategory', [self::input('name', 'Name')]);
        $store = self::store();
        self::group($store, $kg);

        $name = self::input('name', 'Name');
        $localized = new Data\Localizedfields();
        $localized->setName('localizedfields');
        $localized->addChild($name);
        $color = self::field(new Data\Select(), ['name' => 'color', 'title' => 'Color', 'options' => [['key' => 'Red', 'value' => 'red'], ['key' => 'Blue', 'value' => 'blue']]]);
        $brand = self::field(new Data\ManyToOneRelation(), ['name' => 'brand', 'title' => 'Brand', 'objectsAllowed' => true, 'classes' => [['classes' => 'DiBrand']]]);
        $categories = self::field(new Data\ManyToManyObjectRelation(), ['name' => 'categories', 'title' => 'Categories', 'classes' => [['classes' => 'DiCategory']]]);
        $attributes = self::field(new Data\Classificationstore(), ['name' => 'attributes', 'title' => 'Attributes', 'storeId' => (int) $store->getId(), 'allowedGroupIds' => []]);

        self::makeClass('DiProduct', [
            self::input('sku', 'SKU'),
            $localized,
            self::field(new Data\Numeric(), ['name' => 'price', 'title' => 'Price', 'minValue' => 0, 'decimalPrecision' => 2]),
            self::field(new Data\Numeric(), ['name' => 'stock', 'title' => 'Stock', 'integer' => true]),
            self::field(new Data\Checkbox(), ['name' => 'active', 'title' => 'Active']),
            $color,
            $brand,
            $categories,
            $attributes,
            self::field(new Data\ImageGallery(), ['name' => 'gallery', 'title' => 'Gallery']),
            self::field(new Data\Date(), ['name' => 'released', 'title' => 'Released']),
        ]);
    }

    /** Removes the objects the tests made (classes stay). */
    public static function clean(string $folder = '/DataImportTest'): void
    {
        $object = DataObject::getByPath($folder);
        $object?->delete();
    }

    private static function unit(string $id, string $abbreviation, string $name, ?string $base = null, ?float $factor = null): Unit
    {
        $unit = Unit::getById($id);
        if ($unit instanceof Unit) {
            return $unit;
        }
        $unit = new Unit();
        $unit->setId($id);
        $unit->setAbbreviation($abbreviation);
        $unit->setLongname($name);
        if ($base) {
            $unit->setBaseunit($base);
            $unit->setFactor($factor);
        }
        $unit->save();

        return $unit;
    }

    private static function store(): Classificationstore\StoreConfig
    {
        $store = Classificationstore\StoreConfig::getByName(self::STORE);
        if ($store instanceof Classificationstore\StoreConfig) {
            return $store;
        }
        $store = new Classificationstore\StoreConfig();
        $store->setName(self::STORE);
        $store->save();

        return $store;
    }

    private static function group(Classificationstore\StoreConfig $store, Unit $kg): void
    {
        $storeId = (int) $store->getId();
        $group = Classificationstore\GroupConfig::getByName(self::GROUP, $storeId);
        if (!$group instanceof Classificationstore\GroupConfig) {
            $group = new Classificationstore\GroupConfig();
            $group->setStoreId($storeId);
            $group->setName(self::GROUP);
            $group->save();
        }
        $keys = [
            'maxWeight' => ['quantityValue', 'Max. user weight', ['validUnits' => [$kg->getId(), 'di-g'], 'defaultUnit' => $kg->getId()]],
            'foldable' => ['booleanSelect', 'Foldable', []],
            'material' => ['select', 'Material', ['options' => [['key' => 'Aluminium', 'value' => 'Aluminium'], ['key' => 'Steel', 'value' => 'Steel']]]],
            'colours' => ['multiselect', 'Colours', ['options' => [['key' => 'Black', 'value' => 'Black'], ['key' => 'Grey', 'value' => 'Grey'], ['key' => 'Blue', 'value' => 'Blue']]]],
            'seatWidth' => ['numeric', 'Seat width (cm)', ['minValue' => 0]],
        ];
        $sorter = 0;
        foreach ($keys as $name => [$type, $title, $extra]) {
            $key = Classificationstore\KeyConfig::getByName($name, $storeId);
            if (!$key instanceof Classificationstore\KeyConfig) {
                $key = new Classificationstore\KeyConfig();
                $key->setStoreId($storeId);
                $key->setName($name);
                $key->setTitle($title);
                $key->setType($type);
                $key->setEnabled(true);
                $key->setDescription($title.' (test)');
                $key->setDefinition(json_encode(['fieldtype' => $type, 'name' => $name, 'title' => $title, 'datatype' => 'data'] + $extra));
                $key->save();
            }
            if (!Classificationstore\KeyGroupRelation::getByGroupAndKeyId((int) $group->getId(), (int) $key->getId())) {
                $relation = new Classificationstore\KeyGroupRelation();
                $relation->setGroupId((int) $group->getId());
                $relation->setKeyId((int) $key->getId());
                $relation->setSorter(++$sorter);
                $relation->save();
            }
        }
    }

    /** @param list<Data> $fields */
    private static function makeClass(string $name, array $fields): ClassDefinition
    {
        $existing = ClassDefinition::getByName($name);
        if ($existing instanceof ClassDefinition) {
            return $existing;
        }
        $panel = new Layout\Panel();
        $panel->setName('main');
        foreach ($fields as $field) {
            $panel->addChild($field);
        }
        $root = new Layout\Panel();
        $root->setName('pimcore_root');
        $root->addChild($panel);

        $class = new ClassDefinition();
        $class->setName($name);
        $class->setId(strtolower($name));
        $class->setLayoutDefinitions($root);
        $class->save();

        return $class;
    }

    private static function input(string $name, string $title): Data\Input
    {
        return self::field(new Data\Input(), ['name' => $name, 'title' => $title]);
    }

    /**
     * @template T of Data
     *
     * @param T $field
     *
     * @return T
     */
    private static function field(Data $field, array $props): Data
    {
        foreach ($props as $prop => $value) {
            $field->{'set'.ucfirst($prop)}($value);
        }

        return $field;
    }
}
