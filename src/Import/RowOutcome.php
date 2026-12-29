<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Import;

/** What happened to one row. */
final class RowOutcome
{
    public const CREATED = 'created';
    public const UPDATED = 'updated';
    public const UNCHANGED = 'unchanged';
    public const SKIPPED = 'skipped';
    public const REFUSED = 'refused';

    /**
     * @param array<string, string> $changes label => new value (as text)
     * @param list<string>          $problems
     */
    public function __construct(
        public readonly string $action,
        public readonly int $rowNumber,
        public readonly string $identifier = '',
        public readonly ?int $objectId = null,
        public readonly string $message = '',
        public readonly array $changes = [],
        public readonly array $problems = [],
        public readonly ?string $path = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'action' => $this->action,
            'row' => $this->rowNumber,
            'identifier' => $this->identifier,
            'objectId' => $this->objectId,
            'path' => $this->path,
            'message' => $this->message,
            'changes' => $this->changes,
            'problems' => $this->problems,
        ];
    }
}
