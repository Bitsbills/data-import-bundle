<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads Pimcore Data Importer configurations: from the settings store of a database migrated from Pimcore (scope
 * "pimcore_data_hub"), or from files – DataHub's JSON export, or the YAML files of var/config/data_hub.
 */
class DataImporterConfigs
{
    public const SCOPE = 'pimcore_data_hub';

    public function __construct(#[Autowire(service: 'doctrine.dbal.default_connection')] private readonly Connection $db)
    {
    }

    /**
     * @return array<string, array<string, mixed>> by name; only Data Importer configurations
     */
    public function fromDatabase(): array
    {
        try {
            $rows = $this->db->fetchAllAssociative('SELECT id, data FROM settings_store WHERE scope = ?', [self::SCOPE]);
        } catch (DbalException) {
            return [];
        }
        $configs = [];
        foreach ($rows as $row) {
            $data = json_decode((string) $row['data'], true);
            if (\is_array($data) && self::isDataImporter($data)) {
                $configs[(string) ($data['general']['name'] ?? $row['id'])] = $data;
            }
        }
        ksort($configs);

        return $configs;
    }

    /**
     * @return array<string, array<string, mixed>> by name
     */
    public function fromFile(string $path): array
    {
        $text = @file_get_contents($path);
        if ($text === false) {
            throw new \RuntimeException(\sprintf('Cannot read %s.', $path));
        }
        $data = str_ends_with(strtolower($path), '.json') ? json_decode($text, true) : Yaml::parse($text);
        if (!\is_array($data)) {
            throw new \RuntimeException(\sprintf('%s is not a Data Importer configuration.', $path));
        }
        // YAML of var/config/data_hub: pimcore_data_hub: { configurations: { name: {...} } }
        $list = $data['pimcore_data_hub']['configurations'] ?? (self::isDataImporter($data) ? [$data] : $data);
        $configs = [];
        foreach ((array) $list as $key => $config) {
            if (\is_array($config) && self::isDataImporter($config)) {
                $configs[(string) ($config['general']['name'] ?? $key)] = $config;
            }
        }
        if ($configs === []) {
            throw new \RuntimeException(\sprintf('%s has no Data Importer configuration.', $path));
        }

        return $configs;
    }

    /** @param array<string, mixed> $config */
    public static function isDataImporter(array $config): bool
    {
        return \is_array($config['general'] ?? null)
            && ($config['general']['type'] ?? 'dataImporterDataObject') === 'dataImporterDataObject'
            && (isset($config['mappingConfig']) || isset($config['resolverConfig']));
    }
}
