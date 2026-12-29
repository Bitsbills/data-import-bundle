<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Resolver;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Import\RowContext;
use Catlyn\DataImportBundle\Mapping\Operator\SafeKeyOperator;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\Element\Service as ElementService;

/**
 * Finds the object of a row or makes a new one, in the right folder with a free key, and applies the publishing rule.
 */
class Resolver
{
    /** @var array<string, int> folder path => id, for the length of a batch */
    private array $folders = [];

    public function __construct(private readonly MatchStrategyRegistry $strategies)
    {
    }

    public function reset(): void
    {
        $this->folders = [];
    }

    public function strategy(RowContext $context): MatchStrategyInterface
    {
        return $this->strategies->get((string) $context->template->resolver()['match']['type']);
    }

    /** @return array<string, mixed> */
    public function strategySettings(RowContext $context): array
    {
        return (array) $context->template->resolver()['match']['settings'];
    }

    public function newObject(RowContext $context, string $identifier): Concrete
    {
        $class = $context->class ?? throw new InvalidTemplateException(\sprintf('Class "%s" not found.', $context->template->className));
        $objectClass = '\\Catlyn\\Model\\DataObject\\'.ucfirst($class->getName());
        /** @var Concrete $object */
        $object = new $objectClass();
        $object->setParentId($this->folderId($context));
        $object->setKey($this->key($context, $identifier));
        if ($object->getParentId() > 0 && !$context->dryRun) {
            $object->setKey(ElementService::getUniqueKey($object) ?? $object->getKey());
        }
        $object->setPublished($context->template->resolver()['publish'] === 'always' || $context->template->resolver()['publish'] === 'keep');

        return $object;
    }

    public function applyPublishing(RowContext $context): void
    {
        $object = $context->object;
        if ($object === null) {
            return;
        }
        $rule = (string) $context->template->resolver()['publish'];
        if ($rule === 'always') {
            $object->setPublished(true);
        } elseif ($context->isNew) {
            $object->setPublished($rule === 'keep');
        }
    }

    private function key(RowContext $context, string $identifier): string
    {
        $column = $context->template->resolver()['key']['column'] ?? null;
        $text = $identifier;
        if ($column !== null && $column !== '') {
            $cell = trim(Values::text($context->row->get(\is_int($column) ? $column : (string) $column)));
            if ($cell === '') {
                throw new ValueRefusedException(\sprintf('has no object key (column "%s" is empty)', (string) $column));
            }
            $text = $cell;
        }
        $key = SafeKeyOperator::key($text);
        if ($key === '') {
            throw new ValueRefusedException('has no usable object key');
        }

        return $key;
    }

    /** The folder of new objects. Missing folders are created, except in a dry run (the id is then 0). */
    private function folderId(RowContext $context): int
    {
        $folder = (array) $context->template->resolver()['folder'];
        $base = '/'.trim((string) ($folder['path'] ?? ''), '/');
        $path = $base;
        if (($folder['type'] ?? 'static') === 'column') {
            $column = $folder['column'] ?? '';
            $cell = trim(Values::text($context->row->get(\is_int($column) ? $column : (string) $column)));
            if ($cell !== '') {
                $parts = array_map(static fn ($p) => SafeKeyOperator::key($p), array_filter(array_map('trim', preg_split('#[/>]#', $cell) ?: []), static fn ($p) => $p !== ''));
                $path = rtrim($base, '/').'/'.implode('/', $parts);
            }
        }
        $path = '/'.trim($path, '/');
        if ($path === '/') {
            return 1;
        }
        if (isset($this->folders[$path])) {
            return $this->folders[$path];
        }
        $existing = DataObject::getByPath($path);
        if ($existing instanceof DataObject\AbstractObject) {
            return $this->folders[$path] = (int) $existing->getId();
        }
        if ($context->dryRun) {
            return 0;
        }
        $created = DataObject\Service::createFolderByPath($path);

        return $this->folders[$path] = (int) $created->getId();
    }

    public static function classDefinition(string $className): ?ClassDefinition
    {
        return $className === '' ? null : ClassDefinition::getByName($className);
    }
}
