<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Import;

use Catlyn\Cache\RuntimeCache;
use Catlyn\DataImportBundle\Event\PostSaveRowEvent;
use Catlyn\DataImportBundle\Event\PreSaveRowEvent;
use Catlyn\DataImportBundle\Event\RowRefusedEvent;
use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Catlyn\DataImportBundle\Exception\ValueRefusedException;
use Catlyn\DataImportBundle\Mapping\FieldConverter;
use Catlyn\DataImportBundle\Mapping\OperatorRegistry;
use Catlyn\DataImportBundle\Mapping\TargetRegistry;
use Catlyn\DataImportBundle\Mapping\Values;
use Catlyn\DataImportBundle\Resolver\Resolver;
use Catlyn\DataImportBundle\Template\Template;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\Element\ValidationException;
use Doctrine\DBAL\Connection;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Imports one row: finds or creates the object, runs every mapping (operators, then the target), lets listeners
 * check the result, and saves, or refuses the row with every problem found. A dry run does all of it except saving.
 */
class RowImporter
{
    public function __construct(
        private readonly Resolver $resolver,
        private readonly OperatorRegistry $operators,
        private readonly TargetRegistry $targets,
        private readonly EventDispatcherInterface $events,
        private readonly Connection $db,
    ) {
    }

    public function import(Template $template, ?ClassDefinition $class, RowData $row, int $rowNumber, bool $dryRun = false, ?int $runId = null): RowOutcome
    {
        $context = new RowContext($template, $class, $row, $rowNumber, $dryRun, $runId);
        $resolver = $template->resolver();
        $strategy = $this->resolver->strategy($context);
        $strategySettings = $this->resolver->strategySettings($context);
        $idLabel = $strategy->identifierLabel($strategySettings);

        try {
            $context->identifier = $strategy->identifier($strategySettings, $context);
            $existing = $strategy->find($context->identifier, $strategySettings, $context);
        } catch (ValueRefusedException $e) {
            $context->problems->addForColumn($idLabel, $context->identifier, $e->getMessage());

            return $this->refuse($context, $idLabel);
        }

        if ($existing !== null && !$resolver['update']) {
            return new RowOutcome(RowOutcome::SKIPPED, $rowNumber, $context->identifier, (int) $existing->getId(), 'exists already, the template only creates new objects', path: $existing->getRealFullPath());
        }
        if ($existing === null && !$resolver['create']) {
            return new RowOutcome(RowOutcome::SKIPPED, $rowNumber, $context->identifier, null, 'not found, the template only updates existing objects');
        }

        $rowHash = sha1($template->fingerprint().json_encode($row->values));
        if ($existing !== null && $template->processing()['skipUnchanged'] && $this->storedHash($template, $context->identifier) === $rowHash) {
            return new RowOutcome(RowOutcome::UNCHANGED, $rowNumber, $context->identifier, (int) $existing->getId(), path: $existing->getRealFullPath());
        }

        try {
            if ($existing !== null) {
                $context->object = $existing;
            } else {
                $context->isNew = true;
                $context->object = $this->resolver->newObject($context, $context->identifier);
                $strategy->prepareNew($context->object, $context->identifier, $strategySettings, $context);
            }
        } catch (ValueRefusedException $e) {
            $context->problems->addForColumn($idLabel, $context->identifier, $e->getMessage());

            return $this->refuse($context, $idLabel);
        }

        foreach ($template->mappings() as $mapping) {
            $this->map($mapping, $context);
        }

        $this->events->dispatch(new PreSaveRowEvent($context));
        if (!$context->problems->isEmpty()) {
            return $this->refuse($context, $idLabel);
        }

        $this->resolver->applyPublishing($context);
        $object = $context->object;
        $action = $context->isNew ? RowOutcome::CREATED : RowOutcome::UPDATED;
        if ($dryRun) {
            $this->forget($context);

            return new RowOutcome($action, $rowNumber, $context->identifier, $object->getId() ? (int) $object->getId() : null, changes: $context->changes, path: $object->getParentId() ? $object->getRealFullPath() : null);
        }

        try {
            $object->save([
                'versionNote' => 'Data import: '.$template->name.($runId ? ' (run '.$runId.')' : ''),
            ]);
        } catch (ValidationException $e) {
            $context->problems->add(self::validationMessage($e));

            return $this->refuse($context, $idLabel);
        } catch (\Throwable $e) {
            $context->problems->add('could not be saved: '.$e->getMessage());

            return $this->refuse($context, $idLabel);
        }

        foreach ($context->afterSaveJobs() as $job) {
            $job($object);
        }
        $this->storeHash($template, $context->identifier, $rowHash, (int) $object->getId());
        $this->events->dispatch(new PostSaveRowEvent($context));

        return new RowOutcome($action, $rowNumber, $context->identifier, (int) $object->getId(), changes: $context->changes, path: $object->getRealFullPath());
    }

    /** @param array<string, mixed> $mapping */
    private function map(array $mapping, RowContext $context): void
    {
        $label = $mapping['label'] !== '' ? $mapping['label'] : 'Column';
        $columns = $mapping['columns'];
        foreach ($columns as $column) {
            if (!$context->row->has($column)) {
                $context->problems->add(\sprintf('%s: the file has no column "%s"', $label, (string) $column));

                return;
            }
        }
        $raw = match (\count($columns)) {
            0 => null,
            1 => $context->row->get($columns[0]),
            default => array_map(static fn ($c) => $context->row->get($c), $columns),
        };
        $value = $raw;
        try {
            foreach ($mapping['operators'] as $operator) {
                $value = $this->operators->get($operator['type'])->apply($value, $operator['settings'], $context);
            }
        } catch (ValueRefusedException $e) {
            $context->problems->addForColumn($label, $e->value ?? $raw, $e->getMessage());

            return;
        }

        $required = $mapping['required'];
        if (Values::isEmpty($value) && ($required === 'always' || ($required === 'new' && $context->isNew))) {
            $context->problems->add(\sprintf('%s is required%s', $label, $required === 'new' ? ' for a new object' : ''));

            return;
        }

        try {
            $this->targets->get($mapping['target']['type'])->assign($context->object, $value, $mapping['target']['settings'], $context);
        } catch (ValueRefusedException $e) {
            $context->problems->addForColumn($label, $e->value ?? $raw, $e->getMessage());

            return;
        } catch (InvalidTemplateException $e) {
            $context->problems->add($label.': '.$e->getMessage());

            return;
        } catch (\Throwable $e) {
            $context->problems->add(\sprintf('%s could not be set: %s', $label, $e->getMessage()));

            return;
        }
        if (!Values::isEmpty($value)) {
            $context->changes[$label] = FieldConverter::display($value);
        }
    }

    private function refuse(RowContext $context, string $idLabel): RowOutcome
    {
        $who = $context->identifier !== '' ? $idLabel.' '.$context->identifier : 'Row '.$context->rowNumber;
        $message = \sprintf('%s not imported: %s', $who, implode('; ', $context->problems->all()));
        $this->events->dispatch(new RowRefusedEvent($context, $message));
        $this->forget($context);

        return new RowOutcome(RowOutcome::REFUSED, $context->rowNumber, $context->identifier, $context->object?->getId() ? (int) $context->object->getId() : null, $message, $context->changes, $context->problems->all());
    }

    /** An existing object changed in memory but not saved must not be saved later by someone else. */
    private function forget(RowContext $context): void
    {
        if (!$context->isNew && $context->object?->getId()) {
            RuntimeCache::set('object_'.$context->object->getId(), null);
        }
    }

    private static function validationMessage(ValidationException $e): string
    {
        $messages = [$e->getMessage()];
        foreach ($e->getSubItems() as $sub) {
            $messages[] = $sub->getMessage();
        }

        return implode('; ', array_unique(array_filter($messages)));
    }

    private function storedHash(Template $template, string $identifier): ?string
    {
        $hash = $this->db->fetchOne(
            'SELECT h.row_hash FROM catlyn_data_import_row_hash h JOIN objects o ON o.id = h.object_id WHERE h.template_id = ? AND h.identifier_hash = ?',
            [(int) $template->id, sha1($identifier)],
        );

        return $hash === false ? null : (string) $hash;
    }

    private function storeHash(Template $template, string $identifier, string $rowHash, int $objectId): void
    {
        if ($template->id === null) {
            return;
        }
        $this->db->executeStatement(
            'REPLACE INTO catlyn_data_import_row_hash (template_id, identifier_hash, row_hash, object_id, updated_at) VALUES (?, ?, ?, ?, ?)',
            [$template->id, sha1($identifier), $rowHash, $objectId, time()],
        );
    }
}
