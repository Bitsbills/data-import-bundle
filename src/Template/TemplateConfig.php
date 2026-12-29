<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Template;

/**
 * The shape of a template's configuration and its defaults. normalize() is applied whenever a template is read or
 * saved, so the rest of the bundle can rely on every key being present.
 *
 * Columns are referenced by header text ("Price") or, as integers, by position (0 = first column).
 */
final class TemplateConfig
{
    public const FORMATS = ['xlsx', 'csv', 'json'];
    public const SOURCE_TYPES = ['upload', 'path', 'url'];
    public const PUBLISH = ['always', 'never', 'keep'];
    public const MODES = ['sequential', 'parallel'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'source' => [
                'type' => 'upload',
                'format' => 'xlsx',
                'path' => '',
                'url' => '',
                'sheet' => '',
                'headerRow' => 1,
                'delimiter' => ',',
                'enclosure' => '"',
                'encoding' => 'UTF-8',
                'jsonPath' => '',
                'uploadedFile' => '',
                'uploadedName' => '',
                'uploadedAt' => null,
            ],
            'resolver' => [
                'match' => ['type' => 'field', 'settings' => []],
                'create' => true,
                'update' => true,
                'folder' => ['type' => 'static', 'path' => '/Import', 'column' => null],
                'key' => ['column' => null],
                'publish' => 'always',
            ],
            'mappings' => [],
            'processing' => [
                'batchSize' => 200,
                'mode' => 'sequential',
                'skipUnchanged' => true,
                'saveVersion' => true,
            ],
            'schedule' => ['cron' => ''],
            'permissions' => ['users' => [], 'roles' => []],
            'notes' => [],
        ];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $config): array
    {
        $defaults = self::defaults();
        $out = [];
        foreach ($defaults as $section => $default) {
            $value = $config[$section] ?? $default;
            if (!\is_array($value)) {
                $value = $default;
            }
            $out[$section] = \in_array($section, ['mappings', 'notes'], true) ? array_values($value) : array_replace($default, $value);
        }
        $out['source']['headerRow'] = max(0, (int) $out['source']['headerRow']);
        $out['processing']['batchSize'] = max(1, min(5000, (int) $out['processing']['batchSize']));
        $out['resolver']['create'] = (bool) $out['resolver']['create'];
        $out['resolver']['update'] = (bool) $out['resolver']['update'];
        $out['resolver']['folder'] = array_replace($defaults['resolver']['folder'], (array) $out['resolver']['folder']);
        $out['resolver']['match'] = self::typed($out['resolver']['match'], 'field');
        $out['mappings'] = array_map(self::mapping(...), $out['mappings']);

        return $out;
    }

    /**
     * @param array<string, mixed> $mapping
     *
     * @return array<string, mixed>
     */
    public static function mapping(array $mapping): array
    {
        $columns = $mapping['columns'] ?? [];
        if (!\is_array($columns)) {
            $columns = [$columns];
        }
        $columns = array_values(array_map(static fn ($c) => \is_int($c) ? $c : (string) $c, $columns));

        return [
            'label' => trim((string) ($mapping['label'] ?? ($columns[0] ?? ''))),
            'columns' => $columns,
            'operators' => array_values(array_map(static fn ($o) => self::typed((array) $o, 'trim'), (array) ($mapping['operators'] ?? []))),
            'target' => self::typed((array) ($mapping['target'] ?? []), 'direct'),
            'required' => \in_array($mapping['required'] ?? false, ['new', 'always'], true) ? $mapping['required'] : (($mapping['required'] ?? false) === true ? 'new' : false),
            'hint' => (string) ($mapping['hint'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array{type: string, settings: array<string, mixed>}
     */
    private static function typed(array $item, string $defaultType): array
    {
        return [
            'type' => (string) ($item['type'] ?? $defaultType),
            'settings' => \is_array($item['settings'] ?? null) ? $item['settings'] : [],
        ];
    }
}
