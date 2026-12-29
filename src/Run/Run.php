<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Run;

/** One import of a file with a template, as the run log shows it. */
final class Run
{
    public const PREPARING = 'preparing';
    public const RUNNING = 'running';
    public const FINISHED = 'finished';
    public const CANCELLED = 'cancelled';
    public const FAILED = 'failed';

    public const DONE = [self::FINISHED, self::CANCELLED, self::FAILED];

    public function __construct(
        public readonly int $id,
        public readonly int $templateId,
        public readonly string $templateName,
        public readonly string $status,
        public readonly string $trigger,
        public readonly bool $dryRun,
        public readonly string $fileName,
        public readonly string $filePath,
        public readonly ?int $limit,
        public readonly int $total,
        public readonly int $processed,
        public readonly int $created,
        public readonly int $updated,
        public readonly int $unchanged,
        public readonly int $refused,
        public readonly ?string $message,
        public readonly ?int $userId,
        public readonly int $startedAt,
        public readonly ?int $finishedAt,
        /** @var list<string> */
        public readonly array $headers = [],
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $headers = json_decode((string) ($row['headers'] ?? ''), true);

        return new self(
            (int) $row['id'],
            (int) $row['template_id'],
            (string) $row['template_name'],
            (string) $row['status'],
            (string) $row['trigger_type'],
            (bool) $row['dry_run'],
            (string) $row['file_name'],
            (string) $row['file_path'],
            $row['row_limit'] !== null ? (int) $row['row_limit'] : null,
            (int) $row['total'],
            (int) $row['processed'],
            (int) $row['created'],
            (int) $row['updated'],
            (int) $row['unchanged'],
            (int) $row['refused'],
            $row['message'] !== null ? (string) $row['message'] : null,
            $row['user_id'] !== null ? (int) $row['user_id'] : null,
            (int) $row['started_at'],
            $row['finished_at'] !== null ? (int) $row['finished_at'] : null,
            \is_array($headers) ? array_values(array_map('strval', $headers)) : [],
        );
    }

    public function isDone(): bool
    {
        return \in_array($this->status, self::DONE, true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'templateId' => $this->templateId,
            'templateName' => $this->templateName,
            'status' => $this->status,
            'trigger' => $this->trigger,
            'dryRun' => $this->dryRun,
            'fileName' => $this->fileName,
            'limit' => $this->limit,
            'total' => $this->total,
            'processed' => $this->processed,
            'created' => $this->created,
            'updated' => $this->updated,
            'unchanged' => $this->unchanged,
            'refused' => $this->refused,
            'message' => $this->message,
            'userId' => $this->userId,
            'startedAt' => $this->startedAt,
            'finishedAt' => $this->finishedAt,
            'progress' => $this->total > 0 ? round(min(100, $this->processed / $this->total * 100), 1) : ($this->isDone() ? 100 : 0),
        ];
    }
}
