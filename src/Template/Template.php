<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Template;

/**
 * A saved import template: which file to read, which class it fills and how each column is mapped.
 */
final class Template
{
    /** @var array<string, mixed> */
    private array $config;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public string $className,
        array $config = [],
        public string $group = '',
        public string $description = '',
        public bool $active = true,
        public int $createdAt = 0,
        public int $updatedAt = 0,
        public ?int $lastScheduledAt = null,
    ) {
        $this->config = TemplateConfig::normalize($config);
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $config = json_decode((string) $row['config'], true);

        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['class_name'],
            \is_array($config) ? $config : [],
            (string) $row['group_name'],
            (string) ($row['description'] ?? ''),
            (bool) $row['active'],
            (int) $row['created_at'],
            (int) $row['updated_at'],
            isset($row['last_scheduled_at']) ? (int) $row['last_scheduled_at'] : null,
        );
    }

    /** @return array<string, mixed> */
    public function config(): array
    {
        return $this->config;
    }

    /** @param array<string, mixed> $config */
    public function setConfig(array $config): void
    {
        $this->config = TemplateConfig::normalize($config);
    }

    /** @return array<string, mixed> */
    public function source(): array
    {
        return $this->config['source'];
    }

    /** @return array<string, mixed> */
    public function resolver(): array
    {
        return $this->config['resolver'];
    }

    /** @return list<array<string, mixed>> */
    public function mappings(): array
    {
        return $this->config['mappings'];
    }

    /** @return array<string, mixed> */
    public function processing(): array
    {
        return $this->config['processing'];
    }

    public function cron(): string
    {
        return trim((string) ($this->config['schedule']['cron'] ?? ''));
    }

    /** @return array{users: list<string>, roles: list<string>} */
    public function permissions(): array
    {
        $p = $this->config['permissions'];

        return ['users' => array_values(array_map('strval', (array) ($p['users'] ?? []))), 'roles' => array_values(array_map('strval', (array) ($p['roles'] ?? [])))];
    }

    /** A copy of the configuration that a change to any part of it changes, for the unchanged-row check. */
    public function fingerprint(): string
    {
        $c = $this->config;
        unset($c['schedule'], $c['permissions'], $c['notes'], $c['source']['uploadedFile'], $c['source']['uploadedName']);

        return sha1($this->className.json_encode($c));
    }

    /** @return array<string, mixed> everything except the id, as exported to JSON */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'group' => $this->group,
            'description' => $this->description,
            'className' => $this->className,
            'active' => $this->active,
            'config' => $this->config,
        ];
    }
}
