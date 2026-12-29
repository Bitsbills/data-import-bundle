<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Sheet;

use Catlyn\Model\DataObject\ClassDefinition;
use Doctrine\DBAL\Connection;

/**
 * Values for the dropdown of a column whose cells name other objects (by a field or by path).
 * Lists longer than MAX are not offered: Excel dropdowns are not made for thousands of values.
 */
class ObjectValueList
{
    public const MAX = 2000;

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<string>|null */
    public function values(string $by, string $className, string $field, ?string $language = null): ?array
    {
        $class = $className !== '' ? ClassDefinition::getByName($className) : null;
        if ($class === null || $by === 'id') {
            return null;
        }
        if ($by === 'path') {
            $values = $this->db->fetchFirstColumn(
                'SELECT CONCAT(path, `key`) FROM objects WHERE classId = ? ORDER BY path, `key` LIMIT '.(self::MAX + 1),
                [$class->getId()],
            );
        } else {
            $column = \in_array($field, ['key', 'o_key'], true) ? '`key`' : '`'.str_replace('`', '', $field).'`';
            $table = 'object_'.$class->getId();
            if ($field !== 'key' && $class->getFieldDefinition($field) === null) {
                $language = $language ?: (\Catlyn\Tool::getDefaultLanguage() ?? 'en');
                $table = 'object_localized_'.$class->getId().'_'.preg_replace('/[^a-zA-Z_]/', '', $language);
            }
            try {
                $values = $this->db->fetchFirstColumn(
                    'SELECT DISTINCT '.$column.' FROM '.$table.' WHERE '.$column.' IS NOT NULL AND '.$column.' <> \'\' ORDER BY 1 LIMIT '.(self::MAX + 1),
                );
            } catch (\Throwable) {
                return null;
            }
        }

        return \count($values) > self::MAX ? null : array_values(array_map('strval', $values));
    }
}
