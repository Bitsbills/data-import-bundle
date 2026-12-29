<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Template;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;
use Doctrine\DBAL\Connection;

/**
 * Templates live in their own table (catlyn_data_import_template), the configuration as JSON.
 */
class TemplateRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function get(int $id): ?Template
    {
        $row = $this->db->fetchAssociative('SELECT * FROM catlyn_data_import_template WHERE id = ?', [$id]);

        return $row ? Template::fromRow($row) : null;
    }

    public function getByName(string $name): ?Template
    {
        $row = $this->db->fetchAssociative('SELECT * FROM catlyn_data_import_template WHERE name = ?', [$name]);

        return $row ? Template::fromRow($row) : null;
    }

    /** By id ("12") or by name. */
    public function find(string $idOrName): ?Template
    {
        return ctype_digit($idOrName) ? ($this->get((int) $idOrName) ?? $this->getByName($idOrName)) : $this->getByName($idOrName);
    }

    /** @return list<Template> */
    public function all(): array
    {
        return array_map(
            Template::fromRow(...),
            $this->db->fetchAllAssociative('SELECT * FROM catlyn_data_import_template ORDER BY group_name, name'),
        );
    }

    public function save(Template $template, ?int $userId = null): Template
    {
        $template->name = trim($template->name);
        if ($template->name === '') {
            throw new InvalidTemplateException('Give the template a name.');
        }
        $other = $this->getByName($template->name);
        if ($other !== null && $other->id !== $template->id) {
            throw new InvalidTemplateException(\sprintf('A template named "%s" already exists.', $template->name));
        }

        $now = time();
        $data = [
            'name' => mb_substr($template->name, 0, 190),
            'group_name' => mb_substr(trim($template->group), 0, 190),
            'description' => $template->description,
            'class_name' => $template->className,
            'active' => $template->active ? 1 : 0,
            'config' => json_encode($template->config(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'updated_at' => $now,
            'updated_by' => $userId,
        ];
        if ($template->id === null) {
            $data['created_at'] = $now;
            $this->db->insert('catlyn_data_import_template', $data);
            $template->id = (int) $this->db->lastInsertId();
            $template->createdAt = $now;
        } else {
            $this->db->update('catlyn_data_import_template', $data, ['id' => $template->id]);
        }
        $template->updatedAt = $now;

        return $template;
    }

    public function delete(Template $template): void
    {
        if ($template->id === null) {
            return;
        }
        $this->db->delete('catlyn_data_import_row_hash', ['template_id' => $template->id]);
        $this->db->delete('catlyn_data_import_template', ['id' => $template->id]);
    }

    /** A free name for a copy: "Products (copy)", "Products (copy 2)", ... */
    public function copyName(string $name): string
    {
        $candidate = $name.' (copy)';
        for ($i = 2; $this->getByName($candidate) !== null; ++$i) {
            $candidate = \sprintf('%s (copy %d)', $name, $i);
        }

        return $candidate;
    }

    public function copy(Template $template, ?int $userId = null): Template
    {
        $config = $template->config();
        $config['source']['uploadedFile'] = '';
        $config['source']['uploadedName'] = '';
        $copy = new Template(null, $this->copyName($template->name), $template->className, $config, $template->group, $template->description, false);

        return $this->save($copy, $userId);
    }

    public function markScheduled(Template $template, int $time): void
    {
        $this->db->update('catlyn_data_import_template', ['last_scheduled_at' => $time], ['id' => $template->id]);
        $template->lastScheduledAt = $time;
    }
}
