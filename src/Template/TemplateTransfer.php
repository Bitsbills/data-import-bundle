<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Template;

use Catlyn\DataImportBundle\Exception\InvalidTemplateException;

/**
 * Templates as JSON files, to move them between systems or keep them in git.
 */
final class TemplateTransfer
{
    public const FORMAT = 'catlyn-data-import-template';
    public const FORMAT_VERSION = 1;

    public function __construct(private readonly TemplateRepository $templates)
    {
    }

    public function export(Template $template): string
    {
        $data = ['format' => self::FORMAT, 'version' => self::FORMAT_VERSION] + $template->toArray();
        // An uploaded file belongs to this system only.
        $data['config']['source']['uploadedFile'] = '';
        $data['config']['source']['uploadedName'] = '';

        return json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * Creates a template from an export. With $overwrite an existing template of that name is replaced, otherwise the
     * import gets a free name.
     */
    public function import(string $json, bool $overwrite = false, ?int $userId = null): Template
    {
        try {
            $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidTemplateException('This is not a template file (no valid JSON).');
        }
        if (!\is_array($data) || ($data['format'] ?? null) !== self::FORMAT) {
            throw new InvalidTemplateException('This is not a Catlyn data import template file.');
        }
        if ((int) ($data['version'] ?? 0) > self::FORMAT_VERSION) {
            throw new InvalidTemplateException('The template was exported by a newer version of the bundle. Update the bundle first.');
        }
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || !\is_string($data['className'] ?? null)) {
            throw new InvalidTemplateException('The template file has no name or class.');
        }

        $existing = $this->templates->getByName($name);
        if ($existing !== null && !$overwrite) {
            $name = $this->templates->copyName($name);
            $existing = null;
        }
        $template = new Template(
            $existing?->id,
            $name,
            $data['className'],
            \is_array($data['config'] ?? null) ? $data['config'] : [],
            (string) ($data['group'] ?? ''),
            (string) ($data['description'] ?? ''),
            (bool) ($data['active'] ?? true),
        );

        return $this->templates->save($template, $userId);
    }
}
