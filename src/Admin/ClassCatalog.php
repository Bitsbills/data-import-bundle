<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Admin;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Tool;
use Doctrine\DBAL\Connection;

/**
 * What the template editor offers: classes and their fields, Classification Store groups and keys, units, languages.
 */
class ClassCatalog
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array{name: string, title: string}> */
    public function classes(): array
    {
        $out = [];
        foreach ((new ClassDefinition\Listing())->getClasses() as $class) {
            $out[] = ['name' => $class->getName(), 'title' => $class->getTitle() ?: $class->getName()];
        }
        usort($out, static fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function fields(string $className): array
    {
        $class = ClassDefinition::getByName($className);
        if ($class === null) {
            return [];
        }
        $out = [['name' => 'key', 'title' => 'Object key', 'type' => 'key', 'localized' => false]];
        foreach ($class->getFieldDefinitions() as $field) {
            if ($field instanceof Data\Localizedfields) {
                foreach ($field->getFieldDefinitions() as $localized) {
                    $out[] = $this->describe($localized, true);
                }
                continue;
            }
            $out[] = $this->describe($field, false);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function describe(Data $field, bool $localized): array
    {
        $info = [
            'name' => $field->getName(),
            'title' => $field->getTitle() ?: $field->getName(),
            'type' => $field->getFieldtype(),
            'localized' => $localized,
            'mandatory' => (bool) $field->getMandatory(),
        ];
        if ($field instanceof Data\Classificationstore) {
            $info['storeId'] = $field->getStoreId();
        }
        if ($field instanceof Data\Relations\AbstractRelations && method_exists($field, 'getClasses')) {
            $info['classes'] = array_values(array_filter(array_map(static fn ($c) => (string) ($c['classes'] ?? ''), $field->getClasses())));
        }
        if (($field instanceof Data\Select || $field instanceof Data\Multiselect) && $field->getOptions()) {
            $info['options'] = array_map(static fn ($o) => (string) ($o['value'] ?? ''), $field->getOptions());
        }

        return $info;
    }

    /** @return list<array{id: int, name: string, keys: list<array<string, mixed>>}> groups of a store with their keys */
    public function classificationStore(int $storeId): array
    {
        $groups = $this->db->fetchAllAssociative('SELECT id, name, description FROM classificationstore_groups WHERE storeId = ? ORDER BY name', [$storeId]);
        $keys = $this->db->fetchAllAssociative(
            'SELECT r.groupId, k.id, k.name, k.title, k.type, k.description FROM classificationstore_relations r JOIN classificationstore_keys k ON k.id = r.keyId WHERE k.storeId = ? AND k.enabled = 1 ORDER BY r.sorter, k.name',
            [$storeId],
        );
        $byGroup = [];
        foreach ($keys as $key) {
            $byGroup[(int) $key['groupId']][] = ['id' => (int) $key['id'], 'name' => (string) $key['name'], 'title' => (string) ($key['title'] ?: $key['name']), 'type' => (string) $key['type'], 'description' => (string) $key['description']];
        }

        return array_map(static fn ($g) => ['id' => (int) $g['id'], 'name' => (string) $g['name'], 'keys' => $byGroup[(int) $g['id']] ?? []], $groups);
    }

    /** @return list<array{id: string, abbreviation: string, name: string}> */
    public function units(): array
    {
        try {
            $rows = $this->db->fetchAllAssociative('SELECT id, abbreviation, longname FROM quantityvalue_units ORDER BY abbreviation');
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn ($u) => ['id' => (string) $u['id'], 'abbreviation' => (string) $u['abbreviation'], 'name' => (string) ($u['longname'] ?: $u['abbreviation'])], $rows);
    }

    /** @return list<string> */
    public function languages(): array
    {
        return array_values(Tool::getValidLanguages());
    }
}
