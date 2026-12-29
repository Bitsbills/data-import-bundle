<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Import;

use Catlyn\DataImportBundle\Template\Template;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;

/**
 * What operators, targets and listeners know about the row being imported.
 */
final class RowContext
{
    public readonly RowProblems $problems;

    /** The object the row fills: found by the match strategy, or new. */
    public ?Concrete $object = null;

    public bool $isNew = false;

    public string $identifier = '';

    /** label => value as shown in the preview */
    public array $changes = [];

    /** @var list<callable(Concrete): void> run after the object is saved (not in a dry run) */
    private array $afterSave = [];

    /** Free space for project code that needs to pass something between its operators, targets and listeners. */
    public array $attributes = [];

    public function __construct(
        public readonly Template $template,
        public readonly ?ClassDefinition $class,
        public readonly RowData $row,
        public readonly int $rowNumber,
        public readonly bool $dryRun = false,
        public readonly ?int $runId = null,
    ) {
        $this->problems = new RowProblems();
    }

    /** @param callable(Concrete): void $job */
    public function afterSave(callable $job): void
    {
        $this->afterSave[] = $job;
    }

    /** @return list<callable(Concrete): void> */
    public function afterSaveJobs(): array
    {
        return $this->afterSave;
    }
}
